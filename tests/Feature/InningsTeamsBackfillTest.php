<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use App\Support\InningsTeamsBackfiller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('backfills legacy null opposition innings onto the away team and sets bats-first', function () {
    $home = Team::factory()->create(['name' => 'Drive to Survive']);
    $away = Team::factory()->create(['name' => 'Howzat']);
    $season = Season::factory()->for($home)->create();

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'opponent' => 'Howzat',
        'first_innings_team_id' => $home->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $ours = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);
    $theirs = Innings::factory()->for($fixture)->create([
        'batting_team_id' => null,
        'sequence' => 2,
    ]);

    // Team-total-only legacy opposition deliveries (no strikers).
    app(ScoringService::class)->record($ours, ['striker_id' => null, 'runs' => 80]);
    app(ScoringService::class)->record($theirs, ['bowler_id' => null, 'runs' => 60]);

    $result = InningsTeamsBackfiller::run();

    $ours->refresh();
    $theirs->refresh();
    $fixture->refresh();

    expect($ours->batting_team_id)->toBe($home->id)
        ->and($theirs->batting_team_id)->toBe($away->id)
        ->and($fixture->first_innings_team_id)->toBe($home->id)
        ->and($result['innings_updated'])->toBeGreaterThanOrEqual(1);

    // Idempotent.
    $second = InningsTeamsBackfiller::run();
    expect($second['innings_updated'])->toBe(0);
});

it('resolves every innings to a real batting team after backfill', function () {
    $home = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($home)->create();

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => null,
    ]);

    Innings::factory()->for($fixture)->create([
        'batting_team_id' => null,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 2,
    ]);

    InningsTeamsBackfiller::run();

    $innings = $fixture->innings()->orderBy('sequence')->get();

    expect($innings)->toHaveCount(2)
        ->and($innings->every(fn (Innings $row) => $row->batting_team_id !== null))->toBeTrue()
        ->and($innings[0]->batting_team_id)->toBe($away->id)
        ->and($innings[1]->batting_team_id)->toBe($home->id)
        ->and($fixture->fresh()->first_innings_team_id)->toBe($away->id);
});

it('renders scorecard for a tracked innings and a legacy null-striker innings', function () {
    $admin = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Drive to Survive']);
    $away = Team::factory()->create(['name' => 'Howzat']);
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Alex Batter']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'opponent' => 'Howzat',
        'first_innings_team_id' => $home->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $tracked = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);
    $legacy = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $scoring = app(ScoringService::class);
    $scoring->record($tracked, ['striker_id' => $batter->id, 'runs' => 12]);
    $scoring->record($legacy, ['striker_id' => null, 'runs' => 45]);
    $tracked->update(['completed_at' => now()]);
    $legacy->update(['completed_at' => now()]);

    $this->actingAs($admin)
        ->get(route('fixtures.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('match/scorecard')
            ->where('innings.0.batting_side_name', 'Drive to Survive')
            ->where('innings.0.batting_individual_recorded', true)
            ->where('innings.0.batting.0.player', 'Alex Batter')
            ->where('innings.1.batting_side_name', 'Howzat')
            ->where('innings.1.batting_individual_recorded', false)
            ->where('innings.1.total_runs', 45)
            ->has('innings.1.batting', 0));
});
