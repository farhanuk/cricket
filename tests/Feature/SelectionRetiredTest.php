<?php

use App\Models\Fixture;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('has retired the per-fixture selection routes', function () {
    expect(Route::has('fixtures.selection'))->toBeFalse()
        ->and(Route::has('fixtures.selection.store'))->toBeFalse();

    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
    ]);
    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/fixtures/{$fixture->id}/selection")
        ->assertNotFound();

    $this->actingAs($user)
        ->post("/fixtures/{$fixture->id}/selection", ['player_ids' => []])
        ->assertNotFound();
});

it('starts scoring and serves the full team roster without a prior selection', function () {
    $team = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'opponent' => 'Away XI',
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    // Unsorted create order — roster must come back alphabetically.
    Player::factory()->for($team)->create(['name' => 'Zara', 'squad_number' => 1]);
    Player::factory()->for($team)->create(['name' => 'Amir', 'squad_number' => 2]);
    Player::factory()->for($team)->create(['name' => 'Mina', 'squad_number' => 3]);
    Player::factory()->for($away)->create(['name' => 'Omar', 'squad_number' => 1]);

    expect($fixture->selections()->count())->toBe(0);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get(route('fixtures.match', $fixture))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/index')
            ->missing('selected_players_count'));

    $this->actingAs($user)
        ->post("/fixtures/{$fixture->id}/score", ['bats_first' => 'us'])
        ->assertRedirect();

    $innings = $fixture->fresh()->innings()->orderBy('sequence')->firstOrFail();

    $this->actingAs($user)
        ->get("/innings/{$innings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('scoring/index')
            ->has('battingPlayers', 3)
            ->where('battingPlayers.0.name', 'Amir')
            ->where('battingPlayers.1.name', 'Mina')
            ->where('battingPlayers.2.name', 'Zara')
            ->where('usingGuestBatters', false)
            ->has('bowlingPlayers', 1)
            ->where('bowlingPlayers.0.name', 'Omar'));

    $this->actingAs($user)
        ->post("/innings/{$innings->id}/deliveries", [
            'striker_id' => Player::query()->where('name', 'Amir')->value('id'),
            'bowler_id' => Player::query()->where('name', 'Omar')->value('id'),
            'runs' => 4,
            'client_uuid' => '550e8400-e29b-41d4-a716-446655440501',
        ])
        ->assertRedirect("/innings/{$innings->id}/score");

    expect($innings->deliveries()->count())->toBe(1);
});

it('lists guest players in Player 1–8 order when the batting side has no real roster', function () {
    $team = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    Player::factory()->for($team)->create(['name' => 'Home Bowler']);

    $oppInnings = $fixture->innings()->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);
    $fixture->innings()->create([
        'batting_team_id' => $team->id,
        'sequence' => 2,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/innings/{$oppInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', true)
            ->has('battingPlayers', 8)
            ->where('battingPlayers.0.name', 'Player 1')
            ->where('battingPlayers.7.name', 'Player 8'));
});
