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

class MatchController extends Controller
{
    /**
     * Show the match hub for a fixture.
     */
    public function show(Request $request, Fixture $fixture, ScoringService $scoringService): Response
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $fixture->load([
            'season.team',
            'homeTeam:id,name',
            'awayTeam:id,name',
            'innings' => fn ($query) => $query->orderBy('sequence'),
            'innings.battingTeam:id,name',
        ]);

        $inningsSummaries = $fixture->innings->map(function ($innings) use ($fixture, $scoringService) {
            $state = $scoringService->state($innings);

            return [
                'id' => $innings->id,
                'sequence' => $innings->sequence,
                'batting_team_id' => $innings->batting_team_id,
                'batting_side_name' => $fixture->battingSideName($innings),
                'total_runs' => $state['total_runs'],
                'wickets' => $state['wickets'],
                'is_complete' => $state['is_complete'],
                'has_deliveries' => $innings->deliveries()->exists(),
            ];
        });

        $result = null;

        try {
            $result = $scoringService->result($fixture);
        } catch (RuntimeException) {
            // Result not ready yet.
        }

        return Inertia::render('match/index', [
            'fixture' => [
                ...$fixture->only([
                    'id',
                    'overs',
                    'balls_per_over',
                    'first_innings_team_id',
                    'home_team_id',
                    'away_team_id',
                ]),
                'match_label' => $fixture->matchLabel(),
                'home_team' => [
                    'id' => $fixture->home_team_id,
                    'name' => $fixture->homeTeam?->name ?? 'TBC',
                ],
                'away_team' => [
                    'id' => $fixture->away_team_id,
                    'name' => $fixture->awayTeam?->name ?? 'TBC',
                ],
            ],
            'innings' => $inningsSummaries,
            'result' => $result,
            'match_started' => $fixture->innings()->exists(),
        ]);
    }

    /**
     * Show the full scorecard for a fixture.
     */
    public function scorecard(Request $request, Fixture $fixture, ScoringService $scoringService, StatsService $statsService): Response
    {
        SeasonAccess::authorizeFixture($request->user(), $fixture);

        $fixture->load([
            'season.team',
            'homeTeam:id,name',
            'awayTeam:id,name',
            'innings' => fn ($query) => $query->orderBy('sequence'),
            'innings.battingTeam:id,name',
        ]);

        $inningsCards = $fixture->innings->map(function ($innings) use ($fixture, $scoringService, $statsService) {
            $state = $scoringService->state($innings);
            $batting = $statsService->battingCard($innings);
            $individualRecorded = $innings->hasIndividualBatting();

            return [
                'sequence' => $innings->sequence,
                'batting_team_id' => $innings->batting_team_id,
                'batting_side_name' => $fixture->battingSideName($innings),
                'bowling_side_name' => $fixture->bowlingSideName($innings),
                'total_runs' => $state['total_runs'],
                'wickets' => $state['wickets'],
                'is_complete' => $state['is_complete'],
                'batting_individual_recorded' => $individualRecorded,
                'batting' => $individualRecorded ? $batting : [],
                'bowling' => $statsService->bowlingCard($innings),
            ];
        });

        $result = null;
        $matchComplete = $fixture->innings->count() === 2
            && $fixture->innings->every(fn ($innings) => $innings->completed_at !== null);

        if ($matchComplete) {
            try {
                $result = $scoringService->result($fixture);
            } catch (RuntimeException) {
                // Result not ready yet.
            }
        }

        return Inertia::render('match/scorecard', [
            'fixture' => [
                ...$fixture->only([
                    'id',
                    'played_at',
                    'venue',
                ]),
                'match_label' => $fixture->matchLabel(),
                'home_team' => [
                    'id' => $fixture->home_team_id,
                    'name' => $fixture->homeTeam?->name ?? 'TBC',
                ],
                'away_team' => [
                    'id' => $fixture->away_team_id,
                    'name' => $fixture->awayTeam?->name ?? 'TBC',
                ],
            ],
            'innings' => $inningsCards,
            'result' => $result,
            'matchComplete' => $matchComplete,
        ]);
    }
}
