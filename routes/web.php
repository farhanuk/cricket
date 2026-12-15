<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FixtureController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ScoringController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamPlayerController;
use Illuminate\Support\Facades\Route;

Route::get('enter', [PublicController::class, 'enter'])->name('public.enter');
Route::post('enter', [PublicController::class, 'unlock'])
    ->middleware('throttle:5,1')
    ->name('public.enter.store');

Route::middleware('public_gate')->group(function () {
    Route::get('/', [PublicController::class, 'index'])->name('home');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::put('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');
    Route::get('teams/{team}/players', [TeamPlayerController::class, 'index'])->name('teams.players.index');
    Route::post('teams/{team}/players', [TeamPlayerController::class, 'store'])->name('teams.players.store');
    Route::put('teams/{team}/players/{player}', [TeamPlayerController::class, 'update'])->name('teams.players.update');
    Route::delete('teams/{team}/players/{player}', [TeamPlayerController::class, 'destroy'])->name('teams.players.destroy');
    Route::get('players', [PlayerController::class, 'index'])->name('players.index');
    Route::post('players', [PlayerController::class, 'store'])->name('players.store');
    Route::put('players/{player}', [PlayerController::class, 'update'])->name('players.update');
    Route::delete('players/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');
    Route::get('fixtures', [FixtureController::class, 'index'])->name('fixtures.index');
    Route::get('fixtures/create', [FixtureController::class, 'create'])->name('fixtures.create');
    Route::post('fixtures', [FixtureController::class, 'store'])->name('fixtures.store');
    Route::get('fixtures/{fixture}/edit', [FixtureController::class, 'edit'])->name('fixtures.edit');
    Route::put('fixtures/{fixture}', [FixtureController::class, 'update'])->name('fixtures.update');
    Route::delete('fixtures/{fixture}', [FixtureController::class, 'destroy'])->name('fixtures.destroy');
    Route::get('fixtures/{fixture}/selection', [FixtureController::class, 'selection'])->name('fixtures.selection');
    Route::post('fixtures/{fixture}/selection', [FixtureController::class, 'storeSelection'])->name('fixtures.selection.store');
    Route::get('fixtures/{fixture}/pairs', [FixtureController::class, 'pairs'])->name('fixtures.pairs');
    Route::post('fixtures/{fixture}/pairs', [FixtureController::class, 'storePairs'])->name('fixtures.pairs.store');
    Route::get('fixtures/{fixture}/match', [MatchController::class, 'show'])->name('fixtures.match');
    Route::get('fixtures/{fixture}/scorecard', [MatchController::class, 'scorecard'])->name('fixtures.scorecard');
    Route::get('stats', [StatsController::class, 'index'])->name('stats.index');
    Route::post('fixtures/{fixture}/score', [ScoringController::class, 'start'])->name('scoring.start');
    Route::get('innings/{innings}/score', [ScoringController::class, 'show'])->name('scoring.show');
    Route::post('innings/{innings}/blocks', [ScoringController::class, 'storeBlock'])->name('scoring.blocks.store');
    Route::post('innings/{innings}/deliveries', [ScoringController::class, 'record'])->name('scoring.record');
    Route::post('innings/{innings}/undo', [ScoringController::class, 'undo'])->name('scoring.undo');
    Route::post('innings/{innings}/complete', [ScoringController::class, 'complete'])->name('scoring.complete');
    Route::post('innings/{innings}/reopen', [ScoringController::class, 'reopen'])->name('scoring.reopen');

    Route::middleware('super_admin')->group(function () {
        Route::get('seasons', [SeasonController::class, 'index'])->name('seasons.index');
        Route::post('seasons', [SeasonController::class, 'store'])->name('seasons.store');
        Route::put('seasons/{season}', [SeasonController::class, 'update'])->name('seasons.update');
        Route::delete('seasons/{season}', [SeasonController::class, 'destroy'])->name('seasons.destroy');

        Route::prefix('admin')->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('admin.users.index');
            Route::post('users', [UserController::class, 'store'])->name('admin.users.store');
            Route::put('users/{user}', [UserController::class, 'update'])->name('admin.users.update');
            Route::post('users/{user}/assign', [UserController::class, 'assign'])->name('admin.users.assign');
            Route::delete('users/{user}/seasons/{season}', [UserController::class, 'unassign'])->name('admin.users.unassign');
        });
    });
});

require __DIR__.'/settings.php';
