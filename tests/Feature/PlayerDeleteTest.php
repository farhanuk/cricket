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
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('hard-deletes a player with no match data and removes them from the list and leaderboards', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $player = Player::factory()->for($team)->create(['name' => 'Unused Batter']);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->delete(route('teams.players.destroy', [$team, $player]))
        ->assertRedirect();

    expect(Player::withTrashed()->find($player->id))->toBeNull();

    $this->actingAs($admin)
        ->get(route('teams.players.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('players', 0));

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('batting', 0)
            ->has('bowling', 0));
});

it('soft-deletes a player with match data and keeps the match totals intact', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create(['name' => 'Home Club']);
    $away = Team::factory()->create(['name' => 'Away Club']);
    $season = Season::factory()->for($team)->create();
    $batter = Player::factory()->for($team)->create(['name' => 'Alex Batter']);
    $keeper = Player::factory()->for($team)->create(['name' => 'Sam Keeper']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Away Bowler']);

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
    $scoring->record($innings, ['striker_id' => $batter->id, 'bowler_id' => $bowler->id, 'runs' => 8]);
    $scoring->record($innings, ['striker_id' => $keeper->id, 'bowler_id' => $bowler->id, 'runs' => 4]);

    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->delete(route('teams.players.destroy', [$team, $batter]))
        ->assertRedirect();

    $deleted = Player::withTrashed()->find($batter->id);

    expect($deleted)->not->toBeNull()
        ->and($deleted?->trashed())->toBeTrue();

    $this->actingAs($admin)
        ->get(route('teams.players.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('players', 1)
            ->where('players.0.name', 'Sam Keeper'));

    $stats = app(StatsService::class);

    expect(collect($stats->battingLeaderboard($season))->pluck('player')->all())->toBe(['Sam Keeper'])
        ->and(collect($stats->bowlingLeaderboard($season))->pluck('player')->all())->toBe(['Away Bowler'])
        ->and($stats->battingCard($innings->fresh()))->toMatchArray([
            [
                'player' => 'Player removed',
                'runs' => 8,
                'balls' => 1,
                'fours' => 0,
                'fives' => 0,
                'sixes' => 0,
                'dismissals' => 0,
            ],
            [
                'player' => 'Sam Keeper',
                'runs' => 4,
                'balls' => 1,
                'fours' => 1,
                'fives' => 0,
                'sixes' => 0,
                'dismissals' => 0,
            ],
        ])
        ->and((int) $innings->deliveries()->sum('runs'))->toBe(12);

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('batting', 1)
            ->where('batting.0.player', 'Sam Keeper'));

    $this->get(route('public.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('innings.0.total_runs', 12)
            ->where('innings.0.batting.0.player', 'Player removed')
            ->where('innings.0.batting.0.runs', 8)
            ->where('innings.0.batting.1.player', 'Sam Keeper'));
});

it('forbids a season manager from deleting a player', function () {
    $team = Team::factory()->create();
    $player = Player::factory()->for($team)->create(['name' => 'Stay Put']);
    $manager = User::factory()->seasonManager()->create();

    $this->actingAs($manager)
        ->delete(route('teams.players.destroy', [$team, $player]))
        ->assertForbidden();

    expect(Player::query()->find($player->id))->not->toBeNull();
});
