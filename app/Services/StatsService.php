<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Support\Collection;

class StatsService
{
    /**
     * @return list<array{
     *     player: string,
     *     runs: int,
     *     balls: int,
     *     fours: int,
     *     fives: int,
     *     sixes: int,
     *     dismissals: int
     * }>
     */
    public function battingCard(Innings $innings): array
    {
        $innings->loadMissing('fixture');
        $fixture = $innings->fixture;

        /** @var array<int, array{position: int, order: int}> $battingOrder */
        $battingOrder = [];

        foreach ($fixture->pairs()->get(['position', 'player_a_id', 'player_b_id']) as $pair) {
            $battingOrder[$pair->player_a_id] = ['position' => $pair->position, 'order' => 0];
            $battingOrder[$pair->player_b_id] = ['position' => $pair->position, 'order' => 1];
        }

        /** @var array<int, array{player_id: int, player: string, runs: int, balls: int, fours: int, fives: int, sixes: int, dismissals: int, first_delivery_id: int}> $byStriker */
        $byStriker = [];

        $deliveries = $innings->deliveries()
            ->whereNotNull('striker_id')
            ->with('striker')
            ->orderBy('id')
            ->get();

        foreach ($deliveries as $delivery) {
            $this->accumulateBattingDelivery($byStriker, $delivery);
        }

        $figures = array_values(array_filter(
            $byStriker,
            fn (array $stats) => $stats['balls'] >= 1,
        ));

        usort($figures, function (array $a, array $b) use ($battingOrder): int {
            $orderA = $battingOrder[$a['player_id']] ?? null;
            $orderB = $battingOrder[$b['player_id']] ?? null;

            if ($orderA !== null && $orderB !== null) {
                if ($orderA['position'] !== $orderB['position']) {
                    return $orderA['position'] <=> $orderB['position'];
                }

                return $orderA['order'] <=> $orderB['order'];
            }

            if ($orderA !== null) {
                return -1;
            }

            if ($orderB !== null) {
                return 1;
            }

            if ($a['runs'] !== $b['runs']) {
                return $b['runs'] <=> $a['runs'];
            }

            return $a['first_delivery_id'] <=> $b['first_delivery_id'];
        });

        return array_map(fn (array $stats) => [
            'player' => $stats['player'],
            'runs' => $stats['runs'],
            'balls' => $stats['balls'],
            'fours' => $stats['fours'],
            'fives' => $stats['fives'],
            'sixes' => $stats['sixes'],
            'dismissals' => $stats['dismissals'],
        ], $figures);
    }

