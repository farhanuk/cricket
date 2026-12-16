<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\Innings;

class InningsTeamsBackfiller
{
    /**
     * Idempotent backfill: every innings gets a real batting_team_id (home or away),
     * and first_innings_team_id is set to the team that bats first (defaults to home).
     *
     * Legacy convention: batting_team_id null = opposition / "them".
     *
     * @param  callable(string): void|null  $log
     * @return array{
     *     fixtures: int,
     *     innings_updated: int,
     *     first_innings_set: int,
     *     unresolved: list<array{fixture_id: int, innings_id: int, reason: string}>
     * }
     */
    public static function run(?callable $log = null, bool $dryRun = false): array
    {
        $log ??= static fn (string $message): mixed => null;

        $fixtures = 0;
        $inningsUpdated = 0;
        $firstInningsSet = 0;
        $unresolved = [];

        Fixture::query()
            ->with(['season:id,team_id', 'innings' => fn ($query) => $query->orderBy('sequence')])
            ->orderBy('id')
            ->each(function (Fixture $fixture) use (
                $log,
                $dryRun,
                &$fixtures,
                &$inningsUpdated,
                &$firstInningsSet,
                &$unresolved,
            ): void {
                $fixtures++;

                $homeId = $fixture->home_team_id ?? $fixture->season?->team_id;
                $awayId = $fixture->away_team_id;
                $seasonTeamId = $fixture->season?->team_id;

                // Legacy "our" side is the season team when present; otherwise home.
                $ourTeamId = $seasonTeamId ?? $homeId;
                $otherTeamId = null;

                if ($ourTeamId !== null) {
                    if ($awayId !== null && $awayId !== $ourTeamId) {
                        $otherTeamId = $awayId;
                    } elseif ($homeId !== null && $homeId !== $ourTeamId) {
                        $otherTeamId = $homeId;
                    }
                }

                foreach ($fixture->innings as $innings) {
                    $resolved = self::resolveBattingTeamId(
                        $innings,
                        $ourTeamId,
                        $otherTeamId,
                        $homeId,
                        $awayId,
                    );

                    if ($resolved === null) {
                        $unresolved[] = [
                            'fixture_id' => $fixture->id,
                            'innings_id' => $innings->id,
                            'reason' => $innings->batting_team_id === null
                                ? 'null opposition innings but no resolvable other team'
                                : 'batting_team_id set but not home/away',
                        ];
                        $log("[Innings] #{$innings->id} fixture #{$fixture->id}: could not resolve batting team.");

                        continue;
                    }

                    if ($innings->batting_team_id !== $resolved) {
                        $inningsUpdated++;
                        $log("[Innings] #{$innings->id}: batting_team_id ".($innings->batting_team_id ?? 'null')." → {$resolved}");

                        if (! $dryRun) {
                            $innings->forceFill(['batting_team_id' => $resolved])->saveQuietly();
                            $innings->batting_team_id = $resolved;
                        }
                    }
                }

                $batsFirst = self::resolveBatsFirstTeamId($fixture, $ourTeamId, $otherTeamId, $homeId);

                if ($batsFirst !== null && $fixture->first_innings_team_id !== $batsFirst) {
                    $firstInningsSet++;
                    $log("[Fixture] #{$fixture->id}: first_innings_team_id ".($fixture->first_innings_team_id ?? 'null')." → {$batsFirst}");

                    if (! $dryRun) {
                        $fixture->forceFill(['first_innings_team_id' => $batsFirst])->saveQuietly();
                    }
                }
            });

        return [
            'fixtures' => $fixtures,
            'innings_updated' => $inningsUpdated,
            'first_innings_set' => $firstInningsSet,
            'unresolved' => $unresolved,
        ];
    }

    protected static function resolveBattingTeamId(
        Innings $innings,
        ?int $ourTeamId,
        ?int $otherTeamId,
        ?int $homeId,
        ?int $awayId,
    ): ?int {
        // Already a real home/away id — keep it.
        if (
            $innings->batting_team_id !== null
            && (
                $innings->batting_team_id === $homeId
                || $innings->batting_team_id === $awayId
                || $innings->batting_team_id === $ourTeamId
            )
        ) {
            // Prefer mapping "our" season team onto home when both exist and match.
            if (
                $homeId !== null
                && $ourTeamId !== null
                && $innings->batting_team_id === $ourTeamId
            ) {
                return $homeId;
            }

            return $innings->batting_team_id;
        }

        // Legacy null = opposition / "them".
        if ($innings->batting_team_id === null) {
            return $otherTeamId ?? $awayId;
        }

        return $innings->batting_team_id;
    }

    protected static function resolveBatsFirstTeamId(
        Fixture $fixture,
        ?int $ourTeamId,
        ?int $otherTeamId,
        ?int $homeId,
    ): ?int {
        $firstInnings = $fixture->innings->firstWhere('sequence', 1);

        if ($firstInnings?->batting_team_id !== null) {
            // After resolve pass, prefer the in-memory value when dry-run hasn't saved.
            $resolvedFirst = $firstInnings->batting_team_id;

            return $resolvedFirst;
        }

        // Historical: first_innings_team_id null meant "them" bat first.
        if ($fixture->first_innings_team_id === null && $otherTeamId !== null) {
            return $otherTeamId;
        }

        if ($fixture->first_innings_team_id !== null) {
            if (
                $homeId !== null
                && $ourTeamId !== null
                && $fixture->first_innings_team_id === $ourTeamId
            ) {
                return $homeId;
            }

            return $fixture->first_innings_team_id;
        }

        return $homeId ?? $ourTeamId;
    }
}
