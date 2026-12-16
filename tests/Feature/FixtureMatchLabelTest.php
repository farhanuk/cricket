<?php

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders home vs away and home vs TBC match labels', function () {
    $home = Team::factory()->create(['name' => 'Alpha CC']);
    $away = Team::factory()->create(['name' => 'Bravo CC']);
    $season = Season::factory()->for($home)->create();

    $withAway = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
    ]);

    $withoutAway = Fixture::factory()->for($season)->withoutAwayTeam()->create([
        'home_team_id' => $home->id,
    ]);

    expect($withAway->matchLabel())->toBe('Alpha CC vs Bravo CC')
        ->and($withoutAway->matchLabel())->toBe('Alpha CC vs TBC');
});
