<?php

namespace App\Http\Controllers;

use App\Models\Season;
use App\Models\Team;
use App\Support\SeasonAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SeasonController extends Controller
{
    /**
     * Display a listing of seasons.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $query = Season::query()
            ->withCount('fixtures')
            ->with([
                'managers:id,name',
                'team:id,name',
            ])
            ->orderByDesc('id');

        if (! $user->isSuperAdmin()) {
            $query->whereIn('id', SeasonAccess::accessibleSeasonIds($user) ?? []);
        }

        return Inertia::render('seasons/index', [
            'seasons' => $query->get(['id', 'team_id', 'name', 'starts_on', 'ends_on']),
            'canManageSeasons' => $user->isSuperAdmin(),
        ]);
    }

    /**
     * Store a newly created season.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $team = Team::primary();

        if ($team === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Create a primary team before adding seasons.'),
            ]);

            return redirect()->back();
        }

        Season::create([
            'team_id' => $team->id,
            'name' => trim($validated['name']),
            'starts_on' => $validated['starts_on'] ?? null,
            'ends_on' => $validated['ends_on'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Season created.'),
        ]);

        return redirect()->route('seasons.index');
    }

    /**
     * Update the given season.
     */
    public function update(Request $request, Season $season): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $season->update([
            'name' => trim($validated['name']),
            'starts_on' => $validated['starts_on'] ?? null,
            'ends_on' => $validated['ends_on'] ?? null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Season updated.'),
        ]);

        return redirect()->back();
    }

    /**
     * Remove the given season if it has no fixtures.
     */
    public function destroy(Season $season): RedirectResponse
    {
        if ($season->fixtures()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Cannot delete a season that has fixtures.'),
            ]);

            return redirect()->back();
        }

        $season->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Season deleted.'),
        ]);

        return redirect()->route('seasons.index');
    }
}
