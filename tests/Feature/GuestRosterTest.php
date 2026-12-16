<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Services\ScoringService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates exactly eight guest players and is idempotent', function () {
    $team = Team::factory()->create();

    $first = $team->ensureGuestRoster();

    expect($first)->toHaveCount(8)
        ->and($first->every(fn (Player $player) => $player->is_guest))->toBeTrue()
        ->and($first->pluck('name')->all())->toBe([
            'Player 1',
            'Player 2',
            'Player 3',
            'Player 4',
            'Player 5',
            'Player 6',
            'Player 7',
            'Player 8',
        ]);

    $second = $team->ensureGuestRoster();

    expect($second)->toHaveCount(8)
        ->and($team->players()->where('is_guest', true)->count())->toBe(8)
        ->and($second->pluck('id')->sort()->values()->all())
        ->toBe($first->pluck('id')->sort()->values()->all());
});

it('excludes guest players from season and all-time batting and bowling leaderboards', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $real = Player::factory()->for($team)->create(['name' => 'Real Batter']);
    $guest = Player::factory()->for($team)->guest(1)->create();

    $away = Team::factory()->create(['name' => 'Opposition']);
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $scoring = app(ScoringService::class);
    $scoring->record($ourInnings, ['striker_id' => $real->id, 'runs' => 20]);
    $scoring->record($ourInnings, ['striker_id' => $guest->id, 'runs' => 50]);
    $scoring->record($oppInnings, ['bowler_id' => $real->id, 'runs' => 4, 'is_out' => true]);
    $scoring->record($oppInnings, ['bowler_id' => $guest->id, 'runs' => 2, 'is_out' => true]);

    $stats = app(StatsService::class);

    $seasonBatting = $stats->seasonBatting($season);
    $seasonBowling = $stats->seasonBowling($season);
    $allTimeBatting = $stats->battingLeaderboard();
    $allTimeBowling = $stats->bowlingLeaderboard();

    expect(collect($seasonBatting)->pluck('player')->all())->toBe(['Real Batter'])
        ->and(collect($seasonBowling)->pluck('player')->all())->toBe(['Real Batter'])
        ->and(collect($allTimeBatting)->pluck('player')->all())->toBe(['Real Batter'])
        ->and(collect($allTimeBowling)->pluck('player')->all())->toBe(['Real Batter']);

    // Guests still appear on the per-match scorecard.
    $battingCard = $stats->battingCard($ourInnings);
    $bowlingCard = $stats->bowlingCard($oppInnings);

    expect(collect($battingCard)->pluck('player')->all())->toContain('Real Batter', 'Player 1')
        ->and(collect($bowlingCard)->pluck('name')->all())->toContain('Real Batter', 'Player 1');
});
