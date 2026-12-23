<?php

use App\Models\BattingBlock;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Services\ScoringService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function statsTestService(): StatsService
{
    return app(StatsService::class);
}

function statsScoringService(): ScoringService
{
    return app(ScoringService::class);
}

function createSeasonWithFixtures(): array
{
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $player = Player::factory()->for($team)->create([
        'name' => 'Alex Batter',
        'squad_number' => 7,
    ]);

    $fixtureOne = Fixture::factory()->for($season)->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $fixtureTwo = Fixture::factory()->for($season)->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    return compact('team', 'season', 'player', 'fixtureOne', 'fixtureTwo');
}

function createCompletedFixture(Fixture $fixture, Team $team, int $ourTotal, int $oppTotal): void
{
    $away = Team::factory()->create();
    $fixture->update([
        'first_innings_team_id' => $team->id,
        'home_team_id' => $fixture->home_team_id ?? $team->id,
        'away_team_id' => $fixture->away_team_id ?? $away->id,
    ]);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $fixture->away_team_id,
        'sequence' => 2,
    ]);

    statsScoringService()->record($ourInnings, ['striker_id' => null, 'runs' => $ourTotal]);
    statsScoringService()->record($oppInnings, ['bowler_id' => null, 'runs' => $oppTotal]);

    $ourInnings->update(['completed_at' => now()]);
    $oppInnings->update(['completed_at' => now()]);
}

test('batting card matches net runs including out deductions', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create();
    $player = Player::factory()->for($team)->create([
        'name' => 'Alex Batter',
        'squad_number' => 7,
    ]);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    statsScoringService()->record($innings, ['striker_id' => $player->id, 'runs' => 4]);
    statsScoringService()->record($innings, ['striker_id' => $player->id, 'runs' => 6]);
    statsScoringService()->record($innings, [
        'striker_id' => $player->id,
        'runs' => -5,
        'is_out' => true,
    ]);

    $card = statsTestService()->battingCard($innings);

    expect($card)->toHaveCount(1)
        ->and($card[0]['player'])->toBe('Alex Batter')
        ->and($card[0]['runs'])->toBe(5)
        ->and($card[0]['balls'])->toBe(3)
        ->and($card[0]['fours'])->toBe(1)
        ->and($card[0]['sixes'])->toBe(1)
        ->and($card[0]['dismissals'])->toBe(1);
});

test('season batting aggregates runs and balls across fixtures with best single innings', function () {
    [
        'team' => $team,
        'season' => $season,
        'player' => $player,
        'fixtureOne' => $fixtureOne,
        'fixtureTwo' => $fixtureTwo,
    ] = createSeasonWithFixtures();

    $fixtureOne->update(['first_innings_team_id' => $team->id]);

    $inningsOne = Innings::factory()->for($fixtureOne)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    Innings::factory()->for($fixtureOne)->create([
        'batting_team_id' => null,
        'sequence' => 2,
    ]);

    statsScoringService()->record($inningsOne, ['striker_id' => $player->id, 'runs' => 4]);
    statsScoringService()->record($inningsOne, ['striker_id' => $player->id, 'runs' => 6]);

    $fixtureTwo->update(['first_innings_team_id' => $team->id]);

    $inningsTwo = Innings::factory()->for($fixtureTwo)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    Innings::factory()->for($fixtureTwo)->create([
        'batting_team_id' => null,
        'sequence' => 2,
    ]);

    statsScoringService()->record($inningsTwo, ['striker_id' => $player->id, 'runs' => 3]);
    statsScoringService()->record($inningsTwo, ['striker_id' => $player->id, 'runs' => 2]);
    statsScoringService()->record($inningsTwo, ['striker_id' => $player->id, 'runs' => 1]);

    $batting = statsTestService()->seasonBatting($season);

    expect($batting)->toHaveCount(1)
        ->and($batting[0]['runs'])->toBe(16)
        ->and($batting[0]['balls'])->toBe(5)
        ->and($batting[0]['innings'])->toBe(2)
        ->and($batting[0]['best'])->toBe(10)
        ->and($batting[0]['fours'])->toBe(1)
        ->and($batting[0]['sixes'])->toBe(1);
});

