<?php

namespace App\Http\Controllers;

use App\Services\StatsService;
use App\Support\SeasonAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatsController extends Controller
{
    /**
     * Show season statistics for an accessible season.
     */
    public function index(Request $request, StatsService $statsService): Response
    {
        $user = $request->user();
        $seasons = SeasonAccess::seasonsFor($user);
        $season = SeasonAccess::resolveSelectedSeason($request, $seasons);

        if ($season === null) {
            return Inertia::render('stats/index', [
                'seasons' => [],
                'selectedSeasonId' => null,
                'season' => null,
                'team' => $user->team?->only(['id', 'name']),
                'teamRecord' => [
                    'played' => 0,
                    'won' => 0,
                    'lost' => 0,
                    'tied' => 0,
                ],
                'batting' => [],
                'bowling' => [],
                'pairings' => [],
            ]);
        }

        SeasonAccess::authorize($user, $season);
        $season->loadMissing('team');

        $team = $user->team ?? $season->team;

        return Inertia::render('stats/index', [
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $season->id,
            'season' => $season->only(['id', 'name']),
            'team' => $team?->only(['id', 'name']),
            'teamRecord' => $statsService->teamRecord($season),
            'batting' => $statsService->seasonBatting($season),
            'bowling' => $statsService->seasonBowling($season),
            'pairings' => $statsService->pairingStats($season),
        ]);
    }
}
