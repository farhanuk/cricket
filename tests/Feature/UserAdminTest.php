<?php

use App\Models\Season;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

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

it('allows a super admin to set a user password', function () {
    $admin = User::factory()->superAdmin()->create();
    $user = User::factory()->seasonManager()->create();

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->put(route('admin.users.password', $user), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect(route('admin.users.index'));

    $user->refresh();

    expect(Hash::check('new-password', $user->password))->toBeTrue()
        ->and($user->password)->not->toBe('new-password');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'new-password',
    ])->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('rejects a too-short or unconfirmed password reset', function () {
    $admin = User::factory()->superAdmin()->create();
    $user = User::factory()->seasonManager()->create();
    $originalHash = $user->password;

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->put(route('admin.users.password', $user), [
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasErrors('password');

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->put(route('admin.users.password', $user), [
            'password' => 'new-password',
            'password_confirmation' => 'mismatch-password',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasErrors('password');

    expect($user->fresh()->password)->toBe($originalHash);
});

it('forbids a season manager from resetting a user password', function () {
    $manager = User::factory()->seasonManager()->create();
    $user = User::factory()->seasonManager()->create();
    $originalHash = $user->password;

    $this->actingAs($manager)
        ->put(route('admin.users.password', $user), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertForbidden();

    expect($user->fresh()->password)->toBe($originalHash);
});

it('allows a super admin to update a season manager seasons from edit', function () {
    $admin = User::factory()->superAdmin()->create();
    $manager = User::factory()->seasonManager()->create();
    $first = Season::factory()->create();
    $second = Season::factory()->create();

    $manager->managedSeasons()->attach($first);

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->put(route('admin.users.update', $manager), [
            'name' => $manager->name,
            'role' => User::ROLE_SEASON_MANAGER,
            'season_ids' => [$second->id],
        ])
        ->assertRedirect(route('admin.users.index'));

    expect($manager->fresh()->managedSeasons()->pluck('id')->all())->toBe([$second->id]);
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
