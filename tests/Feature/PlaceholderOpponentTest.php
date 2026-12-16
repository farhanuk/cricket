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
    Team $team,
    int $ourTotal,
    int $oppTotal,
): void {
    $scoring = app(ScoringService::class);

    $away = $fixture->awayTeam
        ?? Team::query()->find($fixture->away_team_id)
        ?? Team::factory()->create(['name' => $fixture->opponent ?: 'Opposition']);

    $fixture->update([
        'first_innings_team_id' => $team->id,
        'home_team_id' => $fixture->home_team_id ?? $team->id,
        'away_team_id' => $fixture->away_team_id ?? $away->id,
    ]);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $fixture->fresh()->away_team_id,
        'sequence' => 2,
    ]);

    $scoring->record($ourInnings, ['striker_id' => null, 'runs' => $ourTotal]);
    $scoring->record($oppInnings, ['bowler_id' => null, 'runs' => $oppTotal]);

    $ourInnings->update(['completed_at' => now()]);
    $oppInnings->update(['completed_at' => now()]);
}

it('excludes placeholder opponent fixtures from season standings', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();

    $counted = Fixture::factory()->for($season)->create([
        'opponent' => 'Rivals CC',
        'is_placeholder_opponent' => false,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $placeholder = Fixture::factory()->for($season)->placeholderOpponent()->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    createCompletedRecordFixture($counted, $team, 120, 100);
    createCompletedRecordFixture($placeholder, $team, 150, 80);

    expect(app(StatsService::class)->teamRecord($season))->toBe([
        'played' => 1,
        'won' => 1,
        'lost' => 0,
        'tied' => 0,
    ]);
});

it('allows creating a placeholder fixture without a real opponent', function () {
    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->create();

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $season->team_id,
            'is_placeholder_opponent' => true,
            'played_at' => '2026-04-01',
            'venue' => 'Nets',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]));

    $fixture = Fixture::query()->where('season_id', $season->id)->first();

    expect($fixture)->not->toBeNull()
        ->and($fixture->is_placeholder_opponent)->toBeTrue()
        ->and($fixture->home_team_id)->toBe($season->team_id)
        ->and($fixture->away_team_id)->toBeNull()
        ->and($fixture->opponent)->toBe('Placeholder');
});
