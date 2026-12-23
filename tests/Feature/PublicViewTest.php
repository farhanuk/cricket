<?php

use App\Http\Middleware\EnsurePublicViewAccess;
use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Player;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Services\ScoringService;
use App\Services\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function unlockPublicView(): void
{
    session([EnsurePublicViewAccess::SESSION_KEY => true]);
}

function createPublicCompletedFixture(
    Season $season,
    Team $team,
    int $homeTotal,
    int $awayTotal,
    bool $withoutAway = false,
): Fixture {
    $away = Team::factory()->create(['name' => 'Rivals CC']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $team->id,
        'away_team_id' => $withoutAway ? null : $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);

    if ($withoutAway) {
        return $fixture;
    }

    $scoring = app(ScoringService::class);
    $fixture->update([
        'first_innings_team_id' => $team->id,
    ]);

    $ourInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    $oppInnings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $away->id,
        'sequence' => 2,
    ]);

    $scoring->record($ourInnings, ['striker_id' => null, 'runs' => $homeTotal]);
    $scoring->record($oppInnings, ['bowler_id' => null, 'runs' => $awayTotal]);
    $ourInnings->update(['completed_at' => now()]);
    $oppInnings->update(['completed_at' => now()]);

    return $fixture;
}

it('requires the shared password when the public gate is enabled', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $this->get(route('home'))
        ->assertRedirect(route('public.enter'));

    $this->from(route('public.enter'))
        ->post(route('public.enter.store'), ['password' => 'wrong'])
        ->assertRedirect(route('public.enter'))
        ->assertSessionHasErrors('password');

    $this->from(route('public.enter'))
        ->post(route('public.enter.store'), ['password' => 'team-password'])
        ->assertRedirect(route('home'))
        ->assertSessionHas(EnsurePublicViewAccess::SESSION_KEY, true);

    $this->withSession([EnsurePublicViewAccess::SESSION_KEY => true])
        ->get(route('home'))
        ->assertOk();
});

it('is open when the public password gate is disabled', function () {
    Config::set('public.require_password', false);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/home'));
});

it('exposes player stats without user emails or accounts in public props', function () {
    Config::set('public.require_password', true);
    unlockPublicView();

    $team = Team::factory()->create(['name' => 'Drive to Survive']);
    $season = Season::factory()->for($team)->create(['name' => 'Public Season']);
    $player = Player::factory()->for($team)->create(['name' => 'Alex Batter']);

    $fixture = Fixture::factory()->for($season)->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);
    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($innings, [
        'striker_id' => $player->id,
        'runs' => 12,
    ]);

    User::factory()->superAdmin()->create([
        'email' => 'secret-admin@example.com',
    ]);

    $this->withSession([EnsurePublicViewAccess::SESSION_KEY => true])
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/home')
            ->where('auth.user', null)
            ->has('batting')
            ->where('batting.0.player', 'Alex Batter')
            ->where('batting.0.innings', 1)
            ->missing('batting.0.email')
            ->missing('users')
            ->missing('managers'));
});

it('exposes batting inns and bowling runs and inns on the stats page', function () {
    Config::set('public.require_password', false);

    $home = Team::factory()->create();
    $away = Team::factory()->create();
    $season = Season::factory()->for($home)->create();
    $batter = Player::factory()->for($home)->create(['name' => 'Alex Batter']);
    $bowler = Player::factory()->for($away)->create(['name' => 'Casey Bowler']);

    $fixture = Fixture::factory()->for($season)->create([
        'home_team_id' => $home->id,
        'away_team_id' => $away->id,
        'overs' => 12,
        'balls_per_over' => 6,
    ]);
    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $home->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($innings, [
        'striker_id' => $batter->id,
        'bowler_id' => $bowler->id,
        'runs' => 12,
    ]);

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('batting.0.player', 'Alex Batter')
            ->where('batting.0.innings', 1)
            ->missing('batting.0.matches')
            ->where('bowling.0.player', 'Casey Bowler')
            ->where('bowling.0.innings', 1)
            ->where('bowling.0.runs', 12)
            ->missing('bowling.0.matches'));
});

