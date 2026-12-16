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

it('creates a guest bowler, records an over, shows them on the scorecard, and excludes them from leaderboards', function () {
    $team = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'first_innings_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $homeBowler = Player::factory()->for($team)->create(['name' => 'Real Bowler']);
    $awayBatter = Player::factory()->for($away)->create(['name' => 'Away Batter']);

    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);
    Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 2,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->postJson("/innings/{$oppInnings->id}/guest-bowler", [
            'name' => 'Guest Spinner',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('player.name', 'Guest Spinner')
        ->assertJsonPath('player.is_guest', true);

    $guestBowler = Player::query()
        ->where('team_id', $team->id)
        ->where('name', 'Guest Spinner')
        ->where('is_guest', true)
        ->firstOrFail();

    $this->actingAs($user)
        ->postJson("/innings/{$oppInnings->id}/deliveries", [
            'striker_id' => $awayBatter->id,
            'bowler_id' => $guestBowler->id,
            'runs' => 2,
            'client_uuid' => '550e8400-e29b-41d4-a716-446655440701',
        ])
        ->assertOk()
        ->assertJsonPath('bowler_id', $guestBowler->id);

    // Same guest can bowl the rest of the over via bowler_guest fallback create if id omitted —
    // here we keep using the resolved id for the remaining balls.
    for ($ball = 2; $ball <= 6; $ball++) {
        app(ScoringService::class)->record($oppInnings, [
            'striker_id' => $awayBatter->id,
            'bowler_id' => $guestBowler->id,
            'runs' => 1,
            'client_uuid' => sprintf('550e8400-e29b-41d4-a716-4466554407%02d', $ball),
        ]);
    }

    $stats = app(StatsService::class);
    $card = collect($stats->bowlingCard($oppInnings))->pluck('name')->all();

    expect($card)->toContain('Guest Spinner')
        ->and(collect($stats->seasonBowling($season))->pluck('player')->all())
        ->not->toContain('Guest Spinner')
        ->and(collect($stats->bowlingLeaderboard())->pluck('player')->all())
        ->not->toContain('Guest Spinner');

    // Real bowler still counts when they bowl.
    app(ScoringService::class)->record($oppInnings, [
        'striker_id' => $awayBatter->id,
        'bowler_id' => $homeBowler->id,
        'runs' => 0,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440799',
    ]);

    expect(collect($stats->seasonBowling($season))->pluck('player')->all())
        ->toBe(['Real Bowler'])
        ->and(collect($stats->bowlingLeaderboard())->pluck('player')->all())
        ->toContain('Real Bowler')
        ->and(collect($stats->bowlingLeaderboard())->pluck('player')->all())
        ->not->toContain('Guest Spinner');
});

it('records a delivery with bowler_guest flag when no bowler_id is sent', function () {
    $team = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $batter = Player::factory()->for($away)->create(['name' => 'Batter']);

    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 1,
    ]);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->postJson("/innings/{$innings->id}/deliveries", [
            'striker_id' => $batter->id,
            'bowler_guest' => true,
            'bowler_guest_name' => '  ',
            'runs' => 4,
            'client_uuid' => '550e8400-e29b-41d4-a716-446655440801',
        ])
        ->assertOk();

    $delivery = $innings->deliveries()->firstOrFail();
    $bowler = Player::query()->findOrFail($delivery->bowler_id);

    expect($bowler->is_guest)->toBeTrue()
        ->and($bowler->name)->toBe('Guest')
        ->and($bowler->team_id)->toBe($team->id);
});

it('still allows batting guest slots after guest bowler changes', function () {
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
            'player_b_guest_name' => 'Ringer Pat',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect($innings->battingBlocks()->count())->toBe(1)
        ->and(Player::query()->where('name', 'Ringer Pat')->where('is_guest', true)->exists())->toBeTrue();
});
