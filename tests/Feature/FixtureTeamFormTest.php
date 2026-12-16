<?php

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('requires home and away teams that differ when creating a fixture', function () {
    $admin = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Alpha CC']);
    $away = Team::factory()->create(['name' => 'Bravo CC']);
    $season = Season::factory()->for($home)->create();

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'played_at' => '2026-04-01',
            'venue' => 'Home ground',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertSessionHasErrors(['home_team_id']);

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'away_team_id' => $home->id,
            'played_at' => '2026-04-01',
            'venue' => 'Home ground',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertSessionHasErrors('away_team_id');

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'played_at' => '2026-04-01',
            'venue' => 'Home ground',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]));

    $fixture = Fixture::query()->where('season_id', $season->id)->first();

    expect($fixture)->not->toBeNull()
        ->and($fixture->home_team_id)->toBe($home->id)
        ->and($fixture->away_team_id)->toBe($away->id)
        ->and($fixture->matchLabel())->toBe('Alpha CC vs Bravo CC');
});

it('allows a fixture without an away team and shows TBC in the match label', function () {
    $admin = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Alpha CC']);
    $season = Season::factory()->for($home)->create();

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'played_at' => '2026-04-01',
            'venue' => 'Nets',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]))
        ->assertSessionDoesntHaveErrors();

    $fixture = Fixture::query()->where('season_id', $season->id)->first();

    expect($fixture)->not->toBeNull()
        ->and($fixture->home_team_id)->toBe($home->id)
        ->and($fixture->away_team_id)->toBeNull()
        ->and($fixture->matchLabel())->toBe('Alpha CC vs TBC');
});

it('persists both team ids when updating a fixture', function () {
    $admin = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Alpha CC']);
    $away = Team::factory()->create(['name' => 'Bravo CC']);
    $newAway = Team::factory()->create(['name' => 'Charlie CC']);
    $season = Season::factory()->for($home)->create();

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
    ]);

    $this->actingAs($admin)
        ->put(route('fixtures.update', $fixture), [
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'away_team_id' => $newAway->id,
            'played_at' => '2026-05-01',
            'venue' => 'Away nets',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]));

    $fixture->refresh();

    expect($fixture->home_team_id)->toBe($home->id)
        ->and($fixture->away_team_id)->toBe($newAway->id)
        ->and($fixture->matchLabel())->toBe('Alpha CC vs Charlie CC');
});
