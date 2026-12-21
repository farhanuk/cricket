<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Fixture;
use App\Models\Innings;
use RuntimeException;

class ScoringService
{
    /**
     * Record a delivery for the given innings.
     *
     * @param  array{striker_id?: int|null, bowler_id?: int|null, runs: int, is_out?: bool, extra_type?: null|'wide'|'no_ball', client_uuid?: string|null}  $input
     */
    public function record(Innings $innings, array $input): Delivery
    {
        if ($this->isComplete($innings)) {
            throw new RuntimeException('Innings is already complete.');
        }

        $clientUuid = $input['client_uuid'] ?? null;

        if ($clientUuid !== null) {
            $existing = $innings->deliveries()
                ->where('client_uuid', $clientUuid)
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $innings->loadMissing('fixture');
        $fixture = $innings->fixture;
        $ballsPerOver = $fixture->balls_per_over;

        $countingSoFar = $this->countingDeliveries($innings);
        $overNo = intdiv($countingSoFar, $ballsPerOver) + 1;

        $extraType = $input['extra_type'] ?? null;
        $countsTowardOver = ! ($overNo === $fixture->overs && $extraType !== null);

        $ballNo = $countsTowardOver
            ? ($countingSoFar % $ballsPerOver) + 1
            : null;

        $strikerId = $input['striker_id'] ?? null;
        $bowlerId = $input['bowler_id'] ?? null;
        $pairId = null;

        // Fixture pairs are a season-team pre-match artefact; live pairs are batting blocks.
        // Only stamp pair_id when this innings is our batting side and pairs exist.
        if ($innings->isOurs()) {
            $pairPosition = $this->pairPositionForOver($fixture, $overNo);
            $pairId = $fixture->pairs()
                ->where('position', $pairPosition)
                ->value('id');
        }

        return $innings->deliveries()->create([
            'pair_id' => $pairId,
            'over_no' => $overNo,
            'ball_no' => $ballNo,
            'striker_id' => $strikerId,
            'bowler_id' => $bowlerId,
            'runs' => $input['runs'],
            'is_out' => $input['is_out'] ?? false,
            'extra_type' => $extraType,
            'counts_toward_over' => $countsTowardOver,
            'client_uuid' => $clientUuid,
        ]);
    }

    public function undoLast(Innings $innings): void
    {
        $delivery = $innings->deliveries()->orderByDesc('id')->first();

        if ($delivery !== null) {
            $delivery->delete();
        }
    }

    public function isComplete(Innings $innings): bool
    {
        return $innings->completed_at !== null;
    }

    /**
     * @return array{
     *     over_no: int,
     *     balls_bowled_this_over: int,
     *     balls_per_over: int,
     *     is_last_over: bool,
     *     total_runs: int,
     *     wickets: int,
     *     is_complete: bool,
     *     balls_remaining: int,
     *     current_pair: array{position: int, players: list<array{id: int, name: string, squad_number: int|null}>}|null
     * }
     */
    public function state(Innings $innings): array
    {
        $innings->loadMissing('fixture');
        $fixture = $innings->fixture;
        $ballsPerOver = $fixture->balls_per_over;
        $countingSoFar = $this->countingDeliveries($innings);
        $legalBallLimit = $fixture->overs * $ballsPerOver;
        $overNo = intdiv($countingSoFar, $ballsPerOver) + 1;

        $currentPair = null;

        if ($innings->isOurs()) {
            $pairPosition = $this->pairPositionForOver($fixture, $overNo);
            $pair = $fixture->pairs()
                ->with(['playerA', 'playerB'])
                ->where('position', $pairPosition)
                ->first();

            if ($pair !== null) {
                $currentPair = [
                    'position' => $pair->position,
                    'players' => [
                        [
                            'id' => $pair->playerA->id,
                            'name' => $pair->playerA->displayName(),
                            'squad_number' => $pair->playerA->squad_number,
                        ],
                        [
                            'id' => $pair->playerB->id,
                            'name' => $pair->playerB->displayName(),
                            'squad_number' => $pair->playerB->squad_number,
                        ],
                    ],
                ];
            }
        }

        return [
            'over_no' => $overNo,
            'balls_bowled_this_over' => $countingSoFar % $ballsPerOver,
            'balls_per_over' => $ballsPerOver,
            'is_last_over' => $overNo === $fixture->overs,
            'total_runs' => (int) $innings->deliveries()->sum('runs'),
            'wickets' => $innings->deliveries()->where('is_out', true)->count(),
            'is_complete' => $innings->completed_at !== null,
            'balls_remaining' => max(0, $legalBallLimit - $countingSoFar),
            'current_pair' => $currentPair,
        ];
    }

    /**
     * @return array<int, array{runs: int, balls_faced: int}>
     */
    public function playerRunTotals(Innings $innings): array
    {
        $totals = [];

        $deliveries = $innings->deliveries()
            ->whereNotNull('striker_id')
            ->get(['striker_id', 'runs', 'counts_toward_over']);

        foreach ($deliveries as $delivery) {
            $strikerId = $delivery->striker_id;

            if (! isset($totals[$strikerId])) {
                $totals[$strikerId] = ['runs' => 0, 'balls_faced' => 0];
            }

            $totals[$strikerId]['runs'] += $delivery->runs;

            if ($delivery->counts_toward_over) {
                $totals[$strikerId]['balls_faced']++;
            }
        }

        return $totals;
    }

    /**
     * @return list<array{id: int, runs: int, extra_type: null|string}>
     */
    public function currentOverDeliveries(Innings $innings): array
    {
        $overNo = $this->state($innings)['over_no'];

        return $innings->deliveries()
            ->where('over_no', $overNo)
            ->orderBy('id')
            ->get(['id', 'runs', 'extra_type'])
            ->map(fn (Delivery $delivery) => [
                'id' => $delivery->id,
                'runs' => $delivery->runs,
                'extra_type' => $delivery->extra_type,
            ])
            ->values()
            ->all();
    }

    public function currentOverBowlerId(Innings $innings): ?int
    {
        $overNo = $this->state($innings)['over_no'];

        return $innings->deliveries()
            ->where('over_no', $overNo)
            ->whereNotNull('bowler_id')
            ->orderBy('id')
            ->value('bowler_id');
    }

    public function currentOverStrikerId(Innings $innings): ?int
    {
        $overNo = $this->state($innings)['over_no'];

        return $innings->deliveries()
            ->where('over_no', $overNo)
            ->whereNotNull('striker_id')
            ->orderByDesc('id')
            ->value('striker_id');
    }

    public function previousOverBowlerId(Innings $innings): ?int
    {
        $currentOver = $this->state($innings)['over_no'];

        if ($currentOver <= 1) {
            return null;
        }

        return $innings->deliveries()
            ->where('over_no', $currentOver - 1)
            ->whereNotNull('bowler_id')
            ->orderByDesc('id')
            ->value('bowler_id');
    }

    /**
     * @return list<array{position: int, label: string}>
     */
    public function upcomingPairs(Fixture $fixture, int $currentPairPosition): array
    {
        return $fixture->pairs()
            ->with(['playerA', 'playerB'])
            ->where('position', '>', $currentPairPosition)
            ->orderBy('position')
            ->get()
            ->map(fn ($pair) => [
                'position' => $pair->position,
                'label' => "Pair {$pair->position}: {$pair->playerA->displayName()} & {$pair->playerB->displayName()}",
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{
     *     status: 'home_win'|'away_win'|'tie',
     *     margin: int,
     *     home_total: int,
     *     away_total: int,
     *     home_name: string,
     *     away_name: string,
     *     winner_name: string|null
     * }
     */
    public function result(Fixture $fixture): array
    {
        $fixture->load([
            'innings' => fn ($query) => $query->orderBy('sequence'),
            'homeTeam',
            'awayTeam',
        ]);

        $innings = $fixture->innings;

        if ($innings->count() !== 2) {
            throw new RuntimeException('Both innings are required to calculate a result.');
        }

        foreach ($innings as $inningsEntry) {
            if ($inningsEntry->completed_at === null) {
                throw new RuntimeException('Both innings must be complete to calculate a result.');
            }
        }

        $homeId = $fixture->home_team_id;
        $awayId = $fixture->away_team_id;

        if ($homeId === null || $awayId === null) {
            throw new RuntimeException('Home and away teams are required to calculate a result.');
        }

        $totals = [];

        foreach ($innings as $inningsEntry) {
            $battingId = $inningsEntry->batting_team_id ?? $awayId;
            $totals[$battingId] = ($totals[$battingId] ?? 0)
                + (int) $inningsEntry->deliveries()->sum('runs');
        }

        $homeTotal = $totals[$homeId] ?? 0;
        $awayTotal = $totals[$awayId] ?? 0;
        $homeName = $fixture->homeTeam?->name ?? 'TBC';
        $awayName = $fixture->awayTeam?->name ?? 'TBC';

        if ($homeTotal > $awayTotal) {
            return [
                'status' => 'home_win',
                'margin' => $homeTotal - $awayTotal,
                'home_total' => $homeTotal,
                'away_total' => $awayTotal,
                'home_name' => $homeName,
                'away_name' => $awayName,
                'winner_name' => $homeName,
            ];
        }

        if ($awayTotal > $homeTotal) {
            return [
                'status' => 'away_win',
                'margin' => $awayTotal - $homeTotal,
                'home_total' => $homeTotal,
                'away_total' => $awayTotal,
                'home_name' => $homeName,
                'away_name' => $awayName,
                'winner_name' => $awayName,
            ];
        }

        return [
            'status' => 'tie',
            'margin' => 0,
            'home_total' => $homeTotal,
            'away_total' => $awayTotal,
            'home_name' => $homeName,
            'away_name' => $awayName,
            'winner_name' => null,
        ];
    }

    protected function countingDeliveries(Innings $innings): int
    {
        return $innings->deliveries()
            ->where('counts_toward_over', true)
            ->count();
    }

    protected function pairPositionForOver(Fixture $fixture, int $overNo): int
    {
        $oversPerPair = intdiv($fixture->overs, 4);

        return min(4, intdiv($overNo - 1, $oversPerPair) + 1);
    }
}
