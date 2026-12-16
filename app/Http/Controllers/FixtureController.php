<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFixtureRequest;
use App\Http\Requests\UpdateFixtureRequest;
use App\Models\Fixture;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Support\SeasonAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FixtureController extends Controller
{
    /**
     * Display a listing of fixtures for accessible seasons.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $seasons = SeasonAccess::seasonsFor($user);
        $selectedSeasonId = SeasonAccess::resolveFixtureSeasonFilter($request, $user, $seasons);

        $fixturesQuery = Fixture::query()
            ->with(['season:id,name', 'homeTeam:id,name', 'awayTeam:id,name'])
            ->orderByRaw('played_at IS NULL, played_at DESC');

        SeasonAccess::constrainFixtures($fixturesQuery, $user);

        if ($selectedSeasonId !== null) {
            $fixturesQuery->where('season_id', $selectedSeasonId);
        }

        $fixtures = $fixturesQuery->get()->map(fn (Fixture $fixture) => [
            'id' => $fixture->id,
            'played_at' => $fixture->played_at,
            'season' => $fixture->season?->only(['id', 'name']),
            'match_label' => $fixture->matchLabel(),
            'is_placeholder_opponent' => $fixture->is_placeholder_opponent,
        ]);

        return Inertia::render('fixtures/index', [
            'fixtures' => $fixtures,
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $selectedSeasonId,
            'allowAllSeasons' => $user->isSuperAdmin() || $seasons->count() > 1,
        ]);
    }

    /**
     * Show the form for creating a new fixture.
     */
    public function create(Request $request): Response
    {
        $seasons = $this->seasonOptions($request);

        return Inertia::render('fixtures/create', [
            'seasons' => $seasons->map->only(['id', 'name', 'team_id'])->values(),
            'teams' => $this->teamOptions(),
            'defaultSeasonId' => $seasons->first()?->id,
            'defaultHomeTeamId' => $seasons->first()?->team_id,
        ]);
    }

    /**
     * Store a newly created fixture.
     */
    public function store(StoreFixtureRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $season = Season::query()->findOrFail($validated['season_id']);
        SeasonAccess::authorize($request->user(), $season);

        Fixture::create([
            ...$validated,
            'status' => 'scheduled',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fixture created.')]);

        return redirect()->route('fixtures.index', ['season' => $season->id]);
    }

    /**
     * Show the form for editing a fixture.
     */
    public function edit(Request $request, Fixture $fixture): Response
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $fixture->loadMissing(['homeTeam:id,name', 'awayTeam:id,name', 'season:id,name,team_id']);

        return Inertia::render('fixtures/edit', [
            'fixture' => [
                'id' => $fixture->id,
                'season_id' => $fixture->season_id,
                'home_team_id' => $fixture->home_team_id,
                'away_team_id' => $fixture->away_team_id,
                'is_placeholder_opponent' => $fixture->is_placeholder_opponent,
                'played_at' => $fixture->played_at?->toDateString(),
                'venue' => $fixture->venue,
                'overs' => $fixture->overs,
                'balls_per_over' => $fixture->balls_per_over,
                'match_label' => $fixture->matchLabel(),
            ],
            'seasons' => $this->seasonOptions($request)->map->only(['id', 'name', 'team_id'])->values(),
            'teams' => $this->teamOptions(),
        ]);
    }

    /**
     * Update the given fixture.
     */
    public function update(UpdateFixtureRequest $request, Fixture $fixture): RedirectResponse
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $validated = $request->validated();
        $season = Season::query()->findOrFail($validated['season_id']);
        SeasonAccess::authorize($request->user(), $season);

        $fixture->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fixture updated.')]);

        return redirect()->route('fixtures.index', ['season' => $season->id]);
    }

    /**
     * Show the player selection screen for a fixture.
     */
    public function selection(Request $request, Fixture $fixture): Response
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $fixture->loadMissing('season');
        $teamId = $fixture->season?->team_id;

        $playersQuery = Player::query()->orderBy('squad_number');

        if ($teamId !== null) {
            $playersQuery->where('team_id', $teamId);
        } else {
            $playersQuery->whereRaw('0 = 1');
        }

        $fixture->loadMissing(['homeTeam:id,name', 'awayTeam:id,name']);

        return Inertia::render('fixtures/selection', [
            'fixture' => [
                'id' => $fixture->id,
                'venue' => $fixture->venue,
                'overs' => $fixture->overs,
                'match_label' => $fixture->matchLabel(),
            ],
            'players' => $playersQuery->get(['id', 'name', 'squad_number']),
            'selectedIds' => $fixture->selections()->pluck('player_id'),
        ]);
    }

    /**
     * Store the player selection for a fixture.
     */
    public function storeSelection(Request $request, Fixture $fixture): RedirectResponse
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $validated = $request->validate([
            'player_ids' => ['array'],
            'player_ids.*' => ['exists:players,id'],
        ]);

        $fixture->selections()->delete();

        $fixture->selections()->createMany(
            collect($validated['player_ids'] ?? [])
                ->map(fn ($playerId) => ['player_id' => $playerId])
                ->all()
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Selection saved.')]);

        return redirect()->route('fixtures.index', ['season' => $fixture->season_id]);
    }

    /**
     * Show the batting pairs screen for a fixture.
     */
    public function pairs(Request $request, Fixture $fixture): Response
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $selectedPlayerIds = $fixture->selections()->pluck('player_id');

        $fixture->loadMissing(['homeTeam:id,name', 'awayTeam:id,name']);

        return Inertia::render('fixtures/pairs', [
            'fixture' => [
                'id' => $fixture->id,
                'match_label' => $fixture->matchLabel(),
            ],
            'players' => Player::query()
                ->whereIn('id', $selectedPlayerIds)
                ->orderBy('squad_number')
                ->get(['id', 'name', 'squad_number']),
            'pairs' => $fixture->pairs()
                ->orderBy('position')
                ->get(['id', 'position', 'player_a_id', 'player_b_id']),
        ]);
    }

    /**
     * Store the batting pairs for a fixture.
     */
    public function storePairs(Request $request, Fixture $fixture): RedirectResponse
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $validated = $request->validate([
            'pairs' => ['required', 'array', 'size:4'],
            'pairs.*.position' => ['required', 'integer', 'min:1', 'max:4'],
            'pairs.*.player_a_id' => ['required', 'exists:players,id'],
            'pairs.*.player_b_id' => ['required', 'exists:players,id'],
        ]);

        $allowedPlayerIds = $fixture->selections()->pluck('player_id')->all();

        $playerIds = collect($validated['pairs'])
            ->flatMap(fn (array $pair) => [$pair['player_a_id'], $pair['player_b_id']])
            ->all();

        if (count($playerIds) !== count(array_unique($playerIds))) {
            throw ValidationException::withMessages([
                'pairs' => __('Each player can only appear once across all pairs.'),
            ]);
        }

        foreach ($playerIds as $playerId) {
            if (! in_array($playerId, $allowedPlayerIds)) {
                throw ValidationException::withMessages([
                    'pairs' => __('All players must be from this fixture\'s selection.'),
                ]);
            }
        }

        $fixture->pairs()->delete();

        $fixture->pairs()->createMany(
            collect($validated['pairs'])
                ->map(fn (array $pair) => [
                    'position' => $pair['position'],
                    'player_a_id' => $pair['player_a_id'],
                    'player_b_id' => $pair['player_b_id'],
                ])
                ->all()
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pairs saved.')]);

        return redirect()->route('fixtures.index', ['season' => $fixture->season_id]);
    }

    /**
     * Delete a fixture and all related match data.
     */
    public function destroy(Request $request, Fixture $fixture): RedirectResponse
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $seasonId = $fixture->season_id;
        $fixture->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fixture deleted.')]);

        return redirect()->route('fixtures.index', ['season' => $seasonId]);
    }

    /**
     * @return Collection<int, Season>
     */
    protected function seasonOptions(Request $request)
    {
        return SeasonAccess::seasonsFor($request->user());
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string}>
     */
    protected function teamOptions()
    {
        return Team::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map->only(['id', 'name'])
            ->values();
    }
}
