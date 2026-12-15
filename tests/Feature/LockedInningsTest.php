<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createLockedInningsSetup(): array
{
    $team = Team::factory()->create(['is_primary' => true]);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);
    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
        'completed_at' => now(),
    ]);
    $player = Player::factory()->for($team)->create();

    return compact('team', 'season', 'fixture', 'innings', 'player');
}

it('forbids a season manager from reopening a locked innings in their own season', function () {
    ['season' => $season, 'innings' => $innings] = createLockedInningsSetup();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($season);

    $this->actingAs($manager)
        ->post(route('scoring.reopen', $innings))
        ->assertForbidden();

    expect($innings->fresh()->completed_at)->not->toBeNull();
});

it('forbids a season manager from record undo and complete on a locked innings', function () {
    [
        'season' => $season,
        'innings' => $innings,
        'player' => $player,
    ] = createLockedInningsSetup();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($season);

    $this->actingAs($manager)
        ->post(route('scoring.record', $innings), [
            'striker_id' => $player->id,
            'runs' => 1,
            'is_out' => false,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('scoring.undo', $innings))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('scoring.complete', $innings))
        ->assertForbidden();

    expect($innings->fresh()->completed_at)->not->toBeNull();
});

it('allows a super admin to reopen a locked innings', function () {
    ['innings' => $innings] = createLockedInningsSetup();

    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->post(route('scoring.reopen', $innings))
        ->assertRedirect("/innings/{$innings->id}/score");

    expect($innings->fresh()->completed_at)->toBeNull();
});
