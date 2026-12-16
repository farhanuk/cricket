<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Collection;

class FixtureTeamsBackfiller
{
    /**
     * Idempotent backfill of fixtures.home_team_id / away_team_id.
     *
     * home_team_id ← season.team_id (the fixture's current "our"/home side)
     * away_team_id ← teams.name matching fixtures.opponent (case-insensitive);
     *                left null when opponent is empty, placeholder, or unmatched
     *
     * @param  callable(string): void|null  $log
     * @return array{
     *     scanned: int,
     *     home_set: int,
     *     away_set: int,
     *     unchanged: int,
     *     unresolved: list<array{id: int, opponent: string, season_id: int}>
     * }
     */
    public static function run(?callable $log = null, bool $dryRun = false): array
    {
        $log ??= static fn (string $message): mixed => null;

        /** @var Collection<string, int> $teamsByLowerName */
        $teamsByLowerName = Team::query()
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Team $team) => [mb_strtolower(trim($team->name)) => $team->id]);

        $scanned = 0;
        $homeSet = 0;
        $awaySet = 0;
        $unchanged = 0;
        $unresolved = [];

        Fixture::query()
            ->with(['season:id,team_id'])
            ->orderBy('id')
            ->each(function (Fixture $fixture) use (
                $teamsByLowerName,
                $log,
                $dryRun,
                &$scanned,
                &$homeSet,
                &$awaySet,
                &$unchanged,
                &$unresolved,
            ): void {
                $scanned++;

                $homeTeamId = $fixture->season?->team_id;
                $awayTeamId = self::resolveAwayTeamId($fixture, $teamsByLowerName);

                if (
                    $awayTeamId === null
                    && ! $fixture->is_placeholder_opponent
                    && filled(trim((string) $fixture->opponent))
                ) {
                    $unresolved[] = [
                        'id' => $fixture->id,
                        'opponent' => (string) $fixture->opponent,
                        'season_id' => $fixture->season_id,
                    ];
                    $log("[Away] Fixture #{$fixture->id}: no team matched opponent \"{$fixture->opponent}\" — leaving away_team_id null.");
                }

                $updates = [];

                if ($fixture->home_team_id !== $homeTeamId) {
                    $updates['home_team_id'] = $homeTeamId;
                    $homeSet++;
                }

                if ($fixture->away_team_id !== $awayTeamId) {
                    $updates['away_team_id'] = $awayTeamId;
                    $awaySet++;
                }

                if ($updates === []) {
                    $unchanged++;

                    return;
                }

                if ($dryRun) {
                    return;
                }

                $fixture->forceFill($updates)->saveQuietly();
            });

        return [
            'scanned' => $scanned,
            'home_set' => $homeSet,
            'away_set' => $awaySet,
            'unchanged' => $unchanged,
            'unresolved' => $unresolved,
        ];
    }

    /**
     * @param  Collection<string, int>|array<string, int>  $teamsByLowerName
     */
    protected static function resolveAwayTeamId(Fixture $fixture, Collection|array $teamsByLowerName): ?int
    {
        if ($fixture->is_placeholder_opponent) {
            return null;
        }

        $opponent = trim((string) $fixture->opponent);

        if ($opponent === '') {
            return null;
        }

        $key = mb_strtolower($opponent);

        if ($teamsByLowerName instanceof Collection) {
            return $teamsByLowerName->get($key);
        }

        return $teamsByLowerName[$key] ?? null;
    }
}
