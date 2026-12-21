<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamPlayerController extends Controller
{
    /**
     * Display the roster for the given team.
     */
    public function index(Team $team): Response
    {
        return Inertia::render('teams/players', [
            'team' => $team->only(['id', 'name', 'short_name', 'is_primary']),
            'players' => $team->realPlayers()
                ->orderBy('name')
                ->get(['id', 'name', 'squad_number', 'active']),
        ]);
    }

    /**
     * Store a newly created player for the given team.
     */
    public function store(Request $request, Team $team): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'squad_number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'active' => ['boolean'],
        ]);

        $team->players()->create([
            ...$validated,
            'active' => $validated['active'] ?? true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Player created.')]);

        return redirect()->route('teams.players.index', $team);
    }

    /**
     * Update a player belonging to the given team.
     */
    public function update(Request $request, Team $team, Player $player): RedirectResponse
    {
        abort_unless($player->team_id === $team->id, 404);
        abort_if($player->is_guest, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'squad_number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'active' => ['boolean'],
        ]);

        $player->update([
            ...$validated,
            'active' => $validated['active'] ?? false,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Player updated.')]);

        return redirect()->back();
    }

    /**
     * Permanently remove a player. Super admins only.
     *
     * Players with match data are soft-deleted so deliveries and scorecards stay intact.
     * Players with no match data are hard-deleted.
     */
    public function destroy(Request $request, Team $team, Player $player): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless($player->team_id === $team->id, 404);
        abort_if($player->is_guest, 404);

        if ($player->hasMatchHistory()) {
            $player->delete();
        } else {
            $player->forceDelete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Player deleted.')]);

        return redirect()->back();
    }
}
