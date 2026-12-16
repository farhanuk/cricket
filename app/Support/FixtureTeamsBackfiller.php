<?php

namespace App\Support;

use App\Models\Fixture;

class FixtureTeamsBackfiller
{
    /**
     * Idempotent backfill of fixtures.home_team_id from season.team_id when missing.
     *
     * @param  callable(string): void|null  $log
     * @return array{
     *     scanned: int,
     *     home_set: int,
     *     unchanged: int
     * }
     */
    public static function run(?callable $log = null, bool $dryRun = false): array
    {
        $log ??= static fn (string $message): mixed => null;

        $scanned = 0;
        $homeSet = 0;
        $unchanged = 0;

        Fixture::query()
            ->with(['season:id,team_id'])
            ->orderBy('id')
            ->each(function (Fixture $fixture) use ($log, $dryRun, &$scanned, &$homeSet, &$unchanged): void {
                $scanned++;

                $homeTeamId = $fixture->season?->team_id;

                if ($homeTeamId === null || $fixture->home_team_id === $homeTeamId) {
                    $unchanged++;

                    return;
                }

                if ($fixture->home_team_id !== null) {
                    $unchanged++;

                    return;
                }

                $homeSet++;

                if ($dryRun) {
                    return;
                }

                $fixture->forceFill(['home_team_id' => $homeTeamId])->saveQuietly();
                $log("[Home] Fixture #{$fixture->id}: set home_team_id={$homeTeamId}.");
            });

        return [
            'scanned' => $scanned,
            'home_set' => $homeSet,
            'unchanged' => $unchanged,
        ];
    }
}
