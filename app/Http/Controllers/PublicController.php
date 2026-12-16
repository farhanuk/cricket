<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePublicViewAccess;
use App\Models\Season;
use App\Models\Team;
use App\Services\StatsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    /**
     * Public standings and leaderboards (read-only).
     */
    public function index(Request $request, StatsService $statsService): Response
    {
        $seasons = Season::query()
            ->orderByDesc('id')
            ->get(['id', 'name', 'team_id']);

        $teams = Team::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $season = $this->resolveSeason($request, $seasons);
        $team = $this->resolveTeam($request, $teams);

        $batting = collect($statsService->battingLeaderboard($season, $team?->id))
            ->map(fn (array $row) => [
                'player' => $row['player'],
                'runs' => $row['runs'],
                'innings' => $row['innings'],
                'strike_rate' => $row['strike_rate'],
                'best' => $row['best'],
            ])
            ->values()
            ->all();

        $bowling = collect($statsService->bowlingLeaderboard($season, $team?->id))
            ->map(fn (array $row) => [
                'player' => $row['player'],
                'wickets' => $row['wickets'],
                'overs' => $row['overs'],
                'economy' => $row['economy'],
            ])
            ->values()
            ->all();

        return Inertia::render('public/home', [
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'teams' => $teams->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $season?->id,
            'selectedTeamId' => $team?->id,
            'standings' => $statsService->standings($season),
            'batting' => $batting,
            'bowling' => $bowling,
        ]);
    }

    /**
     * Shared-password entry form.
     */
    public function enter(): Response|RedirectResponse
    {
        if (! config('public.require_password')) {
            return redirect()->route('home');
        }

        if (session(EnsurePublicViewAccess::SESSION_KEY) === true) {
            return redirect()->route('home');
        }

        return Inertia::render('public/enter');
    }

    /**
     * Validate the shared public-view password.
     */
    public function unlock(Request $request): RedirectResponse
    {
        if (! config('public.require_password')) {
            return redirect()->route('home');
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $expected = (string) config('public.password');

        if ($expected === '' || ! hash_equals($expected, $validated['password'])) {
            return back()->withErrors([
                'password' => __('That password is incorrect.'),
            ]);
        }

        $request->session()->put(EnsurePublicViewAccess::SESSION_KEY, true);

        return redirect()->route('home');
    }

    /**
     * @param  Collection<int, Season>  $seasons
     */
    protected function resolveSeason(Request $request, $seasons): ?Season
    {
        $param = $request->query('season');

        if ($param === null || $param === '' || $param === 'all') {
            return null;
        }

        if (! ctype_digit((string) $param)) {
            return null;
        }

        return $seasons->firstWhere('id', (int) $param);
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    protected function resolveTeam(Request $request, $teams): ?Team
    {
        $param = $request->query('team');

        if ($param === null || $param === '' || $param === 'all') {
            return null;
        }

        if (! ctype_digit((string) $param)) {
            return null;
        }

        return $teams->firstWhere('id', (int) $param);
    }
}
