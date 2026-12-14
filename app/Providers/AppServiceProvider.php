<?php

namespace App\Providers;

use App\Models\Season;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
    }

    /**
     * Register role-based authorization gates.
     */
    protected function configureGates(): void
    {
        Gate::define('manage-seasons', fn (?User $user): bool => $user?->isSuperAdmin() ?? false);

        Gate::define('reopen-innings', fn (?User $user): bool => $user?->isSuperAdmin() ?? false);

        Gate::define('access-season', function (?User $user, Season $season): bool {
            if ($user === null) {
                return false;
            }

            if ($user->isSuperAdmin()) {
                return true;
            }

            // season_user pivot lands in Stage 2; deny season_manager until then.
            return false;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