    /**
     * @return list<array{
     *     name: string,
     *     overs: string,
     *     runs: int,
     *     wickets: int,
     *     economy: float,
     *     wides: int,
     *     no_balls: int
     * }>
     */
    public function bowlingCard(Innings $innings): array
    {
        $innings->loadMissing('fixture');
        $ballsPerOver = $innings->fixture->balls_per_over;

        /** @var array<int, array{player_id: int, name: string, counting_balls: int, runs: int, wickets: int, wides: int, no_balls: int}> $byBowler */
        $byBowler = [];

        $deliveries = $innings->deliveries()
            ->whereNotNull('bowler_id')
            ->with('bowler')
            ->get();

        foreach ($deliveries as $delivery) {
            $this->accumulateBowlingDelivery($byBowler, $delivery);
        }

        $figures = [];

        foreach ($byBowler as $stats) {
            $figures[] = $this->formatBowlingRow($stats, $ballsPerOver);
        }

        usort($figures, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $figures;
    }

    /**
     * @return list<array{
     *     player: string,
     *     innings: int,
     *     runs: int,
     *     balls: int,
     *     strike_rate: float,
     *     fours: int,
     *     fives: int,
     *     sixes: int,
     *     dismissals: int,
     *     best: int
     * }>
     */
    public function seasonBatting(Season $season): array
    {
        return $this->battingLeaderboard($season);
    }

    /**
     * Batting leaderboard for one season, or all-time when $season is null.
     * Optionally narrow to players belonging to $teamId.
     *
     * @return list<array{
     *     player: string,
     *     team_id: int|null,
     *     innings: int,
     *     runs: int,
     *     balls: int,
     *     fours: int,
     *     fives: int,
     *     sixes: int,
     *     dismissals: int,
     *     best: int,
     *     strike_rate: float
     * }>
     */
    public function battingLeaderboard(?Season $season = null, ?int $teamId = null): array
    {
        /** @var array<int, array{player: string, team_id: int|null, innings: int, runs: int, balls: int, fours: int, fives: int, sixes: int, dismissals: int, best: int}> $byPlayer */
        $byPlayer = [];

        $inningsList = Innings::query()
            ->whereNotNull('batting_team_id')
            ->whereHas('fixture', function ($query) use ($season) {
                if ($season !== null) {
                    $query->where('season_id', $season->id);
                }
            })
            ->with(['deliveries.striker'])
            ->get();

        foreach ($inningsList as $innings) {
            /** @var array<int, array{player_id: int, player: string, team_id: int|null, runs: int, balls: int, fours: int, fives: int, sixes: int, dismissals: int, first_delivery_id: int}> $inningsStrikers */
            $inningsStrikers = [];

            foreach ($innings->deliveries->whereNotNull('striker_id') as $delivery) {
                // Guest slots are scoreable but excluded from leaderboards.
                // Soft-deleted players stay on match cards but leave the leaderboard.
                if ($delivery->striker?->is_guest || $delivery->striker?->trashed()) {
                    continue;
                }

                $this->accumulateBattingDelivery($inningsStrikers, $delivery);
            }

            foreach ($inningsStrikers as $strikerId => $stats) {
                if ($stats['balls'] < 1) {
                    continue;
                }

                if ($teamId !== null && $stats['team_id'] !== $teamId) {
                    continue;
                }

                if (! isset($byPlayer[$strikerId])) {
                    $byPlayer[$strikerId] = [
                        'player' => $stats['player'],
                        'team_id' => $stats['team_id'],
                        'innings' => 0,
                        'runs' => 0,
                        'balls' => 0,
                        'fours' => 0,
                        'fives' => 0,
                        'sixes' => 0,
                        'dismissals' => 0,
                        'best' => 0,
                    ];
                }

                $byPlayer[$strikerId]['innings']++;
                $byPlayer[$strikerId]['runs'] += $stats['runs'];
                $byPlayer[$strikerId]['balls'] += $stats['balls'];
                $byPlayer[$strikerId]['fours'] += $stats['fours'];
                $byPlayer[$strikerId]['fives'] += $stats['fives'];
                $byPlayer[$strikerId]['sixes'] += $stats['sixes'];
                $byPlayer[$strikerId]['dismissals'] += $stats['dismissals'];
                $byPlayer[$strikerId]['best'] = max($byPlayer[$strikerId]['best'], $stats['runs']);
            }
        }

        $rows = [];

        foreach ($byPlayer as $playerId => $stats) {
            $strikeRate = $stats['balls'] > 0
                ? round($stats['runs'] / $stats['balls'] * 100, 1)
                : 0.0;

            $rows[] = [
                ...$stats,
                'strike_rate' => $strikeRate,
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['runs'] <=> $a['runs']);

        return $rows;
    }

    /**
     * @return list<array{
     *     player: string,
     *     innings: int,
     *     overs: string,
     *     runs: int,
     *     wickets: int,
     *     economy: float,
     *     wides: int,
     *     no_balls: int,
     *     best: string
     * }>
     */
    public function seasonBowling(Season $season): array
    {
        return $this->bowlingLeaderboard($season);
    }

    /**
     * Bowling leaderboard for one season, or all-time when $season is null.
     * Optionally narrow to players belonging to $teamId.
     *
     * @return list<array{
     *     player: string,
     *     team_id: int|null,
     *     innings: int,
     *     overs: string,
     *     runs: int,
     *     wickets: int,
     *     economy: float,
     *     wides: int,
     *     no_balls: int,
     *     best: string
     * }>
     */
    public function bowlingLeaderboard(?Season $season = null, ?int $teamId = null): array
    {
        /** @var array<int, array{player: string, team_id: int|null, innings: int, counting_balls: int, runs: int, wickets: int, wides: int, no_balls: int, overs_decimal: float, best_wickets: int, best_runs: int}> $byPlayer */
        $byPlayer = [];

        $inningsList = Innings::query()
            ->whereHas('fixture', function ($query) use ($season) {
                if ($season !== null) {
                    $query->where('season_id', $season->id);
                }
            })
            ->with(['deliveries.bowler', 'fixture'])
            ->get();

        foreach ($inningsList as $innings) {
            $ballsPerOver = $innings->fixture->balls_per_over;

            /** @var array<int, array{player_id: int, name: string, team_id: int|null, counting_balls: int, runs: int, wickets: int, wides: int, no_balls: int}> $inningsBowlers */
            $inningsBowlers = [];

            foreach ($innings->deliveries->whereNotNull('bowler_id') as $delivery) {
                // Guest slots are scoreable but excluded from leaderboards.
                // Soft-deleted players stay on match cards but leave the leaderboard.
                if ($delivery->bowler?->is_guest || $delivery->bowler?->trashed()) {
                    continue;
                }

                $this->accumulateBowlingDelivery($inningsBowlers, $delivery);
            }

            foreach ($inningsBowlers as $bowlerId => $stats) {
                if ($teamId !== null && $stats['team_id'] !== $teamId) {
                    continue;
                }

                if (! isset($byPlayer[$bowlerId])) {
                    $byPlayer[$bowlerId] = [
                        'player' => $stats['name'],
                        'team_id' => $stats['team_id'],
                        'innings' => 0,
                        'counting_balls' => 0,
                        'runs' => 0,
                        'wickets' => 0,
                        'wides' => 0,
                        'no_balls' => 0,
                        'overs_decimal' => 0.0,
                        'best_wickets' => 0,
                        'best_runs' => 0,
                    ];
                }

                $byPlayer[$bowlerId]['innings']++;
                $byPlayer[$bowlerId]['counting_balls'] += $stats['counting_balls'];
                $byPlayer[$bowlerId]['runs'] += $stats['runs'];
                $byPlayer[$bowlerId]['wickets'] += $stats['wickets'];
                $byPlayer[$bowlerId]['wides'] += $stats['wides'];
                $byPlayer[$bowlerId]['no_balls'] += $stats['no_balls'];
                $byPlayer[$bowlerId]['overs_decimal'] += $stats['counting_balls'] / $ballsPerOver;

                if (
                    $stats['wickets'] > $byPlayer[$bowlerId]['best_wickets']
                    || (
                        $stats['wickets'] === $byPlayer[$bowlerId]['best_wickets']
                        && $stats['runs'] < $byPlayer[$bowlerId]['best_runs']
                    )
                ) {
                    $byPlayer[$bowlerId]['best_wickets'] = $stats['wickets'];
                    $byPlayer[$bowlerId]['best_runs'] = $stats['runs'];
                }
            }
        }

        $defaultBallsPerOver = 6;
        if ($season !== null) {
            $defaultBallsPerOver = (int) ($season->fixtures()->value('balls_per_over') ?? 6);
        } elseif ($inningsList->isNotEmpty()) {
            $defaultBallsPerOver = (int) ($inningsList->first()->fixture->balls_per_over ?? 6);
        }

        $rows = [];

        foreach ($byPlayer as $bowlerId => $stats) {
            $economy = $stats['overs_decimal'] > 0
                ? round($stats['runs'] / $stats['overs_decimal'], 1)
                : 0.0;

            $rows[] = [
                'player' => $stats['player'],
                'team_id' => $stats['team_id'],
                'innings' => $stats['innings'],
                'overs' => $this->formatOvers($stats['counting_balls'], $defaultBallsPerOver),
                'runs' => $stats['runs'],
                'wickets' => $stats['wickets'],
                'economy' => $economy,
                'wides' => $stats['wides'],
                'no_balls' => $stats['no_balls'],
                'best' => "{$stats['best_wickets']}/{$stats['best_runs']}",
            ];
        }

        usort($rows, function (array $a, array $b) {
            if ($a['wickets'] !== $b['wickets']) {
                return $b['wickets'] <=> $a['wickets'];
            }

            return $a['economy'] <=> $b['economy'];
        });

        return $rows;
    }

    /**
     * Team W/L/T standings for one season, or all-time per team when $season is null.
     * Fixtures without both teams are excluded from standings.
     * Points = 2 per win, 1 per tie; sorted by points desc, then wins.
     *
     * @return list<array{team: string, played: int, won: int, lost: int, tied: int, points: int}>
     */
    public function standings(?Season $season = null): array
    {
        $records = $this->buildStandingsRecords($season);

        if ($records === []) {
            return [];
        }

        $teams = Team::query()
            ->whereIn('id', array_keys($records))
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($records as $teamId => $record) {
            $name = $teams->get($teamId)?->name;

            if ($name === null || $name === '') {
                continue;
            }

            $rows[] = $this->withStandingPoints([
                'team' => $name,
                ...$record,
            ]);
        }

        usort($rows, function (array $a, array $b) {
            if ($a['points'] !== $b['points']) {
                return $b['points'] <=> $a['points'];
            }

            return $b['won'] <=> $a['won'];
        });

        return $rows;
    }

    /**
     * @param  array{team: string, played: int, won: int, lost: int, tied: int}  $row
     * @return array{team: string, played: int, won: int, lost: int, tied: int, points: int}
     */
    protected function withStandingPoints(array $row): array
    {
        return [
            ...$row,
            'points' => ($row['won'] * 2) + $row['tied'],
        ];
    }

    /**
     * @return list<array{
     *     player_a: string,
     *     player_b: string,
     *     blocks_batted: int,
     *     total_runs: int,
     *     best_block: int,
     *     average_per_block: float
     * }>
     */
    public function pairingStats(Season $season): array
    {
        /** @var array<string, array{player_a: string, player_b: string, blocks_batted: int, total_runs: int, best_block: int}> $byPair */
        $byPair = [];

        $inningsList = Innings::query()
            ->whereHas('fixture', fn ($query) => $query->where('season_id', $season->id))
            ->whereNotNull('batting_team_id')
            ->with([
                'fixture',
                'battingBlocks.playerA',
                'battingBlocks.playerB',
                'deliveries',
            ])
            ->get();

        foreach ($inningsList as $innings) {
            $fixtureOvers = $innings->fixture->overs;

            foreach ($innings->battingBlocks as $block) {
                if ($block->player_a_id === null || $block->player_b_id === null) {
                    continue;
                }

                if ($block->playerA?->is_guest || $block->playerB?->is_guest) {
                    continue;
                }

                [$startOver, $endOver] = $this->blockOverRange(
                    $block->block_number,
                    $fixtureOvers,
                );

                $blockRuns = 0;

                foreach ($innings->deliveries as $delivery) {
                    if ($delivery->over_no < $startOver || $delivery->over_no > $endOver) {
                        continue;
                    }

                    $blockRuns += $delivery->runs;
                }

                $lowerId = min($block->player_a_id, $block->player_b_id);
                $upperId = max($block->player_a_id, $block->player_b_id);
                $key = "{$lowerId}:{$upperId}";

                if (! isset($byPair[$key])) {
                    $lowerPlayer = $block->player_a_id === $lowerId
                        ? $block->playerA
                        : $block->playerB;
                    $upperPlayer = $block->player_b_id === $upperId
                        ? $block->playerB
                        : $block->playerA;

                    $byPair[$key] = [
                        'player_a' => $this->formatPlayerLabel($lowerPlayer),
                        'player_b' => $this->formatPlayerLabel($upperPlayer),
                        'blocks_batted' => 0,
                        'total_runs' => 0,
                        'best_block' => 0,
                    ];
                }

                $byPair[$key]['blocks_batted']++;
                $byPair[$key]['total_runs'] += $blockRuns;
                $byPair[$key]['best_block'] = max(
                    $byPair[$key]['best_block'],
                    $blockRuns,
                );
            }
        }

        $rows = array_map(function (array $stats) {
            $average = $stats['blocks_batted'] > 0
                ? round($stats['total_runs'] / $stats['blocks_batted'], 1)
                : 0.0;

            return [
                ...$stats,
                'average_per_block' => $average,
            ];
        }, array_values($byPair));

        usort($rows, fn (array $a, array $b) => $b['total_runs'] <=> $a['total_runs']);

        return $rows;
    }

    /**
     * Season/team standings (W/L/T). Only completed fixtures with home and away teams count.
     *
     * @return array{played: int, won: int, lost: int, tied: int}
     */
    public function teamRecord(Season $season): array
    {
        if ($season->team_id === null) {
            $season->refresh();
        }

        if ($season->team_id === null) {
            return [
                'played' => 0,
                'won' => 0,
                'lost' => 0,
                'tied' => 0,
            ];
        }

        $records = $this->buildStandingsRecords($season);

        return $records[$season->team_id] ?? [
            'played' => 0,
            'won' => 0,
            'lost' => 0,
            'tied' => 0,
        ];
    }

    /**
     * @return array<int, array{played: int, won: int, lost: int, tied: int}>
     */
    protected function buildStandingsRecords(?Season $season): array
    {
        /** @var array<int, array{played: int, won: int, lost: int, tied: int}> $records */
        $records = [];

        foreach ($this->fixturesForStandings($season) as $fixture) {
            $homeId = $fixture->home_team_id;
            $awayId = $fixture->away_team_id;

            if ($homeId === null || $awayId === null) {
                continue;
            }

            if ($fixture->innings->count() !== 2) {
                continue;
            }

            if ($fixture->innings->contains(fn (Innings $innings) => $innings->completed_at === null)) {
                continue;
            }

            $totals = [];

            foreach ($fixture->innings as $innings) {
                $battingId = $this->resolveBattingTeamId($fixture, $innings);

                if ($battingId === null) {
                    continue 2;
                }

                $totals[$battingId] = ($totals[$battingId] ?? 0) + $this->inningsRunsTotal($innings);
            }

            if (! isset($totals[$homeId], $totals[$awayId])) {
                continue;
            }

            $homeTotal = $totals[$homeId];
            $awayTotal = $totals[$awayId];

            foreach ([$homeId, $awayId] as $teamId) {
                if (! isset($records[$teamId])) {
                    $records[$teamId] = [
                        'played' => 0,
                        'won' => 0,
                        'lost' => 0,
                        'tied' => 0,
                    ];
                }

                $records[$teamId]['played']++;
            }

            if ($homeTotal > $awayTotal) {
                $records[$homeId]['won']++;
                $records[$awayId]['lost']++;
            } elseif ($homeTotal < $awayTotal) {
                $records[$awayId]['won']++;
                $records[$homeId]['lost']++;
            } else {
                $records[$homeId]['tied']++;
                $records[$awayId]['tied']++;
            }
        }

        return $records;
    }

    /**
     * @return Collection<int, Fixture>
     */
    protected function fixturesForStandings(?Season $season): Collection
    {
        $query = Fixture::query()
            ->whereNotNull('home_team_id')
            ->whereNotNull('away_team_id')
            ->with(['innings' => fn ($query) => $query->orderBy('sequence')]);

        if ($season !== null) {
            $query->where('season_id', $season->id);
        }

        return $query->get();
    }

    protected function resolveBattingTeamId(Fixture $fixture, Innings $innings): ?int
    {
        if ($innings->batting_team_id !== null) {
            return $innings->batting_team_id;
        }

        return $fixture->away_team_id;
    }

    protected function inningsRunsTotal(Innings $innings): int
    {
        return (int) $innings->deliveries()->sum('runs');
    }

    /**
     * @param  array<int, array{player_id: int, player: string, team_id: int|null, runs: int, balls: int, fours: int, fives: int, sixes: int, dismissals: int, first_delivery_id: int}>  $byStriker
     */
    protected function accumulateBattingDelivery(array &$byStriker, Delivery $delivery): void
    {
        $strikerId = $delivery->striker_id;

        if ($strikerId === null || $delivery->striker === null) {
            return;
        }

        if (! isset($byStriker[$strikerId])) {
            $byStriker[$strikerId] = [
                'player_id' => $strikerId,
                'player' => $this->formatPlayerLabel($delivery->striker),
                'team_id' => $delivery->striker->team_id,
                'runs' => 0,
                'balls' => 0,
                'fours' => 0,
                'fives' => 0,
                'sixes' => 0,
                'dismissals' => 0,
                'first_delivery_id' => $delivery->id,
            ];
        }

        $byStriker[$strikerId]['runs'] += $delivery->runs;

        if ($delivery->counts_toward_over) {
            $byStriker[$strikerId]['balls']++;
        }

        if ($delivery->runs === 4 && ! $delivery->is_out && $delivery->extra_type === null) {
            $byStriker[$strikerId]['fours']++;
        }

        if ($delivery->runs === 5 && ! $delivery->is_out && $delivery->extra_type === null) {
            $byStriker[$strikerId]['fives']++;
        }

        if ($delivery->runs === 6 && ! $delivery->is_out && $delivery->extra_type === null) {
            $byStriker[$strikerId]['sixes']++;
        }

        if ($delivery->is_out) {
            $byStriker[$strikerId]['dismissals']++;
        }
    }

    /**
     * @param  array<int, array{player_id: int, name: string, team_id: int|null, counting_balls: int, runs: int, wickets: int, wides: int, no_balls: int}>  $byBowler
     */
    protected function accumulateBowlingDelivery(array &$byBowler, Delivery $delivery): void
    {
        $bowlerId = $delivery->bowler_id;

        if ($bowlerId === null || $delivery->bowler === null) {
            return;
        }

        if (! isset($byBowler[$bowlerId])) {
            $byBowler[$bowlerId] = [
                'player_id' => $bowlerId,
                'name' => $this->formatPlayerLabel($delivery->bowler),
                'team_id' => $delivery->bowler->team_id,
                'counting_balls' => 0,
                'runs' => 0,
                'wickets' => 0,
                'wides' => 0,
                'no_balls' => 0,
            ];
        }

        $byBowler[$bowlerId]['runs'] += $delivery->runs;

        if ($delivery->is_out) {
            $byBowler[$bowlerId]['wickets']++;
        }

        if ($delivery->extra_type === 'wide') {
            $byBowler[$bowlerId]['wides']++;
        }

        if ($delivery->extra_type === 'no_ball') {
            $byBowler[$bowlerId]['no_balls']++;
        }

        if ($delivery->counts_toward_over) {
            $byBowler[$bowlerId]['counting_balls']++;
        }
    }

    /**
     * @param  array{player_id: int, name: string, counting_balls: int, runs: int, wickets: int, wides: int, no_balls: int}  $stats
     * @return array{name: string, overs: string, runs: int, wickets: int, economy: float, wides: int, no_balls: int}
     */
    protected function formatBowlingRow(array $stats, int $ballsPerOver): array
    {
        $oversDecimal = $stats['counting_balls'] / $ballsPerOver;
        $economy = $oversDecimal > 0
            ? round($stats['runs'] / $oversDecimal, 1)
            : 0.0;

        return [
            'name' => $stats['name'],
            'overs' => $this->formatOvers($stats['counting_balls'], $ballsPerOver),
            'runs' => $stats['runs'],
            'wickets' => $stats['wickets'],
            'economy' => $economy,
            'wides' => $stats['wides'],
            'no_balls' => $stats['no_balls'],
        ];
    }

    protected function formatOvers(int $countingBalls, int $ballsPerOver): string
    {
        $completedOvers = intdiv($countingBalls, $ballsPerOver);
        $partialBalls = $countingBalls % $ballsPerOver;

        return $partialBalls === 0
            ? (string) $completedOvers
            : "{$completedOvers}.{$partialBalls}";
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function blockOverRange(int $blockNumber, int $fixtureOvers): array
    {
        $oversPerBlock = intdiv($fixtureOvers, 4);
        $startOver = ($blockNumber - 1) * $oversPerBlock + 1;
        $endOver = $blockNumber * $oversPerBlock;

        return [$startOver, $endOver];
    }

    protected function formatPlayerLabel(?Player $player): string
    {
        if ($player === null) {
            return 'Unknown';
        }

        return $player->displayName();
    }
}