it('excludes fixtures without an away team from public standings', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create(['name' => 'Home Club']);
    $season = Season::factory()->for($team)->create();

    createPublicCompletedFixture($season, $team, 120, 100, withoutAway: false);
    createPublicCompletedFixture($season, $team, 150, 50, withoutAway: true);

    expect(app(StatsService::class)->standings($season))->toBe([
        [
            'team' => 'Home Club',
            'played' => 1,
            'won' => 1,
            'lost' => 0,
            'tied' => 0,
            'points' => 2,
        ],
        [
            'team' => 'Rivals CC',
            'played' => 1,
            'won' => 0,
            'lost' => 1,
            'tied' => 0,
            'points' => 0,
        ],
    ]);

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('standings.0.played', 1)
            ->where('standings.0.won', 1)
            ->where('standings.0.points', 2));
});

it('narrows public leaderboards when a season filter is applied', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create();
    $seasonA = Season::factory()->for($team)->create(['name' => 'Season A']);
    $seasonB = Season::factory()->for($team)->create(['name' => 'Season B']);

    $playerA = Player::factory()->for($team)->create(['name' => 'Only A']);
    $playerB = Player::factory()->for($team)->create(['name' => 'Only B']);

    $fixtureA = Fixture::factory()->for($seasonA)->create(['overs' => 12, 'balls_per_over' => 6]);
    $inningsA = Innings::factory()->for($fixtureA)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($inningsA, ['striker_id' => $playerA->id, 'runs' => 20]);

    $fixtureB = Fixture::factory()->for($seasonB)->create(['overs' => 12, 'balls_per_over' => 6]);
    $inningsB = Innings::factory()->for($fixtureB)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($inningsB, ['striker_id' => $playerB->id, 'runs' => 30]);

    $this->get(route('home', ['season' => $seasonA->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedSeasonId', $seasonA->id)
            ->has('batting', 1)
            ->where('batting.0.player', 'Only A'));

    $this->get(route('home', ['season' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedSeasonId', null)
            ->has('batting', 2));
});

it('narrows public leaderboards when a team filter is applied', function () {
    Config::set('public.require_password', false);

    $teamA = Team::factory()->create(['name' => 'Alpha']);
    $teamB = Team::factory()->create(['name' => 'Bravo']);
    $seasonA = Season::factory()->for($teamA)->create();
    $seasonB = Season::factory()->for($teamB)->create();

    $playerA = Player::factory()->for($teamA)->create(['name' => 'Alpha Bat']);
    $playerB = Player::factory()->for($teamB)->create(['name' => 'Bravo Bat']);

    $fixtureA = Fixture::factory()->for($seasonA)->create(['overs' => 12, 'balls_per_over' => 6]);
    $inningsA = Innings::factory()->for($fixtureA)->create([
        'batting_team_id' => $teamA->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($inningsA, ['striker_id' => $playerA->id, 'runs' => 20]);

    $fixtureB = Fixture::factory()->for($seasonB)->create(['overs' => 12, 'balls_per_over' => 6]);
    $inningsB = Innings::factory()->for($fixtureB)->create([
        'batting_team_id' => $teamB->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($inningsB, ['striker_id' => $playerB->id, 'runs' => 30]);

    $this->get(route('home', ['team' => $teamA->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedTeamId', $teamA->id)
            ->has('batting', 1)
            ->where('batting.0.player', 'Alpha Bat')
            ->has('teams', 2)
            ->has('standings', 0));
});

it('requires the shared password for the public scorecard when the gate is enabled', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $team = Team::factory()->create(['name' => 'Gate Club']);
    $season = Season::factory()->for($team)->create();
    $fixture = createPublicCompletedFixture($season, $team, 100, 90);

    $this->get(route('public.scorecard', $fixture))
        ->assertRedirect(route('public.enter'));

    $this->withSession([EnsurePublicViewAccess::SESSION_KEY => true])
        ->get(route('public.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/scorecard'));
});

it('redirects back to the intended public page after a correct password', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $team = Team::factory()->create(['name' => 'Intended Club']);
    $season = Season::factory()->for($team)->create();
    $fixture = createPublicCompletedFixture($season, $team, 100, 90);
    $scorecard = route('public.scorecard', $fixture);

    $this->get($scorecard)
        ->assertRedirect(route('public.enter'))
        ->assertSessionHas('url.intended', $scorecard);

    $this->post(route('public.enter.store'), ['password' => 'team-password'])
        ->assertRedirect($scorecard)
        ->assertSessionHas(EnsurePublicViewAccess::SESSION_KEY, true);
});

it('falls back to home after the password when the intended url is off-origin', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $this->withSession(['url.intended' => 'https://evil.example/phish'])
        ->post(route('public.enter.store'), ['password' => 'team-password'])
        ->assertRedirect(route('home'));
});

it('exposes public scorecard figures without user emails, accounts, or admin-only props', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create(['name' => 'Drive to Survive']);
    $season = Season::factory()->for($team)->create();
    $player = Player::factory()->for($team)->create(['name' => 'Alex Batter']);

    $fixture = Fixture::factory()->for($season)->create([
        'overs' => 12,
        'balls_per_over' => 6,
    ]);
    $innings = Innings::factory()->for($fixture)->create([
        'batting_team_id' => $team->id,
        'sequence' => 1,
    ]);
    app(ScoringService::class)->record($innings, [
        'striker_id' => $player->id,
        'runs' => 12,
    ]);

    User::factory()->superAdmin()->create([
        'email' => 'secret-admin@example.com',
    ]);

    $this->get(route('public.scorecard', $fixture))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/scorecard')
            ->where('auth.user', null)
            ->where('fixture.match_label', $fixture->fresh()->matchLabel())
            ->has('innings', 1)
            ->where('innings.0.batting.0.player', 'Alex Batter')
            ->missing('innings.0.batting.0.email')
            ->missing('users')
            ->missing('managers')
            ->missing('canDelete')
            ->missing('canScore'));
});

it('lists scored matches on the public home page and links to their scorecards', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create(['name' => 'List Club']);
    $season = Season::factory()->for($team)->create();
    $fixture = createPublicCompletedFixture($season, $team, 120, 100);

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/home')
            ->has('matches', 1)
            ->where('matches.0.id', $fixture->id)
            ->where('matches.0.matchup', $fixture->fresh()->matchLabel())
            ->where('matches.0.result', 'List Club won by 20 · 120–100')
            ->has('matches.0.scorecard_path')
            ->missing('matches.0.line'));

    $scorecardPath = route('public.scorecard', $fixture);

    $this->get($scorecardPath)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/scorecard')
            ->where('fixture.id', $fixture->id));
});

it('lists only the latest 10 scored matches on the public home page', function () {
    Config::set('public.require_password', false);

    $team = Team::factory()->create(['name' => 'Home Club']);
    $season = Season::factory()->for($team)->create();

    $fixtures = collect(range(1, 12))->map(function (int $day) use ($season, $team) {
        $fixture = createPublicCompletedFixture($season, $team, 80 + $day, 70);
        $fixture->update(['played_at' => sprintf('2026-12-%02d 12:00:00', $day)]);

        return $fixture->fresh();
    });

    $latest = $fixtures->sortByDesc('played_at')->values();

    $this->get(route('home', ['season' => $season->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/home')
            ->has('matches', 10)
            ->where('matches.0.id', $latest[0]->id)
            ->where('matches.0.date', '12 Dec 2026')
            ->where('matches.9.id', $latest[9]->id)
            ->where('matches.9.date', '3 Dec 2026')
            ->missing('matches.10'));
});
