<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    /**
     * Display a listing of teams.
     */
    public function index(): Response
    {
        return Inertia::render('teams/index', [
            'teams' => Team::query()
                ->withCount([
                    'players as players_count' => fn ($query) => $query->where('is_guest', false),
                ])
                ->orderByDesc('is_primary')
                ->orderBy('name')
                ->get(['id', 'name', 'short_name', 'is_primary']),
        ]);
    }

    /**
     * Store a newly created team.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')],
            'short_name' => ['nullable', 'string', 'max:20'],
        ]);

        Team::create([
            'name' => trim($validated['name']),
            'short_name' => isset($validated['short_name']) && trim($validated['short_name']) !== ''
                ? trim($validated['short_name'])
                : null,
            'is_primary' => false,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team created.')]);

        return redirect()->route('teams.index');
    }

    /**
     * Update the given team.
     */
    public function update(Request $request, Team $team): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')->ignore($team->id)],
            'short_name' => ['nullable', 'string', 'max:20'],
        ]);

        $team->update([
            'name' => trim($validated['name']),
            'short_name' => isset($validated['short_name']) && trim($validated['short_name']) !== ''
                ? trim($validated['short_name'])
                : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team updated.')]);

        return redirect()->back();
    }

    /**
     * Remove the given team if allowed.
     */
    public function destroy(Team $team): RedirectResponse
    {
        if ($team->is_primary) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete the primary team.'),
            ]);

            return redirect()->back();
        }

        if ($this->hasPlayersInDeliveries($team)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete this team because its players appear in recorded deliveries.'),
            ]);

            return redirect()->back();
        }

        if ($this->isReferencedByFixtures($team)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete this team because it is referenced by fixtures.'),
            ]);

            return redirect()->back();
        }

        $team->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team deleted.')]);

        return redirect()->route('teams.index');
    }

    protected function hasPlayersInDeliveries(Team $team): bool
    {
        $playerIds = $team->players()->withTrashed()->pluck('id');

        if ($playerIds->isEmpty()) {
            return false;
        }

        return Delivery::query()
            ->where(function ($query) use ($playerIds) {
                $query->whereIn('striker_id', $playerIds)
                    ->orWhereIn('bowler_id', $playerIds);
            })
            ->exists();
    }

    protected function isReferencedByFixtures(Team $team): bool
    {
        if (Fixture::query()->where('first_innings_team_id', $team->id)->exists()) {
            return true;
        }

        if (Innings::query()->where('batting_team_id', $team->id)->exists()) {
            return true;
        }

        if (Fixture::query()->whereHas('season', fn ($query) => $query->where('team_id', $team->id))->exists()) {
            return true;
        }

        return Fixture::query()
            ->where(function ($query) use ($team) {
                $query->where('home_team_id', $team->id)
                    ->orWhere('away_team_id', $team->id);
            })
            ->exists();
    }
}
