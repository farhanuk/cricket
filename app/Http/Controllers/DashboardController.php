<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Services\ScoringService;
use App\Services\StatsService;
use App\Support\SeasonAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DashboardController extends Controller
{
    /**
     * Show the dashboard with season summary stats.
     */
    public function index(Request $request, StatsService $statsService, ScoringService $scoringService): Response
    {
        $user = $request->user();
        $seasons = SeasonAccess::seasonsFor($user);
        $season = SeasonAccess::resolveSelectedSeason($request, $seasons);

        if ($season === null) {
            return Inertia::render('dashboard', [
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
                'topBatsmen' => [],
                'topBowlers' => [],
                'recentFixtures' => [],
            ]);
        }

        $season->loadMissing('team');

        $topBatsmen = collect($statsService->seasonBatting($season))
            ->take(5)
            ->map(fn (array $row) => [
                'name' => $row['player'],
                'runs' => $row['runs'],
                'innings' => $row['innings'],
            ])
            ->values()
            ->all();

        $topBowlers = collect($statsService->seasonBowling($season))
            ->take(5)
            ->map(fn (array $row) => [
                'name' => $row['player'],
                'wickets' => $row['wickets'],
                'overs' => $row['overs'],
            ])
            ->values()
            ->all();

        $recentFixtures = Fixture::query()
            ->where('season_id', $season->id)
            ->with(['homeTeam:id,name', 'awayTeam:id,name'])
            ->orderByRaw('played_at IS NULL, played_at DESC')
            ->limit(5)
            ->get()
            ->map(function (Fixture $fixture) use ($scoringService) {
                $resultLabel = null;

                try {
                    $result = $scoringService->result($fixture);

                    $resultLabel = match ($result['status']) {
                        'ours_win' => 'Won by '.$result['margin'],
                        'opposition_win' => 'Lost by '.$result['margin'],
                        'tie' => 'Tied',
                    };
                } catch (RuntimeException) {
                    // Match not complete yet.
                }

                return [
                    'id' => $fixture->id,
                    'opponent' => $fixture->opponent,
                    'match_label' => $fixture->matchLabel(),
                    'played_at' => $fixture->played_at,
                    'result' => $resultLabel,
                ];
            })
            ->values()
            ->all();

        $team = $user->team ?? $season->team;

        return Inertia::render('dashboard', [
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $season->id,
            'season' => $season->only(['id', 'name']),
            'team' => $team?->only(['id', 'name']),
            'teamRecord' => $statsService->teamRecord($season),
            'topBatsmen' => $topBatsmen,
            'topBowlers' => $topBowlers,
            'recentFixtures' => $recentFixtures,
        ]);
    }
}
