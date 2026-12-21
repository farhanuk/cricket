<?php

namespace App\Http\Controllers;

use App\Models\BattingBlock;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Team;
use App\Services\ScoringService;
use App\Support\SeasonAccess;
use Illuminate\Database\Eloquent\Collection;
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
            $fixture->loadMissing(['homeTeam', 'awayTeam']);

            $homeTeamId = $fixture->home_team_id ?? $fixture->season->team_id;
            $awayTeamId = $fixture->away_team_id;

            $validated = $request->validate([
                'bats_first_team_id' => ['required', 'integer', Rule::exists('teams', 'id')],
            ]);

            $batsFirstTeamId = (int) $validated['bats_first_team_id'];
            $allowedBatFirst = array_values(array_filter([$homeTeamId, $awayTeamId]));

            if (! in_array($batsFirstTeamId, $allowedBatFirst, true)) {
                throw ValidationException::withMessages([
                    'bats_first_team_id' => __('Pick which team bats first.'),
                ]);
            }

            $secondTeamId = $batsFirstTeamId === $homeTeamId ? $awayTeamId : $homeTeamId;

            $fixture->update([
                'first_innings_team_id' => $batsFirstTeamId,
            ]);

            Innings::create([
                'fixture_id' => $fixture->id,
                'batting_team_id' => $batsFirstTeamId,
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
    public function show(Request $request, Innings $innings, ScoringService $scoringService): Response
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);

        $innings->load([
            'fixture.season.team',
            'fixture.homeTeam:id,name',
            'fixture.awayTeam:id,name',
            'battingTeam',
        ]);

        $fixture = $innings->fixture;
        $state = $scoringService->state($innings);

        [$battingTeam, $bowlingTeam] = $this->resolveInningsTeams($innings);

        $battingRoster = $this->resolveRoster($battingTeam);
        $bowlingRoster = $this->resolveRoster($bowlingTeam);

        if ($battingRoster['using_guests'] && $battingTeam !== null) {
            $battingTeam->ensureDefaultGuestBlocks($innings, $battingRoster['players']);
            $innings->unsetRelation('battingBlocks');
        }

        $mapPlayer = fn (Player $player) => [
            ...$player->only(['id', 'name', 'squad_number']),
            'is_guest' => (bool) $player->is_guest,
            'deleted' => $player->trashed(),
        ];

        $battingPlayers = $this->rosterPlayersForScoringUi($battingTeam, $battingRoster)
            ->map($mapPlayer)
            ->values();

        // Include ringers already saved on blocks so the striker UI can resolve them.
        if (! $battingRoster['using_guests']) {
            $blockPlayerIds = $innings->battingBlocks()
                ->get(['player_a_id', 'player_b_id'])
                ->flatMap(fn (BattingBlock $block) => [$block->player_a_id, $block->player_b_id])
                ->filter()
                ->unique()
                ->values()
                ->all();

            $knownIds = $battingPlayers->pluck('id')->all();
            $missingIds = array_values(array_diff($blockPlayerIds, $knownIds));

            if ($missingIds !== []) {
                $extras = Player::withTrashed()
                    ->whereIn('id', $missingIds)
                    ->get()
                    ->map($mapPlayer);

                $battingPlayers = $battingPlayers->concat($extras)->values();
            }
        }

        $bowlingPlayers = $this->rosterPlayersForScoringUi($bowlingTeam, $bowlingRoster)
            ->map($mapPlayer)
            ->values();

        // Include ad-hoc guest bowlers already used in this innings.
        $bowlerIds = $innings->deliveries()
            ->whereNotNull('bowler_id')
            ->distinct()
            ->pluck('bowler_id')
            ->all();
        $knownBowlerIds = $bowlingPlayers->pluck('id')->all();
        $missingBowlerIds = array_values(array_diff($bowlerIds, $knownBowlerIds));

        if ($missingBowlerIds !== []) {
            $extraBowlers = Player::withTrashed()
                ->whereIn('id', $missingBowlerIds)
                ->get()
                ->map($mapPlayer);

            $bowlingPlayers = $bowlingPlayers->concat($extraBowlers)->values();
        }

        // Combined list for any UI that still expects a flat players array.
        $players = $battingPlayers
            ->concat($bowlingPlayers)
            ->unique('id')
            ->values();

        return Inertia::render('scoring/index', [
            'innings' => [
                'id' => $innings->id,
                'batting_team_id' => $innings->batting_team_id,
                'sequence' => $innings->sequence,
            ],
            'fixture' => [
                ...$fixture->only([
                    'id',
                    'overs',
                    'balls_per_over',
                ]),
                'match_label' => $fixture->matchLabel(),
            ],
            'battingSideName' => $fixture->battingSideName($innings),
            'bowlingSideName' => $fixture->bowlingSideName($innings),
            'battingPlayers' => $battingPlayers,
            'bowlingPlayers' => $bowlingPlayers,
            'usingGuestBatters' => $battingRoster['using_guests'],
            'usingGuestBowlers' => $bowlingRoster['using_guests'],
            'players' => $players,
            'state' => $state,
            'deliveries' => $innings->deliveries()
                ->orderBy('id')
                ->get([
                    'id',
                    'client_uuid',
                    'striker_id',
                    'bowler_id',
                    'runs',
                    'is_out',
                    'extra_type',
                ])
                ->map(fn ($delivery) => [
                    'id' => $delivery->id,
                    'client_uuid' => $delivery->client_uuid,
                    'striker_id' => $delivery->striker_id,
                    'bowler_id' => $delivery->bowler_id,
                    'runs' => $delivery->runs,
                    'is_out' => $delivery->is_out,
                    'extra_type' => $delivery->extra_type,
                ])
                ->values()
                ->all(),
            'currentOverDeliveries' => $scoringService->currentOverDeliveries($innings),
            'lastStrikerId' => $scoringService->currentOverStrikerId($innings),
            'currentOverBowlerId' => $scoringService->currentOverBowlerId($innings),
            'previousOverBowlerId' => $scoringService->previousOverBowlerId($innings),
            'battingBlocks' => $innings->battingBlocks()
                ->orderBy('block_number')
                ->get(['block_number', 'player_a_id', 'player_b_id'])
                ->map(fn (BattingBlock $block) => [
                    'block_number' => $block->block_number,
                    'player_a_id' => $block->player_a_id,
                    'player_b_id' => $block->player_b_id,
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Store or update a batting block for an innings.
     */
    public function storeBlock(Request $request, Innings $innings): RedirectResponse|JsonResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        $validated = $request->validate([
            'block_number' => ['required', 'integer', 'min:1', 'max:4'],
            'player_a_id' => ['nullable', 'integer', Rule::exists('players', 'id')->whereNull('deleted_at')],
            'player_b_id' => ['nullable', 'integer', Rule::exists('players', 'id')->whereNull('deleted_at')],
            'player_a_guest' => ['sometimes', 'boolean'],
            'player_b_guest' => ['sometimes', 'boolean'],
            'player_a_guest_name' => ['nullable', 'string', 'max:80'],
            'player_b_guest_name' => ['nullable', 'string', 'max:80'],
        ]);

        [$battingTeam] = $this->resolveInningsTeams($innings);

        if ($battingTeam === null) {
            throw ValidationException::withMessages([
                'block_number' => __('Batting team is required to set batsmen.'),
            ]);
        }

        $roster = $this->resolveRoster($battingTeam);

        if ($roster['using_guests']) {
            throw ValidationException::withMessages([
                'block_number' => __('Guest batting blocks are assigned automatically.'),
            ]);
        }

        $playerAGuest = (bool) ($validated['player_a_guest'] ?? false);
        $playerBGuest = (bool) ($validated['player_b_guest'] ?? false);

        if (! $playerAGuest && empty($validated['player_a_id'])) {
            throw ValidationException::withMessages([
                'player_a_id' => __('Select a batsman or guest for slot A.'),
            ]);
        }

        if (! $playerBGuest && empty($validated['player_b_id'])) {
            throw ValidationException::withMessages([
                'player_b_id' => __('Select a batsman or guest for slot B.'),
            ]);
        }

        $usedElsewhere = $innings->battingBlocks()
            ->where('block_number', '!=', $validated['block_number'])
            ->get()
            ->flatMap(fn (BattingBlock $block) => [$block->player_a_id, $block->player_b_id])
            ->filter()
            ->all();

        $resolvedPlayers = [];
        $playerAId = $this->resolveBlockSlot(
            $battingTeam,
            $roster['players'],
            $playerAGuest,
            isset($validated['player_a_id']) ? (int) $validated['player_a_id'] : null,
            $validated['player_a_guest_name'] ?? null,
            $usedElsewhere,
            'player_a_id',
            $resolvedPlayers,
        );
        $playerBId = $this->resolveBlockSlot(
            $battingTeam,
            $roster['players'],
            $playerBGuest,
            isset($validated['player_b_id']) ? (int) $validated['player_b_id'] : null,
            $validated['player_b_guest_name'] ?? null,
            $usedElsewhere,
            'player_b_id',
            $resolvedPlayers,
        );

        if ($playerAId === $playerBId) {
            throw ValidationException::withMessages([
                'player_b_id' => __('Choose two different batsmen for this block.'),
            ]);
        }

        $block = BattingBlock::query()->updateOrCreate(
            [
                'innings_id' => $innings->id,
                'block_number' => $validated['block_number'],
            ],
            [
                'player_a_id' => $playerAId,
                'player_b_id' => $playerBId,
            ],
        );

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'block' => [
                    'block_number' => $block->block_number,
                    'player_a_id' => $block->player_a_id,
                    'player_b_id' => $block->player_b_id,
                ],
                'players' => collect($resolvedPlayers)
                    ->map(fn (Player $player) => [
                        ...$player->only(['id', 'name', 'squad_number']),
                        'is_guest' => (bool) $player->is_guest,
                    ])
                    ->values()
                    ->all(),
            ]);
        }

        return redirect("/innings/{$innings->id}/score");
    }

    /**
     * Create a guest/ringer bowler for the current innings' bowling side.
     */
    public function storeGuestBowler(Request $request, Innings $innings): JsonResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
        ]);

        [, $bowlingTeam] = $this->resolveInningsTeams($innings);

        if ($bowlingTeam === null) {
            throw ValidationException::withMessages([
                'name' => __('Bowling team is required to add a guest bowler.'),
            ]);
        }

        $ringer = $bowlingTeam->createRinger($validated['name'] ?? null);

        return response()->json([
            'ok' => true,
            'player' => [
                ...$ringer->only(['id', 'name', 'squad_number']),
                'is_guest' => true,
            ],
        ]);
    }

    /**
     * Record a delivery for an innings.
     */
    public function record(Request $request, Innings $innings, ScoringService $scoringService): RedirectResponse|JsonResponse
    {
        SeasonAccess::authorizeInnings($request->user(), $innings);
        SeasonAccess::authorizeUnlockedMutation($request->user(), $innings);

        $validated = $request->validate([
            'striker_id' => ['required', Rule::exists('players', 'id')->whereNull('deleted_at')],
            'bowler_id' => ['nullable', 'integer', Rule::exists('players', 'id')->whereNull('deleted_at')],
            'bowler_guest' => ['sometimes', 'boolean'],
            'bowler_guest_name' => ['nullable', 'string', 'max:80'],
            'runs' => ['required', 'integer', 'min:-5', 'max:20'],
            'is_out' => ['boolean'],
            'extra_type' => ['nullable', 'in:wide,no_ball'],
            'client_uuid' => ['nullable', 'string', 'uuid'],
        ]);

        $bowlerGuest = (bool) ($validated['bowler_guest'] ?? false);

        if (! $bowlerGuest && empty($validated['bowler_id'])) {
            throw ValidationException::withMessages([
                'bowler_id' => __('Select a bowler for this over.'),
            ]);
        }

        if ($bowlerGuest && empty($validated['bowler_id'])) {
            [, $bowlingTeam] = $this->resolveInningsTeams($innings);

            if ($bowlingTeam === null) {
                throw ValidationException::withMessages([
                    'bowler_guest' => __('Bowling team is required to add a guest bowler.'),
                ]);
            }

            $validated['bowler_id'] = $bowlingTeam
                ->createRinger($validated['bowler_guest_name'] ?? null)
                ->id;
        }

        unset($validated['bowler_guest'], $validated['bowler_guest_name']);

        $delivery = $scoringService->record($innings, $validated);

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'bowler_id' => $delivery->bowler_id,
            ]);
        }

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

    /**
     * @return array{0: Team|null, 1: Team|null}
     */
    protected function resolveInningsTeams(Innings $innings): array
    {
        $innings->loadMissing(['fixture.homeTeam', 'fixture.awayTeam', 'fixture.season.team', 'battingTeam']);

        $fixture = $innings->fixture;
        $battingTeam = $innings->battingTeam;

        if ($battingTeam === null && $innings->batting_team_id === null) {
            // Legacy opposition batting: prefer away, else leave null (guest path needs a team).
            $battingTeam = $fixture->awayTeam;
        }

        $bowlingTeam = $fixture->bowlingTeamFor($innings);

        return [$battingTeam, $bowlingTeam];
    }

    /**
     * @return array{players: Collection<int, Player>, using_guests: bool}
     */
    protected function resolveRoster(?Team $team): array
    {
        if ($team === null) {
            return [
                'players' => new Collection,
                'using_guests' => false,
            ];
        }

        return $team->scoringRoster();
    }

    /**
     * @param  array{players: Collection<int, Player>, using_guests: bool}  $roster
     * @return Collection<int, Player>
     */
    protected function rosterPlayersForScoringUi(?Team $team, array $roster): Collection
    {
        if ($roster['using_guests'] && $team !== null) {
            return $team->guestSlotsForScoring();
        }

        return $roster['players'];
    }

    /**
     * @param  Collection<int, Player>  $rosterPlayers
     * @param  list<int>  $usedElsewhere
     * @param  list<Player>  $resolvedPlayers
     */
    protected function resolveBlockSlot(
        Team $team,
        Collection $rosterPlayers,
        bool $isGuest,
        ?int $playerId,
        ?string $guestName,
        array $usedElsewhere,
        string $errorField,
        array &$resolvedPlayers,
    ): int {
        if ($isGuest) {
            $ringer = $team->createRinger($guestName);
            $resolvedPlayers[] = $ringer;

            return $ringer->id;
        }

        $rosterIds = $rosterPlayers->pluck('id')->all();

        if ($playerId === null || ! in_array($playerId, $rosterIds, true)) {
            throw ValidationException::withMessages([
                $errorField => __('The player must be in this innings\' batting roster.'),
            ]);
        }

        if (in_array($playerId, $usedElsewhere, true)) {
            throw ValidationException::withMessages([
                $errorField => __('Each player can only bat in one block per innings.'),
            ]);
        }

        return $playerId;
    }
}
