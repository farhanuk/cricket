<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\Innings;
use App\Models\Season;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SeasonAccess
{
    /**
     * Deny unless the user may access the season via the access-season gate.
     */
    public static function authorize(?User $user, Season $season): void
    {
        if ($user === null || Gate::forUser($user)->denies('access-season', $season)) {
            abort(403);
        }
    }

    /**
     * Authorize access to a fixture's season.
     */
    public static function authorizeFixture(?User $user, Fixture $fixture): void
    {
        $fixture->loadMissing('season');

        if ($fixture->season === null) {
            abort(404);
        }

        self::authorize($user, $fixture->season);
    }

    /**
     * Authorize access to an innings via its fixture season.
     */
    public static function authorizeInnings(?User $user, Innings $innings): void
    {
        $innings->loadMissing('fixture.season');

        if ($innings->fixture === null) {
            abort(404);
        }

        self::authorizeFixture($user, $innings->fixture);
    }

    /**
     * Season managers are view-only on locked (completed) innings; super admins may still mutate.
     */
    public static function authorizeUnlockedMutation(?User $user, Innings $innings): void
    {
        if ($innings->completed_at === null) {
            return;
        }

        if ($user === null || ! $user->isSuperAdmin()) {
            abort(403);
        }
    }

    /**
     * Seasons the user may access, newest first.
     *
     * @return Builder<Season>
     */
    public static function seasonsQuery(User $user): Builder
    {
        $query = Season::query()->orderByDesc('id');

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereHas(
            'managers',
            fn (Builder $builder) => $builder->where('users.id', $user->id),
        );
    }

    /**
     * @return Collection<int, Season>
     */
    public static function seasonsFor(User $user): Collection
    {
        return self::seasonsQuery($user)->get(['id', 'name', 'team_id']);
    }

    /**
     * Season IDs the user may access. Null means unrestricted (super admin).
     *
     * @return list<int>|null
     */
    public static function accessibleSeasonIds(User $user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        return self::seasonsQuery($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Apply accessible-season scoping to a fixture query.
     *
     * @param  Builder<Fixture>  $query
     * @return Builder<Fixture>
     */
    public static function constrainFixtures(Builder $query, User $user): Builder
    {
        $seasonIds = self::accessibleSeasonIds($user);

        if ($seasonIds === null) {
            return $query;
        }

        if ($seasonIds === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereIn('season_id', $seasonIds);
    }

    /**
     * Resolve list filter for fixtures: season id, or null for "all accessible".
     *
     * Super admin defaults to the most recent season (null only when ?season=all).
     * Season managers default to all their assigned seasons when they have several.
     *
     * @param  Collection<int, Season>  $seasons
     */
    public static function resolveFixtureSeasonFilter(Request $request, User $user, Collection $seasons): ?int
    {
        $param = $request->query('season');

        if ($param === 'all') {
            return null;
        }

        if (filled($param) && ctype_digit((string) $param)) {
            $seasonId = (int) $param;

            if ($seasons->contains('id', $seasonId)) {
                return $seasonId;
            }
        }

        if ($user->isSuperAdmin()) {
            return $seasons->first()?->id;
        }

        if ($seasons->count() === 1) {
            return $seasons->first()->id;
        }

        // Multiple assigned seasons: show all by default.
        return null;
    }

    /**
     * Resolve a single season for dashboard/stats views.
     *
     * @param  Collection<int, Season>  $seasons
     */
    public static function resolveSelectedSeason(Request $request, Collection $seasons): ?Season
    {
        if ($seasons->isEmpty()) {
            return null;
        }

        $param = $request->query('season');

        if (filled($param) && ctype_digit((string) $param)) {
            $season = $seasons->firstWhere('id', (int) $param);

            if ($season !== null) {
                return $season;
            }

            abort(403);
        }

        return $seasons->first();
    }
}
