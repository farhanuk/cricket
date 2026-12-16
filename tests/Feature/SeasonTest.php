<?php

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('allows a super admin to create and edit a season', function () {
    $admin = User::factory()->superAdmin()->create();
    Team::factory()->create(['is_primary' => true]);

    $this->actingAs($admin)
        ->post(route('seasons.store'), [
            'name' => 'Spring 2026',
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-06-01',
        ])
        ->assertRedirect(route('seasons.index'));

    $season = Season::query()->where('name', 'Spring 2026')->first();

    expect($season)->not->toBeNull()
        ->and($season->starts_on?->toDateString())->toBe('2026-03-01')
        ->and($season->ends_on?->toDateString())->toBe('2026-06-01');

    $this->actingAs($admin)
        ->put(route('seasons.update', $season), [
            'name' => 'Spring League 2026',
            'starts_on' => '2026-03-15',
            'ends_on' => '2026-06-15',
        ])
        ->assertRedirect();

    expect($season->fresh()->name)->toBe('Spring League 2026');
});

it('cannot delete a season that has fixtures but can delete an empty one', function () {
    $admin = User::factory()->superAdmin()->create();
    $withFixtures = Season::factory()->create();
    $empty = Season::factory()->create();

    Fixture::factory()->for($withFixtures)->create();

    $this->actingAs($admin)
        ->from(route('seasons.index'))
        ->delete(route('seasons.destroy', $withFixtures))
        ->assertRedirect(route('seasons.index'));

    expect(Season::query()->whereKey($withFixtures->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->delete(route('seasons.destroy', $empty))
        ->assertRedirect(route('seasons.index'));

    expect(Season::query()->whereKey($empty->id)->exists())->toBeFalse();
});

it('blocks season managers from season management routes', function () {
    $manager = User::factory()->seasonManager()->create();
    $season = Season::factory()->create();
    Team::factory()->create(['is_primary' => true]);

    $this->actingAs($manager)
        ->get(route('seasons.index'))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('seasons.store'), [
            'name' => 'Blocked Season',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->put(route('seasons.update', $season), [
            'name' => 'Still Blocked',
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete(route('seasons.destroy', $season))
        ->assertForbidden();
});

it('requires a valid season_id when creating a fixture and stores it', function () {
    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->create();
    $away = Team::factory()->create(['name' => 'Rivals CC']);

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'home_team_id' => $season->team_id,
            'away_team_id' => $away->id,
            'played_at' => '2026-04-01',
            'venue' => 'Home ground',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertSessionHasErrors('season_id');

    $this->actingAs($admin)
        ->post(route('fixtures.store'), [
            'season_id' => $season->id,
            'home_team_id' => $season->team_id,
            'away_team_id' => $away->id,
            'played_at' => '2026-04-01',
            'venue' => 'Home ground',
            'overs' => 12,
            'balls_per_over' => 6,
        ])
        ->assertRedirect(route('fixtures.index', ['season' => $season->id]));

    $fixture = Fixture::query()->where('away_team_id', $away->id)->first();

    expect($fixture)->not->toBeNull()
        ->and($fixture->season_id)->toBe($season->id)
        ->and($fixture->home_team_id)->toBe($season->team_id)
        ->and($fixture->away_team_id)->toBe($away->id);
});
