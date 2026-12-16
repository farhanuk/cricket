<?php

use App\Support\FixtureTeamsBackfiller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $table->foreignId('home_team_id')
                ->nullable()
                ->after('season_id')
                ->constrained('teams')
                ->nullOnDelete();

            $table->foreignId('away_team_id')
                ->nullable()
                ->after('home_team_id')
                ->constrained('teams')
                ->nullOnDelete();
        });

        // Populate from season.team_id (home) and opponent-name match (away).
        // Re-runnable via `php artisan fixtures:backfill-teams`.
        FixtureTeamsBackfiller::run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('home_team_id');
            $table->dropConstrainedForeignId('away_team_id');
        });
    }
};
