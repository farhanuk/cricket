<?php

use App\Models\Season;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('makes the seeded user a super admin', function () {
    $this->seed();

    $user = User::query()->where('email', 'test@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->role)->toBe(User::ROLE_SUPER_ADMIN)
        ->and($user->isSuperAdmin())->toBeTrue()
        ->and($user->isSeasonManager())->toBeFalse();
});

it('denies season managers the role gates', function () {
    $manager = User::factory()->seasonManager()->create();
    $season = Season::factory()->create();

    expect(Gate::forUser($manager)->allows('manage-seasons'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('reopen-innings'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('access-season', $season))->toBeFalse();
});

it('allows super admins the role gates', function () {
    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->create();

    expect(Gate::forUser($admin)->allows('manage-seasons'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('reopen-innings'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('access-season', $season))->toBeTrue();
});