test('pairing stats aggregate blocks and runs for the same pair across fixtures', function () {
    [
        'team' => $team,
        'season' => $season,
        'fixtureOne' => $fixtureOne,
        'fixtureTwo' => $fixtureTwo,
    ] = createSeasonWithFixtures();

    $playerOne = Player::factory()->for($team)->create([
        'name' => 'Sam Alpha',
        'squad_number' => 1,
    ]);

    $playerTwo = Player::factory()->for($team)->create([
        'name' => 'Sam Beta',
        'squad_number' => 2,
    ]);

    $fixtureOne->update(['first_innings_team_id' => $team->id]);

    $inningsOne = Innings::factory()->for($fixtureOne)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    BattingBlock::query()->create([
        'innings_id' => $inningsOne->id,
        'block_number' => 1,
        'player_a_id' => $playerOne->id,
        'player_b_id' => $playerTwo->id,
    ]);

    statsScoringService()->record($inningsOne, [
        'striker_id' => $playerOne->id,
        'runs' => 6,
    ]);
    statsScoringService()->record($inningsOne, [
        'striker_id' => $playerTwo->id,
        'runs' => 4,
    ]);

    $fixtureTwo->update(['first_innings_team_id' => $team->id]);

    $inningsTwo = Innings::factory()->for($fixtureTwo)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    BattingBlock::query()->create([
        'innings_id' => $inningsTwo->id,
        'block_number' => 1,
        'player_a_id' => $playerOne->id,
        'player_b_id' => $playerTwo->id,
    ]);

    statsScoringService()->record($inningsTwo, [
        'striker_id' => $playerOne->id,
        'runs' => 2,
    ]);
    statsScoringService()->record($inningsTwo, [
        'striker_id' => $playerTwo->id,
        'runs' => 1,
    ]);

    $pairings = statsTestService()->pairingStats($season);

    expect($pairings)->toHaveCount(1)
        ->and($pairings[0]['player_a'])->toBe('Sam Alpha')
        ->and($pairings[0]['player_b'])->toBe('Sam Beta')
        ->and($pairings[0]['blocks_batted'])->toBe(2)
        ->and($pairings[0]['total_runs'])->toBe(13)
        ->and($pairings[0]['best_block'])->toBe(10)
        ->and($pairings[0]['average_per_block'])->toBe(6.5);
});

test('team record counts a win and a tie from completed fixtures', function () {
    [
        'team' => $team,
        'season' => $season,
        'fixtureOne' => $fixtureOne,
        'fixtureTwo' => $fixtureTwo,
    ] = createSeasonWithFixtures();

    createCompletedFixture($fixtureOne, $team, 120, 100);
    createCompletedFixture($fixtureTwo, $team, 95, 95);

    expect(statsTestService()->teamRecord($season))->toBe([
        'played' => 2,
        'won' => 1,
        'lost' => 0,
        'tied' => 1,
    ]);
});

test('leaderboards and standings include both teams from a completed head-to-head fixture', function () {
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();

    $homeBatter = Player::factory()->for($home)->create(['name' => 'Home Batter']);
    $awayBatter = Player::factory()->for($away)->create(['name' => 'Away Batter']);
    $homeBowler = Player::factory()->for($home)->create(['name' => 'Home Bowler']);
    $awayBowler = Player::factory()->for($away)->create(['name' => 'Away Bowler']);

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
    $awayInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $scoring = statsScoringService();
    $scoring->record($homeInnings, ['striker_id' => $homeBatter->id, 'runs' => 50]);
    $scoring->record($awayInnings, [
        'striker_id' => $awayBatter->id,
        'bowler_id' => $homeBowler->id,
        'runs' => 30,
    ]);
    $scoring->record($homeInnings, [
        'striker_id' => $homeBatter->id,
        'bowler_id' => $awayBowler->id,
        'runs' => 0,
    ]);
    $homeInnings->update(['completed_at' => now()]);
    $awayInnings->update(['completed_at' => now()]);

    $stats = statsTestService();

    $battingPlayers = collect($stats->battingLeaderboard($season))->pluck('player')->sort()->values()->all();
    expect($battingPlayers)->toBe(['Away Batter', 'Home Batter']);

    $bowlingPlayers = collect($stats->bowlingLeaderboard($season))->pluck('player')->sort()->values()->all();
    expect($bowlingPlayers)->toBe(['Away Bowler', 'Home Bowler']);

    $standings = collect($stats->standings($season))->keyBy('team');
    expect($standings['Home XI'])->toMatchArray([
        'played' => 1,
        'won' => 1,
        'lost' => 0,
        'tied' => 0,
        'points' => 2,
    ]);
    expect($standings['Away XI'])->toMatchArray([
        'played' => 1,
        'won' => 0,
        'lost' => 1,
        'tied' => 0,
        'points' => 0,
    ]);

    $allTimeBatting = collect($stats->battingLeaderboard())->pluck('player')->sort()->values()->all();
    expect($allTimeBatting)->toBe(['Away Batter', 'Home Batter']);
});

