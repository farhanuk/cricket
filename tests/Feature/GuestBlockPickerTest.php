<?php

use App\Models\BattingBlock;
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

it('auto-fills guest batting blocks and skips the picker for a rosterless team', function () {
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

    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 2,
    ]);

    expect($oppInnings->battingBlocks()->count())->toBe(0);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/innings/{$oppInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('usingGuestBatters', true)
            ->has('battingBlocks', 4)
            ->where('battingBlocks.0.block_number', 1)
            ->where('battingBlocks.3.block_number', 4));

    $blocks = $oppInnings->fresh()->battingBlocks()->orderBy('block_number')->get();
    $guests = $away->players()->where('is_guest', true)->orderBy('squad_number')->get();

    expect($blocks)->toHaveCount(4)
        ->and($guests)->toHaveCount(8)
        ->and($blocks[0]->player_a_id)->toBe($guests[0]->id)
        ->and($blocks[0]->player_b_id)->toBe($guests[1]->id)
        ->and($blocks[1]->player_a_id)->toBe($guests[2]->id)
        ->and($blocks[1]->player_b_id)->toBe($guests[3]->id)
        ->and($blocks[2]->player_a_id)->toBe($guests[4]->id)
        ->and($blocks[2]->player_b_id)->toBe($guests[5]->id)
        ->and($blocks[3]->player_a_id)->toBe($guests[6]->id)
        ->and($blocks[3]->player_b_id)->toBe($guests[7]->id);
});

it('records a roster + ringer block, shows the ringer on the scorecard, and excludes them from leaderboards', function () {
    $team = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $team->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $real = Player::factory()->for($team)->create(['name' => 'Real Batter']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Away Bowler']);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->postJson("/innings/{$ourInnings->id}/blocks", [
            'block_number' => 1,
            'player_a_id' => $real->id,
            'player_a_guest' => false,
            'player_b_guest' => true,
            'player_b_guest_name' => 'Ringer Sam',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('block.block_number', 1)
        ->assertJsonPath('block.player_a_id', $real->id);

    $block = BattingBlock::query()->where('innings_id', $ourInnings->id)->firstOrFail();
    $ringer = Player::query()->findOrFail($block->player_b_id);

    expect($ringer->is_guest)->toBeTrue()
        ->and($ringer->name)->toBe('Ringer Sam')
        ->and($ringer->team_id)->toBe($team->id)
        ->and($block->player_a_id)->toBe($real->id);

    $scoring = app(ScoringService::class);
    $scoring->record($ourInnings, [
        'striker_id' => $real->id,
        'bowler_id' => $bowler->id,
        'runs' => 4,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440601',
    ]);
    $scoring->record($ourInnings, [
        'striker_id' => $ringer->id,
        'bowler_id' => $bowler->id,
        'runs' => 6,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440602',
    ]);

    $stats = app(StatsService::class);
    $card = collect($stats->battingCard($ourInnings))->pluck('player')->all();

    expect($card)->toContain('Real Batter', 'Ringer Sam')
        ->and(collect($stats->seasonBatting($season))->pluck('player')->all())->toBe(['Real Batter'])
        ->and(collect($stats->battingLeaderboard())->pluck('player')->all())->toBe(['Real Batter'])
        ->and(collect($stats->battingLeaderboard())->pluck('player')->all())->not->toContain('Ringer Sam');
});

it('rejects the same batsman twice in a block', function () {
    $team = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $a = Player::factory()->for($team)->create(['name' => 'Alex']);
    Player::factory()->for($team)->create(['name' => 'Blake']);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/blocks", [
            'block_number' => 1,
            'player_a_id' => $a->id,
            'player_b_id' => $a->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('player_b_id');
});

it('defaults an unnamed ringer to Guest', function () {
    $team = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $real = Player::factory()->for($team)->create(['name' => 'Casey']);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/blocks", [
            'block_number' => 1,
            'player_a_id' => $real->id,
            'player_b_guest' => true,
            'player_b_guest_name' => '   ',
        ])
        ->assertOk();

    $ringerId = BattingBlock::query()->where('innings_id', $innings->id)->value('player_b_id');

    expect(Player::query()->findOrFail($ringerId)->name)->toBe('Guest');
});
