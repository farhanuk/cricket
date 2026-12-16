<?php

namespace App\Console\Commands;

use App\Support\FixtureTeamsBackfiller;
use Illuminate\Console\Command;

class BackfillFixtureTeamsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fixtures:backfill-teams
        {--dry-run : Report what would change without writing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill fixtures.home_team_id and away_team_id from season team + opponent name';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('DRY RUN — no database changes will be written.');
            $this->newLine();
        }

        $result = FixtureTeamsBackfiller::run(
            fn (string $message) => $this->line($message),
            $dryRun,
        );

        $this->newLine();
        $this->info($dryRun ? 'Dry-run summary:' : 'Summary:');
        $this->line("  Fixtures scanned: {$result['scanned']}");
        $this->line('  home_team_id '.($dryRun ? 'would update' : 'updates').": {$result['home_set']}");
        $this->line('  away_team_id '.($dryRun ? 'would update' : 'updates').": {$result['away_set']}");
        $this->line("  Already up to date: {$result['unchanged']}");
        $this->line('  Unresolved opponents: '.count($result['unresolved']));

        if ($result['unresolved'] !== []) {
            $this->newLine();
            $this->warn('Fixtures with no matching away team (away_team_id left null):');
            foreach ($result['unresolved'] as $row) {
                $this->line("  #{$row['id']} season={$row['season_id']} opponent=\"{$row['opponent']}\"");
            }
        }

        return self::SUCCESS;
    }
}
