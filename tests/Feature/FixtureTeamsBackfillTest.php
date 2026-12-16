<?php

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Support\FixtureTeamsBackfiller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('backfills home and away team ids from season team and opponent name', function () {
    $home = Team::factory()->create(['name' => 'Drive to Survive']);
    $away = Team::factory()->create(['name' => 'Rivals CC']);
    $season = Season::factory()->for($home)->create();

    $matched = Fixture::factory()->for($season)->create([
        'opponent' => 'Rivals CC',
        'is_placeholder_opponent' => false,
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    $unmatched = Fixture::factory()->for($season)->create([
        'opponent' => 'Ghost XI',
        'is_placeholder_opponent' => false,
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    $placeholder = Fixture::factory()->for($season)->placeholderOpponent()->create([
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    // Migration already ran backfill on create; clear and re-run to assert the command path.
    Fixture::query()->update([
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    $exit = Artisan::call('fixtures:backfill-teams');

    expect($exit)->toBe(0);

    $matched->refresh();
    $unmatched->refresh();
    $placeholder->refresh();

    expect($matched->home_team_id)->toBe($home->id)
        ->and($matched->away_team_id)->toBe($away->id)
        ->and($matched->homeTeam->is($home))->toBeTrue()
        ->and($matched->awayTeam->is($away))->toBeTrue();

    expect($unmatched->home_team_id)->toBe($home->id)
        ->and($unmatched->away_team_id)->toBeNull();

    expect($placeholder->home_team_id)->toBe($home->id)
        ->and($placeholder->away_team_id)->toBeNull();

    // Idempotent: second run makes no further changes.
    $second = FixtureTeamsBackfiller::run();

    expect($second['home_set'])->toBe(0)
        ->and($second['away_set'])->toBe(0)
        ->and($second['unchanged'])->toBe(3)
        ->and($second['unresolved'])->toHaveCount(1)
        ->and($second['unresolved'][0]['id'])->toBe($unmatched->id)
        ->and($second['unresolved'][0]['opponent'])->toBe('Ghost XI');
});

it('matches opponent teams case-insensitively when backfilling away_team_id', function () {
    $home = Team::factory()->create(['name' => 'Home Side']);
    $away = Team::factory()->create(['name' => 'Northbridge Nets']);
    $season = Season::factory()->for($home)->create();

    $fixture = Fixture::factory()->for($season)->create([
        'opponent' => 'northbridge nets',
        'is_placeholder_opponent' => false,
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    Fixture::query()->update([
        'home_team_id' => null,
        'away_team_id' => null,
    ]);

    FixtureTeamsBackfiller::run();

    $fixture->refresh();

    expect($fixture->home_team_id)->toBe($home->id)
        ->and($fixture->away_team_id)->toBe($away->id);
});
