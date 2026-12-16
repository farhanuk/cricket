<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createCompletedRecordFixture(
    Fixture $fixture,
    Team $home,
    int $homeTotal,
    int $awayTotal,
): void {
    $scoring = app(ScoringService::class);

    $away = $fixture->awayTeam
        ?? Team::query()->find($fixture->away_team_id)
        ?? Team::factory()->create(['name' => 'Opposition']);

    $fixture->update([
        'first_innings_team_id' => $home->id,
        'home_team_id' => $fixture->home_team_id ?? $home->id,
        'away_team_id' => $fixture->away_team_id ?? $away->id,
    ]);

    $homeInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);

    $awayInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $fixture->fresh()->away_team_id,
        'sequence' => 2,
    ]);

    $scoring->record($homeInnings, ['striker_id' => null, 'runs' => $homeTotal]);
    $scoring->record($awayInnings, ['bowler_id' => null, 'runs' => $awayTotal]);

    $homeInnings->update(['completed_at' => now()]);
    $awayInnings->update(['completed_at' => now()]);
}

it('excludes fixtures without an away team from season standings', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();

    $counted = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => Team::factory()->create(['name' => 'Rivals CC'])->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $noAway = Fixture::factory()->for($season)->withoutAwayTeam()->create([
        'home_team_id' => $team->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    createCompletedRecordFixture($counted, $team, 120, 100);

    expect(app(StatsService::class)->teamRecord($season))->toBe([
        'played' => 1,
        'won' => 1,
        'lost' => 0,
        'tied' => 0,
    ]);
});

it('allows creating a fixture without an away team', function () {
    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->create();

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $season->team_id,
            'played_at' => '2026-04-01',
            'venue' => 'Nets',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]));

    $fixture = Fixture::query()->where('season_id', $season->id)->first();

    expect($fixture)->not->toBeNull()
        ->and($fixture->home_team_id)->toBe($season->team_id)
        ->and($fixture->away_team_id)->toBeNull()
        ->and($fixture->matchLabel())->toBe($season->team->name.' vs TBC');
});
