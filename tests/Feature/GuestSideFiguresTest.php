<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('flags guest sides on scorecard and scoring while keeping team totals and roster figures', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'DTS']);
    $away = Team::factory()->create(['name' => 'The Cricketeers']);
    $season = Season::factory()->for($home)->create();
    $homeBowler = Player::factory()->for($home)->create(['name' => 'Real Bowler']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $awayInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 2,
    ]);

    $this->actingAs($user)->get("/innings/{$awayInnings->id}/score")->assertOk();

    $awayGuests = $away->players()->where('is_guest', true)->orderBy('squad_number')->get();
    $scoring = app(ScoringService::class);
    $scoring->record($awayInnings, [
        'striker_id' => $awayGuests[0]->id,
        'bowler_id' => $homeBowler->id,
        'runs' => 4,
        'client_uuid' => '550e8400-e29b-41d4-a716-4466554400e1',
    ]);

    $this->actingAs($user)
        ->get("/innings/{$awayInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('scoring/index')
            ->where('usingGuestBatters', true)
            ->where('usingGuestBowlers', false));

    $this->actingAs($user)
        ->get(route('fixtures.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/scorecard')
            ->where('innings.0.batting_side_using_guests', true)
            ->where('innings.0.bowling_side_using_guests', false)
            ->where('innings.0.total_runs', 4)
            ->has('innings.0.bowling', 1)
            ->where('innings.0.bowling.0.name', 'Real Bowler'));
});

it('hides bowling figures on scorecard when the bowling side is guest roster', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Striker']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $home->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $homeInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);

    $this->actingAs($user)->get("/innings/{$homeInnings->id}/score")->assertOk();

    $awayGuests = $away->players()->where('is_guest', true)->orderBy('squad_number')->get();

    app(ScoringService::class)->record($homeInnings, [
        'striker_id' => $batter->id,
        'bowler_id' => $awayGuests[0]->id,
        'runs' => 1,
        'client_uuid' => '550e8400-e29b-41d4-a716-4466554400e2',
    ]);

    $this->actingAs($user)
        ->get(route('fixtures.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('innings.0.batting_side_using_guests', false)
            ->where('innings.0.bowling_side_using_guests', true)
            ->has('innings.0.batting', 1)
            ->where('innings.0.batting.0.player', 'Striker'));
});
