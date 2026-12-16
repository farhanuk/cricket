<?php

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Support\FixtureTeamsBackfiller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('backfills home_team_id from season team when missing', function () {
    $home = Team::factory()->create(['name' => 'Home Side']);
    $season = Season::factory()->for($home)->create();

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => null,
        'away_team_id' => Team::factory()->create()->id,
    ]);

    $fixture->update(['home_team_id' => null]);

    $exit = Artisan::call('fixtures:backfill-teams');

    expect($exit)->toBe(0);

    $fixture->refresh();

    expect($fixture->home_team_id)->toBe($home->id);

    $second = FixtureTeamsBackfiller::run();

    expect($second['home_set'])->toBe(0)
        ->and($second['unchanged'])->toBeGreaterThanOrEqual(1);
});
