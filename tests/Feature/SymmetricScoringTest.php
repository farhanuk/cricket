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
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

function symmetricScoring(): ScoringService
{
    return app(ScoringService::class);
}

function symmetricStats(): StatsService
{
    return app(StatsService::class);
}

/**
 * @return array{team: Team, away: Team, season: Season, fixture: Fixture, homePlayers: Collection, awayPlayers: Collection}
 */
function createSymmetricMatchSetup(bool $awayHasRoster = true): array
{
    $team = Team::factory()->create(['name' => 'Home XI']);
    $away = Team::factory()->create(['name' => 'Away XI']);
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
        'opponent' => 'Away XI',
        'first_innings_team_id' => $team->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $homePlayers = collect(range(1, 8))->map(
        fn (int $number) => Player::factory()->for($team)->create([
            'name' => "Home {$number}",
            'squad_number' => $number,
        ]),
    );

    $awayPlayers = collect();

    if ($awayHasRoster) {
        $awayPlayers = collect(range(1, 8))->map(
            fn (int $number) => Player::factory()->for($away)->create([
                'name' => "Away {$number}",
                'squad_number' => $number,
            ]),
        );
    }

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    return compact('team', 'away', 'season', 'fixture', 'homePlayers', 'awayPlayers', 'ourInnings', 'oppInnings');
}

it('records striker and bowler for both innings and fills both scorecards and season leaderboards', function () {
    [
        'team' => $team,
        'season' => $season,
        'fixture' => $fixture,
        'homePlayers' => $homePlayers,
        'awayPlayers' => $awayPlayers,
        'ourInnings' => $ourInnings,
        'oppInnings' => $oppInnings,
    ] = createSymmetricMatchSetup(true);

    $scoring = symmetricScoring();

    // Home batting / away bowling
    $scoring->record($ourInnings, [
        'striker_id' => $homePlayers[0]->id,
        'bowler_id' => $awayPlayers[0]->id,
        'runs' => 4,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440101',
    ]);
    $scoring->record($ourInnings, [
        'striker_id' => $homePlayers[1]->id,
        'bowler_id' => $awayPlayers[0]->id,
        'runs' => 6,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440102',
    ]);

    // Away batting / home bowling
    $scoring->record($oppInnings, [
        'striker_id' => $awayPlayers[0]->id,
        'bowler_id' => $homePlayers[2]->id,
        'runs' => 2,
        'is_out' => true,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440201',
    ]);
    $scoring->record($oppInnings, [
        'striker_id' => $awayPlayers[1]->id,
        'bowler_id' => $homePlayers[2]->id,
        'runs' => 1,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440202',
    ]);

    expect($ourInnings->deliveries()->whereNotNull('striker_id')->whereNotNull('bowler_id')->count())->toBe(2)
        ->and($oppInnings->deliveries()->whereNotNull('striker_id')->whereNotNull('bowler_id')->count())->toBe(2)
        ->and($ourInnings->hasIndividualBatting())->toBeTrue()
        ->and($oppInnings->hasIndividualBatting())->toBeTrue();

    $stats = symmetricStats();
    $homeBatting = collect($stats->battingCard($ourInnings))->pluck('player')->all();
    $awayBatting = collect($stats->battingCard($oppInnings))->pluck('player')->all();
    $awayBowling = collect($stats->bowlingCard($ourInnings))->pluck('name')->all();
    $homeBowling = collect($stats->bowlingCard($oppInnings))->pluck('name')->all();

    expect($homeBatting)->toContain('Home 1', 'Home 2')
        ->and($awayBatting)->toContain('Away 1', 'Away 2')
        ->and($awayBowling)->toContain('Away 1')
        ->and($homeBowling)->toContain('Home 3');

    $seasonBatting = collect($stats->seasonBatting($season))->pluck('player')->all();
    $seasonBowling = collect($stats->seasonBowling($season))->pluck('player')->all();

    expect($seasonBatting)->toContain('Home 1', 'Home 2')
        ->and($seasonBowling)->toContain('Home 3');

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/fixtures/{$fixture->id}/scorecard")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/scorecard')
            ->has('innings', 2)
            ->where('innings.0.batting_individual_recorded', true)
            ->where('innings.1.batting_individual_recorded', true)
            ->has('innings.0.batting', 2)
            ->has('innings.1.batting', 2));
});

