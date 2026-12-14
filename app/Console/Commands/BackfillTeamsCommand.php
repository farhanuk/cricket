<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillTeamsCommand extends Command
{
    private const PRIMARY_TEAM_NAME = 'Drive to Survive';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'teams:backfill
        {--dry-run : Print what would be done without writing any changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill primary team, player team associations, opponent teams, and user team link';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('DRY RUN — no database changes will be written.');
            $this->newLine();
        }

        $runner = function () use ($dryRun): void {
            $primaryTeam = $this->handlePrimaryTeam($dryRun);
            $playersSummary = $this->handlePlayers($primaryTeam, $dryRun);
            $opponentsSummary = $this->handleOpponentTeams($dryRun);
            $userSummary = $this->handleUser($primaryTeam, $dryRun);

            $this->newLine();
            $this->info($dryRun ? 'Summary (dry run):' : 'Summary:');
            $this->line("  Primary team: {$primaryTeam['status']} ({$primaryTeam['name']})");
            if ($primaryTeam['demoted'] > 0) {
                $verb = $dryRun ? 'Would unset' : 'Unset';
                $this->line("  Other primary flags: {$verb} is_primary on {$primaryTeam['demoted']} team(s)");
            }
            $this->line("  Players: {$playersSummary['associated']} ".($dryRun ? 'would be associated' : 'associated').", {$playersSummary['skipped']} already associated (skipped)");
            $this->line("  Opponent teams: {$opponentsSummary['created']} ".($dryRun ? 'would be created' : 'created').", {$opponentsSummary['skipped']} already existed (skipped)");
            $this->line("  User link: {$userSummary}");
        };

        if ($dryRun) {
            $runner();
        } else {
            DB::transaction($runner);
        }

        return self::SUCCESS;
    }

    /**
     * @return array{team: Team|null, name: string, status: string, demoted: int}
     */
    protected function handlePrimaryTeam(bool $dryRun): array
    {
        $existing = Team::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(self::PRIMARY_TEAM_NAME)])
            ->first();

        $otherPrimariesQuery = Team::query()->where('is_primary', true);
        if ($existing !== null) {
            $otherPrimariesQuery->where('id', '!=', $existing->id);
        }
        $otherPrimaries = $otherPrimariesQuery->get();

        if ($existing === null) {
            $this->line($dryRun
                ? '[Primary] Would create team "'.self::PRIMARY_TEAM_NAME.'" with is_primary = true.'
                : '[Primary] Created team "'.self::PRIMARY_TEAM_NAME.'" with is_primary = true.');

            $team = null;
            if (! $dryRun) {
                if ($otherPrimaries->isNotEmpty()) {
                    Team::query()->whereIn('id', $otherPrimaries->pluck('id'))->update(['is_primary' => false]);
                }

                $team = Team::create([
                    'name' => self::PRIMARY_TEAM_NAME,
                    'is_primary' => true,
                ]);
            }

            foreach ($otherPrimaries as $other) {
                $this->line($dryRun
                    ? "[Primary] Would unset is_primary on \"{$other->name}\" (ID {$other->id})."
                    : "[Primary] Unset is_primary on \"{$other->name}\" (ID {$other->id}).");
            }

            return [
                'team' => $team,
                'name' => self::PRIMARY_TEAM_NAME,
                'status' => $dryRun ? 'would create & mark primary' : 'created & marked primary',
                'demoted' => $otherPrimaries->count(),
            ];
        }

        if ($otherPrimaries->isNotEmpty()) {
            foreach ($otherPrimaries as $other) {
                $this->line($dryRun
                    ? "[Primary] Would unset is_primary on \"{$other->name}\" (ID {$other->id})."
                    : "[Primary] Unset is_primary on \"{$other->name}\" (ID {$other->id}).");
            }

            if (! $dryRun) {
                Team::query()->whereIn('id', $otherPrimaries->pluck('id'))->update(['is_primary' => false]);
            }
        }

        if (! $existing->is_primary) {
            $this->line($dryRun
                ? "[Primary] Would mark existing team \"{$existing->name}\" (ID {$existing->id}) as primary."
                : "[Primary] Marked existing team \"{$existing->name}\" (ID {$existing->id}) as primary.");

            if (! $dryRun) {
                $existing->update(['is_primary' => true]);
            }

            return [
                'team' => $existing,
                'name' => $existing->name,
                'status' => $dryRun ? 'would mark primary' : 'marked primary',
                'demoted' => $otherPrimaries->count(),
            ];
        }

        $this->line("[Primary] Team \"{$existing->name}\" (ID {$existing->id}) is already primary (skipped).");

        return [
            'team' => $existing,
            'name' => $existing->name,
            'status' => 'already primary',
            'demoted' => $otherPrimaries->count(),
        ];
    }

    /**
     * @param  array{team: Team|null, name: string, status: string, demoted: int}  $primaryTeam
     * @return array{associated: int, skipped: int}
     */
    protected function handlePlayers(array $primaryTeam, bool $dryRun): array
    {
        $unassignedCount = Player::query()->whereNull('team_id')->count();
        $assignedCount = Player::query()->whereNotNull('team_id')->count();

        if ($unassignedCount === 0) {
            $this->line("[Players] No players missing a team ({$assignedCount} already associated, skipped).");

            return ['associated' => 0, 'skipped' => $assignedCount];
        }

        if ($dryRun) {
            $this->line("[Players] Would associate {$unassignedCount} player(s) missing a team with \"{$primaryTeam['name']}\" ({$assignedCount} already associated, skipped).");

            return ['associated' => $unassignedCount, 'skipped' => $assignedCount];
        }

        /** @var Team $team */
        $team = $primaryTeam['team'];
        $updated = Player::query()->whereNull('team_id')->update(['team_id' => $team->id]);

        $this->line("[Players] Associated {$updated} player(s) with \"{$team->name}\" ({$assignedCount} already associated, skipped).");

        return ['associated' => $updated, 'skipped' => $assignedCount];
    }

    /**
     * @return array{created: int, skipped: int}
     */
    protected function handleOpponentTeams(bool $dryRun): array
    {
        $existingLowerNames = Team::query()
            ->pluck('name')
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->flip()
            ->all();

        // Ensure the primary team name is counted as known even during a dry run where it doesn't exist yet.
        $existingLowerNames[mb_strtolower(self::PRIMARY_TEAM_NAME)] = true;

        $opponents = Fixture::query()
            ->whereNotNull('opponent')
            ->distinct()
            ->orderBy('opponent')
            ->pluck('opponent')
            ->map(fn (string $name) => trim($name))
            ->filter(fn (string $name) => $name !== '')
            ->values();

        $created = 0;
        $skipped = 0;
        $seenInRun = [];

        foreach ($opponents as $opponentName) {
            $lower = mb_strtolower($opponentName);

            if (isset($seenInRun[$lower])) {
                continue;
            }
            $seenInRun[$lower] = true;

            if (isset($existingLowerNames[$lower])) {
                $this->line("[Opponents] Skipped \"{$opponentName}\" (team already exists).");
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $this->line("[Opponents] Would create team \"{$opponentName}\".");
            } else {
                Team::create([
                    'name' => $opponentName,
                    'is_primary' => false,
                ]);
                $this->line("[Opponents] Created team \"{$opponentName}\".");
            }

            $existingLowerNames[$lower] = true;
            $created++;
        }

        if ($opponents->isEmpty()) {
            $this->line('[Opponents] No opponent names found on fixtures.');
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @param  array{team: Team|null, name: string, status: string, demoted: int}  $primaryTeam
     */
    protected function handleUser(array $primaryTeam, bool $dryRun): string
    {
        $userCount = User::query()->count();

        if ($userCount === 0) {
            $this->line('[User] No users found (skipped).');

            return 'no users found';
        }

        if ($userCount > 1) {
            $this->warn("[User] Found {$userCount} users; skipping automatic single-user team link.");

            return "skipped ({$userCount} users exist)";
        }

        /** @var User $user */
        $user = User::query()->first();

        if ($user->team_id !== null) {
            $this->line("[User] User \"{$user->name}\" ({$user->email}) already linked to team ID {$user->team_id} (skipped).");

            return 'already linked (skipped)';
        }

        if ($dryRun) {
            $this->line("[User] Would link user \"{$user->name}\" ({$user->email}) to \"{$primaryTeam['name']}\".");

            return "would link {$user->email} to {$primaryTeam['name']}";
        }

        /** @var Team $team */
        $team = $primaryTeam['team'];
        $user->update(['team_id' => $team->id]);

        $this->line("[User] Linked user \"{$user->name}\" ({$user->email}) to \"{$team->name}\".");

        return "linked {$user->email} to {$team->name}";
    }
}
