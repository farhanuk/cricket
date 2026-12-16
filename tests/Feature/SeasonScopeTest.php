<?php

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createScopedSeasons(): array
{
    $team = Team::factory()->create(['is_primary' => true]);
    $awayA = Team::factory()->create(['name' => 'Side A']);
    $awayB = Team::factory()->create(['name' => 'Side B']);
    $seasonA = Season::factory()->for($team)->create(['name' => 'Season A']);
    $seasonB = Season::factory()->for($team)->create(['name' => 'Season B']);

    $fixtureA = Fixture::factory()->for($seasonA)->create([
        'opponent' => 'Side A',
        'home_team_id' => $team->id,
        'away_team_id' => $awayA->id,
    ]);
    $fixtureB = Fixture::factory()->for($seasonB)->create([
        'opponent' => 'Side B',
        'home_team_id' => $team->id,
        'away_team_id' => $awayB->id,
    ]);

    $inningsA = Innings::factory()->for($fixtureA)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $inningsB = Innings::factory()->for($fixtureB)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);

    return compact('team', 'seasonA', 'seasonB', 'fixtureA', 'fixtureB', 'inningsA', 'inningsB');
}

it('allows a season manager on assigned season routes and denies others by direct id', function () {
    [
        'seasonA' => $seasonA,
        'fixtureA' => $fixtureA,
        'fixtureB' => $fixtureB,
        'inningsA' => $inningsA,
        'inningsB' => $inningsB,
    ] = createScopedSeasons();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($seasonA);

    $this->actingAs($manager)->get(route('fixtures.match', $fixtureA))->assertOk();
    $this->actingAs($manager)->get(route('fixtures.scorecard', $fixtureA))->assertOk();
    $this->actingAs($manager)->get(route('scoring.show', $inningsA))->assertOk();
    $this->actingAs($manager)->get(route('fixtures.edit', $fixtureA))->assertOk();

    $this->actingAs($manager)->get(route('fixtures.match', $fixtureB))->assertForbidden();
    $this->actingAs($manager)->get(route('fixtures.scorecard', $fixtureB))->assertForbidden();
    $this->actingAs($manager)->get(route('scoring.show', $inningsB))->assertForbidden();
    $this->actingAs($manager)->get(route('fixtures.edit', $fixtureB))->assertForbidden();
    $this->actingAs($manager)->get(route('fixtures.selection', $fixtureB))->assertForbidden();
    $this->actingAs($manager)->get(route('fixtures.pairs', $fixtureB))->assertForbidden();
});

it('lists only the season managers assigned seasons on fixtures index', function () {
    [
        'seasonA' => $seasonA,
        'fixtureA' => $fixtureA,
        'fixtureB' => $fixtureB,
    ] = createScopedSeasons();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($seasonA);

    $this->actingAs($manager)
        ->get(route('fixtures.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('fixtures/index')
            ->has('fixtures', 1)
            ->where('fixtures.0.id', $fixtureA->id)
            ->where('fixtures.0.match_label', $fixtureA->fresh()->matchLabel())
            ->where(
                'fixtures',
                fn ($items) => collect($items)->every(
                    fn ($fixture) => (int) $fixture['id'] !== (int) $fixtureB->id
                )
            ));
});

it('allows a super admin across all seasons', function () {
    [
        'fixtureA' => $fixtureA,
        'fixtureB' => $fixtureB,
        'inningsA' => $inningsA,
        'inningsB' => $inningsB,
    ] = createScopedSeasons();

    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get(route('fixtures.match', $fixtureA))->assertOk();
    $this->actingAs($admin)->get(route('fixtures.match', $fixtureB))->assertOk();
    $this->actingAs($admin)->get(route('scoring.show', $inningsA))->assertOk();
    $this->actingAs($admin)->get(route('scoring.show', $inningsB))->assertOk();
    $this->actingAs($admin)->get(route('fixtures.scorecard', $fixtureB))->assertOk();
    $this->actingAs($admin)->get(route('fixtures.index', ['season' => 'all']))->assertOk();
});

it('forbids a season manager from mutating scoring in an unassigned season', function () {
    [
        'seasonA' => $seasonA,
        'inningsB' => $inningsB,
        'team' => $team,
    ] = createScopedSeasons();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($seasonA);

    $player = Player::factory()->for($team)->create();
    $otherPlayer = Player::factory()->for($team)->create();

    $this->actingAs($manager)
        ->post(route('scoring.record', $inningsB), [
            'striker_id' => $player->id,
            'runs' => 1,
            'is_out' => false,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('scoring.undo', $inningsB))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('scoring.complete', $inningsB))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('scoring.blocks.store', $inningsB), [
            'block_number' => 1,
            'player_a_id' => $player->id,
            'player_b_id' => $otherPlayer->id,
        ])
        ->assertForbidden();
});

it('scopes dashboard and stats to a season managers assigned seasons only', function () {
    [
        'seasonA' => $seasonA,
        'seasonB' => $seasonB,
    ] = createScopedSeasons();

    $manager = User::factory()->seasonManager()->create();
    $manager->managedSeasons()->attach($seasonA);

    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('selectedSeasonId', $seasonA->id)
            ->where('season.id', $seasonA->id)
            ->has('seasons', 1)
            ->where('seasons.0.id', $seasonA->id));

    $this->actingAs($manager)
        ->get(route('stats.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('stats/index')
            ->where('selectedSeasonId', $seasonA->id)
            ->has('seasons', 1));

    $this->actingAs($manager)
        ->get(route('stats.index', ['season' => $seasonB->id]))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('dashboard', ['season' => $seasonB->id]))
        ->assertForbidden();
});
