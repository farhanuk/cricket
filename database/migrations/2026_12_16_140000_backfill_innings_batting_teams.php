<?php

use App\Support\InningsTeamsBackfiller;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Reuses fixtures.first_innings_team_id as bats-first team.
     * Sets innings.batting_team_id for legacy null ("opposition") innings.
     * Re-runnable via `php artisan innings:backfill-teams`.
     */
    public function up(): void
    {
        InningsTeamsBackfiller::run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive data migration — no automatic reverse.
    }
};
