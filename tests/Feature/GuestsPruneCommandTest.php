<?php

use App\Models\Delivery;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

it('removes unreferenced guest players but keeps guests with deliveries', function () {
    $team = Team::factory()->create();
    $orphan = Player::factory()->for($team)->guest(1)->create(['name' => 'Orphan Guest']);
    $used = Player::factory()->for($team)->guest()->create(['name' => 'Used Guest']);

    $season = Season::factory()->for($team)->create();
    $away = Team::factory()->create();
    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $away->id,
    ]);
    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    app(ScoringService::class)->record($innings, [
        'striker_id' => $used->id,
        'runs' => 4,
    ]);

    expect(Delivery::query()->where('striker_id', $used->id)->exists())->toBeTrue();

    $exit = Artisan::call('guests:prune');

    expect($exit)->toBe(0)
        ->and(Player::query()->find($orphan->id))->toBeNull()
        ->and(Player::query()->find($used->id))->not->toBeNull();
});

it('is idempotent when run twice', function () {
    $team = Team::factory()->create();
    Player::factory()->for($team)->guest(2)->create();

    Artisan::call('guests:prune');
    $firstOutput = Artisan::output();

    Artisan::call('guests:prune');
    $secondOutput = Artisan::output();

    expect($firstOutput)->toContain('Deleted 1')
        ->and($secondOutput)->toContain('Deleted 0');
});
