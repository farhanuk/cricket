<?php

namespace App\Console\Commands;

use App\Support\InningsTeamsBackfiller;
use Illuminate\Console\Command;

class BackfillInningsTeamsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'innings:backfill-teams
        {--dry-run : Report what would change without writing}';

    /**
     * @var string
     */
    protected $description = 'Backfill innings.batting_team_id and fixtures.first_innings_team_id to real home/away teams';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('DRY RUN — no database changes will be written.');
            $this->newLine();
        }

        $result = InningsTeamsBackfiller::run(
            fn (string $message) => $this->line($message),
            $dryRun,
        );

        $this->newLine();
        $this->info($dryRun ? 'Dry-run summary:' : 'Summary:');
        $this->line("  Fixtures scanned: {$result['fixtures']}");
        $this->line('  Innings batting_team_id '.($dryRun ? 'would update' : 'updates').": {$result['innings_updated']}");
        $this->line('  first_innings_team_id '.($dryRun ? 'would update' : 'updates').": {$result['first_innings_set']}");
        $this->line('  Unresolved innings: '.count($result['unresolved']));

        if ($result['unresolved'] !== []) {
            $this->newLine();
            $this->warn('Could not resolve batting team:');
            foreach ($result['unresolved'] as $row) {
                $this->line("  fixture #{$row['fixture_id']} innings #{$row['innings_id']} — {$row['reason']}");
            }
        }

        return self::SUCCESS;
    }
}
