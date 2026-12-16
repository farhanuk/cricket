<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('hides guests from the team players list and teams player count', function () {
    $team = Team::factory()->create();
    $real = Player::factory()->for($team)->create(['name' => 'Real Only']);
    Player::factory()->for($team)->guest(1)->create();
    Player::factory()->for($team)->guest(2)->create();

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get(route('teams.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('teams.0.players_count', 1));

    $this->actingAs($user)
        ->get(route('teams.players.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('players', 1)
            ->where('players.0.name', 'Real Only'));
});

it('does not seed guest rows until the scorer needs them', function () {
    $team = Team::factory()->create();

    $roster = $team->scoringRoster();

    expect($roster['using_guests'])->toBeTrue()
        ->and($roster['players'])->toHaveCount(0)
        ->and($team->players()->where('is_guest', true)->count())->toBe(0);
});

it('still shows guests on a match scorecard but not on the team players page', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $real = Player::factory()->for($team)->create(['name' => 'Club Regular']);
    $guest = Player::factory()->for($team)->guest(3)->create();

    $away = Team::factory()->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    $scoring = app(ScoringService::class);
    $scoring->record($innings, ['striker_id' => $real->id, 'runs' => 4]);
    $scoring->record($innings, ['striker_id' => $guest->id, 'runs' => 6]);

    $stats = app(StatsService::class);
    $card = collect($stats->battingCard($innings))->pluck('player')->all();

    expect($card)->toContain('Club Regular', 'Player 3');

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get(route('teams.players.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('players', 1)
            ->where('players.0.name', 'Club Regular'));
});

it('does not resolve the removed global players route', function () {
    expect(Route::has('players.index'))->toBeFalse();

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get('/players')
        ->assertNotFound();
});
