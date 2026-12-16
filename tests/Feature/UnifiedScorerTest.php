<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('enables both innings score actions and has no selection route or link on the match hub', function () {
    expect(Route::has('fixtures.selection'))->toBeFalse();

    $team = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'opponent' => 'Away XI',
        'first_innings_team_id' => $team->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    Player::factory()->for($team)->create(['name' => 'Home One']);
    Player::factory()->for($away)->create(['name' => 'Away One']);

    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get(route('fixtures.match', $fixture))
        ->assertOk()
        ->assertDontSee('Select players')
        ->assertDontSee('Select squad first')
        ->assertDontSee("/fixtures/{$fixture->id}/selection")
        ->assertInertia(fn ($page) => $page
            ->component('match/index')
            ->missing('selected_players_count')
            ->has('innings', 2));
});

it('renders the full scorer props for both roster and guest batting innings', function () {
    $team = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $team->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $homeA = Player::factory()->for($team)->create(['name' => 'Amir']);
    $homeB = Player::factory()->for($team)->create(['name' => 'Zara']);
    // Away has no real players → guest batting side.

    $homeInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $awayInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/innings/{$homeInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('scoring/index')
            ->where('usingGuestBatters', false)
            ->where('usingGuestBowlers', true)
            ->has('battingPlayers', 2)
            ->has('bowlingPlayers', 8)
            ->where('battingPlayers.0.name', 'Amir')
            ->where('bowlingPlayers.0.name', 'Player 1')
            ->where('battingSideName', 'Home XI')
            ->where('bowlingSideName', 'Away XI'));

    $this->actingAs($user)
        ->get("/innings/{$awayInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('scoring/index')
            ->where('usingGuestBatters', true)
            ->where('usingGuestBowlers', false)
            ->has('battingPlayers', 8)
            ->has('bowlingPlayers', 2)
            ->where('battingPlayers.0.name', 'Player 1')
            ->where('battingPlayers.1.name', 'Player 2')
            ->has('battingBlocks', 4)
            ->where('battingBlocks.0.player_a_id', fn ($id) => $id === $away->players()->where('name', 'Player 1')->value('id'))
            ->where('battingBlocks.0.player_b_id', fn ($id) => $id === $away->players()->where('name', 'Player 2')->value('id'))
            ->where('bowlingPlayers.0.name', 'Amir')
            ->where('battingSideName', 'Away XI')
            ->where('bowlingSideName', 'Home XI'));

    // Both score entry points are reachable without a selection step.
    $this->actingAs($user)
        ->get(route('fixtures.match', $fixture))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('innings', 2)
            ->where('innings.0.id', $homeInnings->id)
            ->where('innings.1.id', $awayInnings->id)
            ->where('innings.0.is_complete', false)
            ->where('innings.1.is_complete', false));
});
