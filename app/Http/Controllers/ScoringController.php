<?php

namespace App\Http\Controllers;

use App\Models\BattingBlock;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Services\ScoringService;
use App\Services\StatsService;
use App\Support\SeasonAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ScoringController extends Controller
{
    /**
     * Start or resume scoring for a fixture.
     */
    public function start(Request $request, Fixture $fixture): RedirectResponse
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $fixture->load('season');

        if ($fixture->innings()->doesntExist()) {
            $validated = $request->validate([
                'bats_first' => ['required', Rule::in(['us', 'them'])],
            ]);

            $homeTeamId = $fixture->home_team_id ?? $fixture->season->team_id;
            $awayTeamId = $fixture->away_team_id;
            // Scoring UI still sends us/them relative to the season team.
            $usTeamId = $fixture->season->team_id ?? $homeTeamId;
            $themTeamId = $awayTeamId;

            if ($themTeamId === null && $homeTeamId !== null && $homeTeamId !== $usTeamId) {
                $themTeamId = $homeTeamId;
            }

            if ($validated['bats_first'] === 'us') {
                $firstTeamId = $usTeamId;
                $secondTeamId = $themTeamId;
            } else {
                $firstTeamId = $themTeamId;
                $secondTeamId = $usTeamId;
            }

            $fixture->update([
                'first_innings_team_id' => $firstTeamId,
            ]);

            Innings::create([
                'fixture_id' => $fixture->id,
                'batting_team_id' => $firstTeamId,
                'sequence' => 1,
            ]);

            Innings::create([
                'fixture_id' => $fixture->id,
                'batting_team_id' => $secondTeamId,
                'sequence' => 2,
            ]);
        }

        $innings = $fixture->innings()->orderBy('sequence')->firstOrFail();

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Show the scoring screen for an innings.
     */
    public function show(Request $request, Innings $innings, ScoringService $scoringService, StatsService $statsService): Response
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);

        $innings->load([
            'fixture.season.team',
            'fixture.homeTeam:id,name',
            'fixture.awayTeam:id,name',
            'fixture.selections.player',
        ]);

        $fixture = $innings->fixture;
        $state = $scoringService->state($innings);
        $isOurs = $innings->isOurs();

        $players = $fixture->selections
            ->map(fn ($selection) => $selection->player)
            ->sortBy('squad_number')
            ->values()
            ->map(fn (Player $player) => $player->only(['id', 'name', 'squad_number']));

        $payload = [
            'innings' => [
                'id' => $innings->id,
                'batting_team_id' => $innings->batting_team_id,
                'batting_side' => $isOurs ? 'us' : 'them',
                'sequence' => $innings->sequence,
            ],
            'fixture' => [
                ...$fixture->only([
                    'id',
                    'opponent',
                    'overs',
                    'balls_per_over',
                ]),
                'match_label' => $fixture->matchLabel(),
            ],
            'team' => $fixture->season->team->only(['id', 'name']),
            'isOurs' => $isOurs,
            'players' => $players,
            'state' => $state,
            'currentOverDeliveries' => $scoringService->currentOverDeliveries($innings),
        ];

        if ($isOurs) {
            $payload['lastStrikerId'] = $scoringService->currentOverStrikerId($innings);
            $payload['selectedPlayers'] = $players;
            $payload['battingBlocks'] = $innings->battingBlocks()
                ->orderBy('block_number')
                ->get(['block_number', 'player_a_id', 'player_b_id'])
                ->map(fn (BattingBlock $block) => [
                    'block_number' => $block->block_number,
                    'player_a_id' => $block->player_a_id,
                    'player_b_id' => $block->player_b_id,
                ])
                ->values()
                ->all();
        } else {
            $payload['currentOverBowlerId'] = $scoringService->currentOverBowlerId($innings);
            $payload['previousOverBowlerId'] = $scoringService->previousOverBowlerId($innings);
            $payload['bowlingFigures'] = $statsService->bowlingCard($innings);
        }

        return Inertia::render('scoring/index', $payload);
    }

    /**
     * Store or update a batting block for an innings.
     */
    public function storeBlock(Request $request, Innings $innings): RedirectResponse|JsonResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        if (! $innings->isOurs()) {
            abort(404);
        }

        $validated = $request->validate([
            'block_number' => ['required', 'integer', 'min:1', 'max:4'],
            'player_a_id' => ['required', 'integer', 'exists:players,id'],
            'player_b_id' => ['required', 'integer', 'exists:players,id', 'different:player_a_id'],
        ]);

        $innings->loadMissing('fixture.selections');

        $selectedIds = $innings->fixture->selections->pluck('player_id')->all();

        foreach (['player_a_id', 'player_b_id'] as $field) {
            if (! in_array($validated[$field], $selectedIds, true)) {
                throw ValidationException::withMessages([
                    $field => __('The player must be in this fixture\'s selection.'),
                ]);
            }
        }

        $otherBlocks = $innings->battingBlocks()
            ->where('block_number', '!=', $validated['block_number'])
            ->get();

        foreach ($otherBlocks as $block) {
            $usedIds = array_filter([$block->player_a_id, $block->player_b_id]);

            if (
                in_array($validated['player_a_id'], $usedIds, true)
                || in_array($validated['player_b_id'], $usedIds, true)
            ) {
                throw ValidationException::withMessages([
                    'player_a_id' => __('Each player can only bat in one block per innings.'),
                ]);
            }
        }

        BattingBlock::query()->updateOrCreate(
            [
                'innings_id' => $innings->id,
                'block_number' => $validated['block_number'],
            ],
            [
                'player_a_id' => $validated['player_a_id'],
                'player_b_id' => $validated['player_b_id'],
            ],
        );

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Record a delivery for an innings.
     */
    public function record(Request $request, Innings $innings, ScoringService $scoringService): RedirectResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        if ($innings->isOurs()) {
            $validated = $request->validate([
                'striker_id' => ['required', 'exists:players,id'],
                'runs' => ['required', 'integer', 'min:-5', 'max:20'],
                'is_out' => ['boolean'],
                'extra_type' => ['nullable', 'in:wide,no_ball'],
                'client_uuid' => ['nullable', 'string', 'uuid'],
            ]);
        } else {
            $validated = $request->validate([
                'bowler_id' => ['required', 'exists:players,id'],
                'runs' => ['required', 'integer', 'min:-5', 'max:20'],
                'is_out' => ['boolean'],
                'extra_type' => ['nullable', 'in:wide,no_ball'],
                'client_uuid' => ['nullable', 'string', 'uuid'],
            ]);
        }

        $scoringService->record($innings, $validated);

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Undo the last delivery for an innings.
     */
    public function undo(Request $request, Innings $innings, ScoringService $scoringService): RedirectResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        $scoringService->undoLast($innings);

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Mark an innings as complete.
     */
    public function complete(Request $request, Innings $innings): RedirectResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        $innings->completed_at = now();
        $innings->save();

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Reopen a completed innings.
     */
    public function reopen(Request $request, Innings $innings): RedirectResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        Gate::authorize('reopen-innings');

        $innings->completed_at = null;
        $innings->save();

        return redirect("/innings/{$innings->id}/score");
    }
}
