<?php

namespace App\Support;

use App\Models\Fixture;
use App\Services\ScoringService;
use App\Services\StatsService;
use RuntimeException;

class MatchScorecardPresenter
{
    /**
     * @return array{
     *     fixture: array<string, mixed>,
     *     innings: list<array<string, mixed>>,
     *     result: array<string, mixed>|null,
     *     matchComplete: bool
     * }
     */
    public static function forFixture(
        Fixture $fixture,
        ScoringService $scoringService,
        StatsService $statsService,
    ): array {
        $fixture->load([
            'homeTeam:id,name',
            'awayTeam:id,name',
            'innings' => fn ($query) => $query->orderBy('sequence'),
            'innings.battingTeam:id,name',
        ]);

        $inningsCards = $fixture->innings->map(function ($innings) use ($fixture, $scoringService, $statsService) {
            $state = $scoringService->state($innings);
            $batting = $statsService->battingCard($innings);
            $individualRecorded = $innings->hasIndividualBatting();
            $battingTeam = $innings->battingTeam;
            $bowlingTeam = $fixture->bowlingTeamFor($innings);
            $battingSideUsingGuests = $battingTeam !== null
                && $battingTeam->scoringRoster()['using_guests'];
            $bowlingSideUsingGuests = $bowlingTeam !== null
                && $bowlingTeam->scoringRoster()['using_guests'];

            return [
                'sequence' => $innings->sequence,
                'batting_team_id' => $innings->batting_team_id,
                'batting_side_name' => $fixture->battingSideName($innings),
                'bowling_side_name' => $fixture->bowlingSideName($innings),
                'batting_side_using_guests' => $battingSideUsingGuests,
                'bowling_side_using_guests' => $bowlingSideUsingGuests,
                'total_runs' => $state['total_runs'],
                'wickets' => $state['wickets'],
                'is_complete' => $state['is_complete'],
                'batting_individual_recorded' => $individualRecorded,
                'batting' => $individualRecorded ? $batting : [],
                'bowling' => $statsService->bowlingCard($innings),
            ];
        })->values()->all();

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

        return [
            'fixture' => [
                'id' => $fixture->id,
                'played_at' => $fixture->played_at,
                'venue' => $fixture->venue,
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
        ];
    }
}
