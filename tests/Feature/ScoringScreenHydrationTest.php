<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('exposes persisted deliveries on the scoring screen so resume shows the real score', function () {
    $admin = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Alex Batter']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Bob Bowler']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $home->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);

    $scoring = app(ScoringService::class);
    $scoring->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => 4,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440011',
    ]);
    $scoring->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => 6,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440012',
    ]);

    $this->actingAs($admin)
        ->get(route('scoring.show', $innings))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('scoring/index')
            ->has('deliveries', 2)
            ->where('deliveries.0.runs', 4)
            ->where('deliveries.1.runs', 6)
            ->where('state.total_runs', 10)
            ->where('state.balls_bowled_this_over', 2));
});
