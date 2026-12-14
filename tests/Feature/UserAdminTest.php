<?php

use App\Models\Season;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('allows a super admin to create a season manager and assign a season', function () {
    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Umpire One',
            'email' => 'umpire@example.com',
            'password' => 'password123',
            'role' => User::ROLE_SEASON_MANAGER,
            'season_ids' => [$season->id],
        ])
        ->assertRedirect(route('admin.users.index'));

    $manager = User::query()->where('email', 'umpire@example.com')->first();

    expect($manager)->not->toBeNull()
        ->and($manager->role)->toBe(User::ROLE_SEASON_MANAGER)
        ->and($manager->managesSeason($season))->toBeTrue();

    expect(DB::table('season_user')->where([
        'user_id' => $manager->id,
        'season_id' => $season->id,
    ])->exists())->toBeTrue();
});

it('evaluates access-season by season assignment', function () {
    $admin = User::factory()->superAdmin()->create();
    $manager = User::factory()->seasonManager()->create();
    $assigned = Season::factory()->create();
    $unassigned = Season::factory()->create();

    $manager->managedSeasons()->attach($assigned);

    expect(Gate::forUser($manager)->allows('access-season', $assigned))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('access-season', $unassigned))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('access-season', $assigned))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('access-season', $unassigned))->toBeTrue();
});

it('blocks non-super-admins from user admin routes', function () {
    $manager = User::factory()->seasonManager()->create();
    $season = Season::factory()->create();

    $this->actingAs($manager)
        ->get(route('admin.users.index'))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('admin.users.store'), [
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
            'password' => 'password123',
            'role' => User::ROLE_SEASON_MANAGER,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('admin.users.assign', $manager), [
            'season_id' => $season->id,
        ])
        ->assertForbidden();
});

it('does not allow demoting the last super admin', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'role' => User::ROLE_SEASON_MANAGER,
            'season_ids' => [],
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasErrors('role');

    expect($admin->fresh()->role)->toBe(User::ROLE_SUPER_ADMIN);
});
