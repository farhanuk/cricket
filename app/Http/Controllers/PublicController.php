<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsurePublicViewAccess;
use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use App\Services\ScoringService;
use App\Services\StatsService;
use App\Support\MatchScorecardPresenter;
use App\Support\SeasonAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PublicController extends Controller
{
    /**
     * Public standings and leaderboards (read-only).
     */
    public function index(Request $request, StatsService $statsService, ScoringService $scoringService): Response
    {
        [$seasons, $teams, $season, $team] = $this->publicFilterContext($request);

        $batting = collect($statsService->battingLeaderboard($season, $team?->id))
            ->map(fn (array $row) => [
                'player' => $row['player'],
                'runs' => $row['runs'],
                'innings' => $row['innings'],
                'strike_rate' => $row['strike_rate'],
                'best' => $row['best'],
            ])
            ->values()
            ->all();

        $bowling = collect($statsService->bowlingLeaderboard($season, $team?->id))
            ->map(fn (array $row) => [
                'player' => $row['player'],
                'wickets' => $row['wickets'],
                'overs' => $row['overs'],
                'economy' => $row['economy'],
            ])
            ->values()
            ->all();

        return Inertia::render('public/home', [
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'teams' => $teams->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $season?->id,
            'selectedTeamId' => $team?->id,
            'standings' => $statsService->standings($season),
            'batting' => $batting,
            'bowling' => $bowling,
            'matches' => $this->publicMatches($season, $team, $scoringService),
        ]);
    }

    /**
     * Public read-only match scorecard.
     */
    public function scorecard(
        Request $request,
        Fixture $fixture,
        ScoringService $scoringService,
        StatsService $statsService,
    ): Response {
        [$seasons, $teams, $season, $team] = $this->publicFilterContext($request);

        return Inertia::render('public/scorecard', [
            ...MatchScorecardPresenter::forFixture($fixture, $scoringService, $statsService),
            'seasons' => $seasons->map->only(['id', 'name'])->values(),
            'teams' => $teams->map->only(['id', 'name'])->values(),
            'selectedSeasonId' => $season?->id,
            'selectedTeamId' => $team?->id,
            'backUrl' => $this->publicHomeUrl($season, $team),
        ]);
    }

    /**
     * Shared-password entry form.
     */
    public function enter(): Response|RedirectResponse
    {
        if (! config('public.require_password')) {
            return redirect()->route('home');
        }

        if (session(EnsurePublicViewAccess::SESSION_KEY) === true) {
            return redirect()->route('home');
        }

        return Inertia::render('public/enter');
    }

    /**
     * Validate the shared public-view password.
     */
    public function unlock(Request $request): RedirectResponse
    {
        if (! config('public.require_password')) {
            return redirect()->route('home');
        }

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $expected = (string) config('public.password');

        if ($expected === '' || ! hash_equals($expected, $validated['password'])) {
            return back()->withErrors([
                'password' => __('That password is incorrect.'),
            ]);
        }

        $request->session()->put(EnsurePublicViewAccess::SESSION_KEY, true);

        return redirect()->route('home');
    }

    /**
     * @return array{0: Collection<int, Season>, 1: Collection<int, Team>, 2: ?Season, 3: ?Team}
     */
    protected function publicFilterContext(Request $request): array
    {
        $teams = Team::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $team = $this->resolveTeam($request, $teams);

        $user = $request->user();

        if ($user !== null) {
            $seasons = SeasonAccess::seasonsFor($user);

            $season = $user->isSuperAdmin()
                ? $this->resolveSeason($request, $seasons)
                : SeasonAccess::resolveSelectedSeason($request, $seasons);

            return [$seasons, $teams, $season, $team];
        }

        $seasons = Season::query()
            ->orderByDesc('id')
            ->get(['id', 'name', 'team_id']);

        $season = $this->resolveSeason($request, $seasons);

        return [$seasons, $teams, $season, $team];
    }

    /**
     * @return list<array{id: int, match_label: string, played_at: string|null, detail: string, scorecard_path: string}>
     */
    protected function publicMatches(?Season $season, ?Team $team, ScoringService $scoringService): array
    {
        $query = Fixture::query()
            ->with(['homeTeam:id,name', 'awayTeam:id,name', 'innings'])
            ->whereHas('innings')
            ->orderByRaw('played_at IS NULL, played_at DESC')
            ->orderByDesc('id');

        if ($season !== null) {
            $query->where('season_id', $season->id);
        }

        if ($team !== null) {
            $query->where(function ($builder) use ($team) {
                $builder->where('home_team_id', $team->id)
                    ->orWhere('away_team_id', $team->id);
            });
        }

        return $query
            ->limit(50)
            ->get()
            ->map(function (Fixture $fixture) use ($scoringService) {
                $fixture->loadMissing(['homeTeam', 'awayTeam']);

                return [
                    'id' => $fixture->id,
                    'line' => $this->publicMatchLine($fixture, $scoringService),
                    'scorecard_path' => route('public.scorecard', $fixture),
                ];
            })
            ->values()
            ->all();
    }

    protected function publicMatchLine(Fixture $fixture, ScoringService $scoringService): string
    {
        $label = $fixture->matchLabel();
        $date = $fixture->played_at !== null
            ? $fixture->played_at->format('j M Y')
            : '—';

        $matchComplete = $fixture->innings->count() === 2
            && $fixture->innings->every(fn ($innings) => $innings->completed_at !== null);

        if ($matchComplete) {
            try {
                $result = $scoringService->result($fixture);

                if ($result['status'] === 'tie') {
                    $outcome = "Tied · {$result['home_total']}–{$result['away_total']}";
                } else {
                    $outcome = "{$result['winner_name']} won by {$result['margin']} · {$result['home_total']}–{$result['away_total']}";
                }

                return "{$label} · {$date} · {$outcome}";
            } catch (RuntimeException) {
                // Fall through to in-progress summary.
            }
        }

        $parts = $fixture->innings
            ->sortBy('sequence')
            ->map(function ($innings) use ($scoringService) {
                $state = $scoringService->state($innings);

                return "{$state['total_runs']}/{$state['wickets']}";
            })
            ->values()
            ->all();

        $score = $parts !== [] ? implode(' – ', $parts) : 'In progress';

        return "{$label} · {$date} · {$score}";
    }

    protected function publicHomeUrl(?Season $season, ?Team $team): string
    {
        $query = [];

        if ($season !== null) {
            $query['season'] = (string) $season->id;
        } else {
            $query['season'] = 'all';
        }

        if ($team !== null) {
            $query['team'] = (string) $team->id;
        } else {
            $query['team'] = 'all';
        }

        return route('home', $query);
    }

    /**
     * @param  Collection<int, Season>  $seasons
     */
    protected function resolveSeason(Request $request, $seasons): ?Season
    {
        $param = $request->query('season');

        if ($param === null || $param === '' || $param === 'all') {
            return null;
        }

        if (! ctype_digit((string) $param)) {
            return null;
        }

        return $seasons->firstWhere('id', (int) $param);
    }

    /**
     * @param  Collection<int, Team>  $teams
     */
    protected function resolveTeam(Request $request, $teams): ?Team
    {
        $param = $request->query('team');

        if ($param === null || $param === '' || $param === 'all') {
            return null;
        }

        if (! ctype_digit((string) $param)) {
            return null;
        }

        return $teams->firstWhere('id', (int) $param);
    }
}