test('guest players are excluded from leaderboards but the fixture still counts in standings', function () {
    $home = Team::factory()->create(['name' => 'Club A']);
    $away = Team::factory()->create(['name' => 'Club B']);
    $season = Season::factory()->for($home)->create();

    $real = Player::factory()->for($home)->create(['name' => 'Real Hero']);
    $guest = Player::factory()->for($home)->guest()->create(['name' => 'Guest Hero']);
    $awayBowler = Player::factory()->for($away)->create(['name' => 'Away Bowler']);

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
    $awayInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $scoring = statsScoringService();
    $scoring->record($homeInnings, ['striker_id' => $real->id, 'runs' => 10]);
    $scoring->record($homeInnings, ['striker_id' => $guest->id, 'runs' => 40]);
    $scoring->record($awayInnings, ['bowler_id' => $guest->id, 'runs' => 20]);
    $scoring->record($awayInnings, ['striker_id' => null, 'bowler_id' => $awayBowler->id, 'runs' => 20]);
    $homeInnings->update(['completed_at' => now()]);
    $awayInnings->update(['completed_at' => now()]);

    $stats = statsTestService();

    expect(collect($stats->battingLeaderboard($season))->pluck('player')->all())->toBe(['Real Hero'])
        ->and(collect($stats->bowlingLeaderboard($season))->pluck('player')->all())->toBe(['Away Bowler'])
        ->and($stats->teamRecord($season))->toMatchArray([
            'played' => 1,
            'won' => 1,
            'lost' => 0,
            'tied' => 0,
        ]);
});

test('legacy fixtures with a null away team do not break standings or leaderboards', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $player = Player::factory()->for($team)->create(['name' => 'Solo Batter']);

    $legacy = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => null,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $innings = Innings::factory()->for($legacy)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    statsScoringService()->record($innings, ['striker_id' => $player->id, 'runs' => 7]);

    $stats = statsTestService();

    expect($stats->standings($season))->toBe([])
        ->and($stats->battingLeaderboard($season))->toHaveCount(1)
        ->and($stats->battingLeaderboard($season)[0]['runs'])->toBe(7);
});

test('bowling leaderboard inns counts innings the player bowled in', function () {
    [
        'team' => $team,
        'season' => $season,
        'fixtureOne' => $fixtureOne,
        'fixtureTwo' => $fixtureTwo,
    ] = createSeasonWithFixtures();

    $bowler = Player::factory()->for($team)->create(['name' => 'Alex Bowler']);
    $away = Team::factory()->create();

    $fixtureOne->update([
        'first_innings_team_id' => $away->id,
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
    ]);

    $awayInningsOne = Innings::factory()->for($fixtureOne)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);

    statsScoringService()->record($awayInningsOne, [
        'striker_id' => null,
        'bowler_id' => $bowler->id,
        'runs' => 6,
    ]);

    $fixtureTwo->update([
        'first_innings_team_id' => $away->id,
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
    ]);

    $awayInningsTwo = Innings::factory()->for($fixtureTwo)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);
    $homeInningsTwo = Innings::factory()->for($fixtureTwo)->create([
        'batting_team_id' => $team->id,
        'sequence' => 2,
    ]);

    statsScoringService()->record($awayInningsTwo, [
        'striker_id' => null,
        'bowler_id' => $bowler->id,
        'runs' => 4,
    ]);
    statsScoringService()->record($homeInningsTwo, [
        'striker_id' => $bowler->id,
        'runs' => 8,
    ]);

    $bowling = collect(statsTestService()->bowlingLeaderboard($season))->keyBy('player');

    expect($bowling['Alex Bowler']['innings'])->toBe(2)
        ->and($bowling['Alex Bowler']['runs'])->toBe(10);
});

test('bowling leaderboard runs match scorecard bowling figures', function () {
    $home = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Home Batter']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Away Bowler']);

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

    $scoring = statsScoringService();
    $scoring->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => 4,
    ]);
    $scoring->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => 1,
        'extra_type' => 'wide',
    ]);
    $scoring->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => -5,
        'is_out' => true,
    ]);

    $stats = statsTestService();
    $card = $stats->bowlingCard($innings);
    $leaderboard = $stats->bowlingLeaderboard($season);

    expect($card)->toHaveCount(1)
        ->and($leaderboard)->toHaveCount(1)
        ->and($leaderboard[0]['player'])->toBe('Away Bowler')
        ->and($leaderboard[0]['runs'])->toBe($card[0]['runs'])
        ->and($leaderboard[0]['runs'])->toBe(0)
        ->and($leaderboard[0]['innings'])->toBe(1);
});
