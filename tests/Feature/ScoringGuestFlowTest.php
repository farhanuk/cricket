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

uses(RefreshDatabase::class);

it('records again with the same bowler after undo on the first ball of an over', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Alex']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Bob']);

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

    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $bowlerUuid = '550e8400-e29b-41d4-a716-446655440091';
    $retryUuid = '550e8400-e29b-41d4-a716-446655440092';

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/deliveries", [
            'striker_id' => $batter->id,
            'bowler_id' => $bowler->id,
            'runs' => 4,
            'client_uuid' => $bowlerUuid,
        ])
        ->assertOk();

    $this->actingAs($user)
        ->post("/innings/{$innings->id}/undo")
        ->assertRedirect();

    expect($innings->deliveries()->count())->toBe(0);

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/deliveries", [
            'striker_id' => $batter->id,
            'bowler_id' => $bowler->id,
            'runs' => 2,
            'client_uuid' => $retryUuid,
        ])
        ->assertOk();

    $innings->refresh();

    expect($innings->deliveries()->count())->toBe(1)
        ->and($innings->deliveries()->first()->bowler_id)->toBe($bowler->id)
        ->and($innings->deliveries()->first()->runs)->toBe(2);
});

it('scores a rosterless batting innings with auto guest blocks and guest bowling slots', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();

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

    $this->actingAs($user)
        ->get("/innings/{$awayInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', true)
            ->where('usingGuestBowlers', true)
            ->has('battingBlocks', 4));

    $awayGuests = $away->players()->where('is_guest', true)->orderBy('squad_number')->get();
    $homeGuests = $home->players()->where('is_guest', true)->orderBy('squad_number')->get();

    expect($awayGuests)->toHaveCount(8)
        ->and($homeGuests)->toHaveCount(8);

    $scoring = app(ScoringService::class);
    $scoring->record($awayInnings, [
        'striker_id' => $awayGuests[0]->id,
        'bowler_id' => $homeGuests[0]->id,
        'runs' => 4,
        'client_uuid' => '550e8400-e29b-41d4-a716-4466554400a1',
    ]);

    expect($awayInnings->deliveries()->count())->toBe(1)
        ->and(app(StatsService::class)->battingLeaderboard($season))->toBe([])
        ->and(app(StatsService::class)->bowlingLeaderboard($season))->toBe([]);
});

it('exposes roster batting with guest bowling for striker-only selection', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();
    $batterA = Player::factory()->for($home)->create(['name' => 'Amir']);
    $batterB = Player::factory()->for($home)->create(['name' => 'Zara']);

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
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/blocks", [
            'block_number' => 1,
            'player_a_id' => $batterA->id,
            'player_b_id' => $batterB->id,
        ])
        ->assertOk();

    $this->actingAs($user)
        ->get("/innings/{$innings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', false)
            ->where('usingGuestBowlers', true)
            ->has('battingBlocks', 1));

    $bowler = $away->players()->where('is_guest', true)->orderBy('squad_number')->first();

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/deliveries", [
            'striker_id' => $batterA->id,
            'bowler_id' => $bowler->id,
            'runs' => 3,
            'client_uuid' => '550e8400-e29b-41d4-a716-4466554400b1',
        ])
        ->assertOk();

    expect($innings->deliveries()->count())->toBe(1);
});

it('covers both roster sides with block and bowler selection', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();

    $homeBowler = Player::factory()->for($home)->create(['name' => 'Home Bowler']);
    $awayBatter = Player::factory()->for($away)->create(['name' => 'Away Batter']);
    $awayBatterB = Player::factory()->for($away)->create(['name' => 'Away Batter B']);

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

    $this->actingAs($user)
        ->get("/innings/{$awayInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', false)
            ->where('usingGuestBowlers', false));

    $this->actingAs($user)
        ->postJson("/innings/{$awayInnings->id}/blocks", [
            'block_number' => 1,
            'player_a_id' => $awayBatter->id,
            'player_b_id' => $awayBatterB->id,
        ])
        ->assertOk();

    $this->actingAs($user)
        ->postJson("/innings/{$awayInnings->id}/deliveries", [
            'striker_id' => $awayBatter->id,
            'bowler_id' => $homeBowler->id,
            'runs' => 1,
            'client_uuid' => '550e8400-e29b-41d4-a716-4466554400c1',
        ])
        ->assertOk();

    expect($awayInnings->deliveries()->count())->toBe(1);
});

it('covers guest batting with roster bowling on a rosterless away side', function () {
    $user = User::factory()->superAdmin()->create();
    $home = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($home)->create();
    $homeBowler = Player::factory()->for($home)->create(['name' => 'Home Bowler']);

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

    $this->actingAs($user)
        ->get("/innings/{$awayInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', true)
            ->where('usingGuestBowlers', false)
            ->has('battingBlocks', 4));

    $guest = $away->players()->where('is_guest', true)->orderBy('squad_number')->first();
    expect($guest)->not->toBeNull();

    app(ScoringService::class)->record($awayInnings, [
        'striker_id' => $guest->id,
        'bowler_id' => $homeBowler->id,
        'runs' => 2,
        'client_uuid' => '550e8400-e29b-41d4-a716-4466554400d1',
    ]);

    expect($awayInnings->deliveries()->count())->toBe(1);
});
