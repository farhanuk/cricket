<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Pair;
use App\Models\Player;
use App\Models\Season;
use App\Models\Selection;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function matchFlowService(): ScoringService
{
    return app(ScoringService::class);
}

function createMatchFixtureSetup(): array
{
    $team = Team::factory()->create();
    $away = Team::factory()->create(['name' => 'Opposition']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $players = collect(range(1, 8))->map(
        fn (int $number) => Player::factory()->for($team)->create([
            'name' => "Player {$number}",
            'squad_number' => $number,
        ]),
    );

    foreach ($players as $player) {
        Selection::factory()->for($fixture)->for($player)->create();
    }

    foreach (range(1, 4) as $position) {
        Pair::factory()->for($fixture)->create([
            'position' => $position,
            'player_a_id' => $players[($position - 1) * 2]->id,
            'player_b_id' => $players[($position - 1) * 2 + 1]->id,
        ]);
    }

    return compact('fixture', 'players', 'team', 'away');
}

function createBothInnings(Fixture $fixture, Team $home, Team $away, string $batsFirst): void
{
    if ($batsFirst === 'home') {
        $fixture->update(['first_innings_team_id' => $home->id]);

        Innings::factory()->for($fixture)->create([
            'batting_team_id' => $home->id,
            'sequence' => 1,
        ]);

        Innings::factory()->for($fixture)->create([
            'batting_team_id' => $away->id,
            'sequence' => 2,
        ]);
    } else {
        $fixture->update(['first_innings_team_id' => $away->id]);

        Innings::factory()->for($fixture)->create([
            'batting_team_id' => $away->id,
            'sequence' => 1,
        ]);

        Innings::factory()->for($fixture)->create([
            'batting_team_id' => $home->id,
            'sequence' => 2,
        ]);
    }
}

test('start with away batting first creates away first innings and home second', function () {
    ['fixture' => $fixture, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();
    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->post("/fixtures/{$fixture->id}/score", ['bats_first_team_id' => $away->id])
        ->assertRedirect();

    $fixture->refresh();
    $innings = $fixture->innings()->orderBy('sequence')->get();

    expect($fixture->first_innings_team_id)->toBe($away->id)
        ->and($innings)->toHaveCount(2)
        ->and($innings[0]->batting_team_id)->toBe($away->id)
        ->and($innings[1]->batting_team_id)->toBe($team->id);
});

test('start with home batting first creates home first innings and away second', function () {
    ['fixture' => $fixture, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();
    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->post("/fixtures/{$fixture->id}/score", ['bats_first_team_id' => $team->id])
        ->assertRedirect();

    $fixture->refresh();
    $innings = $fixture->innings()->orderBy('sequence')->get();

    expect($fixture->first_innings_team_id)->toBe($team->id)
        ->and($innings[0]->batting_team_id)->toBe($team->id)
        ->and($innings[1]->batting_team_id)->toBe($away->id);
});

test('an away innings delivery stores striker_id and bowler_id with null pair_id', function () {
    ['fixture' => $fixture, 'players' => $players, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();

    $awayBatter = Player::factory()->for($away)->create(['name' => 'Away Batter']);

    createBothInnings($fixture, $team, $away, 'away');

    $oppInnings = $fixture->innings()->where('sequence', 1)->firstOrFail();
    $bowler = $players[0];

    $delivery = matchFlowService()->record($oppInnings, [
        'striker_id' => $awayBatter->id,
        'bowler_id' => $bowler->id,
        'runs' => 4,
    ]);

    expect($delivery->bowler_id)->toBe($bowler->id)
        ->and($delivery->striker_id)->toBe($awayBatter->id)
        ->and($delivery->pair_id)->toBeNull();
});

test('result returns home_win with correct margin', function () {
    ['fixture' => $fixture, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();

    createBothInnings($fixture, $team, $away, 'home');

    $homeInnings = $fixture->innings()->where('sequence', 1)->firstOrFail();
    $awayInnings = $fixture->innings()->where('sequence', 2)->firstOrFail();

    matchFlowService()->record($homeInnings, ['striker_id' => null, 'runs' => 120]);
    matchFlowService()->record($awayInnings, ['bowler_id' => null, 'runs' => 100]);

    $homeInnings->update(['completed_at' => now()]);
    $awayInnings->update(['completed_at' => now()]);

    expect(matchFlowService()->result($fixture))->toMatchArray([
        'status' => 'home_win',
        'margin' => 20,
        'home_total' => 120,
        'away_total' => 100,
    ]);
});

test('result returns away_win with correct margin', function () {
    ['fixture' => $fixture, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();

    createBothInnings($fixture, $team, $away, 'away');

    $awayInnings = $fixture->innings()->where('sequence', 1)->firstOrFail();
    $homeInnings = $fixture->innings()->where('sequence', 2)->firstOrFail();

    matchFlowService()->record($awayInnings, ['bowler_id' => null, 'runs' => 150]);
    matchFlowService()->record($homeInnings, ['striker_id' => null, 'runs' => 130]);

    $awayInnings->update(['completed_at' => now()]);
    $homeInnings->update(['completed_at' => now()]);

    expect(matchFlowService()->result($fixture))->toMatchArray([
        'status' => 'away_win',
        'margin' => 20,
        'home_total' => 130,
        'away_total' => 150,
    ]);
});

test('record requires striker_id and bowler_id for every innings', function () {
    ['fixture' => $fixture, 'players' => $players, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();
    $user = User::factory()->superAdmin()->create();
    $awayBatter = Player::factory()->for($away)->create(['name' => 'Away Batter']);

    createBothInnings($fixture, $team, $away, 'home');

    $ourInnings = $fixture->innings()->where('sequence', 1)->firstOrFail();
    $oppInnings = $fixture->innings()->where('sequence', 2)->firstOrFail();

    $this->actingAs($user)
        ->postJson("/innings/{$ourInnings->id}/deliveries", ['runs' => 1])
        ->assertUnprocessable();

    matchFlowService()->record($ourInnings, [
        'striker_id' => $players[0]->id,
        'bowler_id' => $players[1]->id,
        'runs' => 1,
    ]);

    $this->actingAs($user)
        ->postJson("/innings/{$oppInnings->id}/deliveries", ['runs' => 1])
        ->assertUnprocessable();

    matchFlowService()->record($oppInnings, [
        'striker_id' => $awayBatter->id,
        'bowler_id' => $players[0]->id,
        'runs' => 2,
    ]);
});

test('result returns tie when totals match', function () {
    ['fixture' => $fixture, 'team' => $team, 'away' => $away] = createMatchFixtureSetup();

    createBothInnings($fixture, $team, $away, 'home');

    $homeInnings = $fixture->innings()->where('sequence', 1)->firstOrFail();
    $awayInnings = $fixture->innings()->where('sequence', 2)->firstOrFail();

    matchFlowService()->record($homeInnings, ['striker_id' => null, 'runs' => 95]);
    matchFlowService()->record($awayInnings, ['bowler_id' => null, 'runs' => 95]);

    $homeInnings->update(['completed_at' => now()]);
    $awayInnings->update(['completed_at' => now()]);

    expect(matchFlowService()->result($fixture))->toMatchArray([
        'status' => 'tie',
        'margin' => 0,
        'home_total' => 95,
        'away_total' => 95,
        'winner_name' => null,
    ]);
});
