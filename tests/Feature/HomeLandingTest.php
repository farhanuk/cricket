<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

it('redirects guests to the password gate when the public password is required', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $this->get(route('home'))
        ->assertRedirect(route('public.enter'));
});

it('lets signed-in users open home without the public password gate', function () {
    Config::set('public.require_password', true);
    Config::set('public.password', 'team-password');

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('public/home')
            ->has('auth.user')
            ->where('auth.user.id', $user->id));
});

it('does not register dashboard or stats routes', function () {
    expect(Route::has('dashboard'))->toBeFalse()
        ->and(Route::has('stats.index'))->toBeFalse();

    $user = User::factory()->superAdmin()->create();

    $this->actingAs($user)->get('/dashboard')->assertNotFound();
    $this->actingAs($user)->get('/stats')->assertNotFound();
});

it('redirects login to home', function () {
    $user = User::factory()->superAdmin()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('home', absolute: false));
});