it('uses guest roster for a rosterless batting side, shows guests on the scorecard, and excludes them from leaderboards', function () {
    [
        'team' => $team,
        'away' => $away,
        'season' => $season,
        'fixture' => $fixture,
        'homePlayers' => $homePlayers,
        'ourInnings' => $ourInnings,
        'oppInnings' => $oppInnings,
    ] = createSymmetricMatchSetup(false);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/innings/{$oppInnings->id}/score")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('scoring/index')
            ->where('usingGuestBatters', true)
            ->where('usingGuestBowlers', false)
            ->has('battingPlayers', 8)
            ->where('battingPlayers.0.name', 'Player 1'));

    expect($away->players()->where('is_guest', true)->count())->toBe(8);

    $guests = $away->players()->where('is_guest', true)->orderBy('squad_number')->get();
    $scoring = symmetricScoring();

    $scoring->record($oppInnings, [
        'striker_id' => $guests[0]->id,
        'bowler_id' => $homePlayers[0]->id,
        'runs' => 10,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440301',
    ]);
    $scoring->record($ourInnings, [
        'striker_id' => $homePlayers[0]->id,
        'bowler_id' => $guests[1]->id,
        'runs' => 3,
        'client_uuid' => '550e8400-e29b-41d4-a716-446655440302',
    ]);

    $stats = symmetricStats();

    expect(collect($stats->battingCard($oppInnings))->pluck('player')->all())->toContain('Player 1')
        ->and(collect($stats->bowlingCard($ourInnings))->pluck('name')->all())->toContain('Player 2')
        ->and(collect($stats->seasonBatting($season))->pluck('player')->all())->toBe(['Home 1'])
        ->and(collect($stats->seasonBowling($season))->pluck('player')->all())->toBe(['Home 1'])
        ->and(collect($stats->battingLeaderboard())->pluck('player')->all())->not->toContain('Player 1')
        ->and(collect($stats->bowlingLeaderboard())->pluck('player')->all())->not->toContain('Player 2');

    $this->actingAs($user)
        ->get("/fixtures/{$fixture->id}/scorecard")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('innings.1.batting_individual_recorded', true)
            ->where('innings.1.batting.0.player', 'Player 1'));
});

it('renders a legacy team-total opposition innings without error', function () {
    $team = Team::factory()->create();
    $season = Season::factory()->for($team)->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => null,
        'opponent' => 'Old Opp',
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $legacyOpp = Innings::factory()->for($fixture)->create([
        'batting_team_id' => null,
        'sequence' => 2,
    ]);

    $batter = Player::factory()->for($team)->create(['name' => 'Legacy Batter']);
    $scoring = symmetricScoring();
    $scoring->record($ourInnings, [
        'striker_id' => $batter->id,
        'runs' => 40,
    ]);
    // Legacy opposition: total only, no strikers.
    $scoring->record($legacyOpp, [
        'bowler_id' => null,
        'runs' => 35,
    ]);

    $ourInnings->update(['completed_at' => now()]);
    $legacyOpp->update(['completed_at' => now()]);

    expect($legacyOpp->hasIndividualBatting())->toBeFalse();

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get("/fixtures/{$fixture->id}/scorecard")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('match/scorecard')
            ->has('innings', 2)
            ->where('innings.0.batting_individual_recorded', true)
            ->where('innings.1.batting_individual_recorded', false)
            ->where('innings.1.batting', []));

    $this->actingAs($user)
        ->get("/innings/{$legacyOpp->id}/score")
        ->assertOk();
});

it('requires both striker_id and bowler_id when recording a delivery via HTTP', function () {
    [
        'homePlayers' => $homePlayers,
        'awayPlayers' => $awayPlayers,
        'ourInnings' => $ourInnings,
        'oppInnings' => $oppInnings,
    ] = createSymmetricMatchSetup(true);

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->post("/innings/{$ourInnings->id}/deliveries", [
            'striker_id' => $homePlayers[0]->id,
            'runs' => 4,
        ])
        ->assertSessionHasErrors('bowler_id');

    $this->actingAs($user)
        ->post("/innings/{$oppInnings->id}/deliveries", [
            'bowler_id' => $homePlayers[0]->id,
            'runs' => 4,
        ])
        ->assertSessionHasErrors('striker_id');

    $this->actingAs($user)
        ->post("/innings/{$oppInnings->id}/deliveries", [
            'striker_id' => $awayPlayers[0]->id,
            'bowler_id' => $homePlayers[0]->id,
            'runs' => 4,
            'client_uuid' => '550e8400-e29b-41d4-a716-446655440401',
        ])
        ->assertRedirect("/innings/{$oppInnings->id}/score");

    $delivery = $oppInnings->deliveries()->first();

    expect($delivery->striker_id)->toBe($awayPlayers[0]->id)
        ->and($delivery->bowler_id)->toBe($homePlayers[0]->id)
        ->and($delivery->pair_id)->toBeNull();
});
