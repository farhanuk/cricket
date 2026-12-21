<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_use_the_public_home_with_gate_disabled(): void
    {
        config(['public.require_password' => false]);

        $this->get(route('home'))
            ->assertOk();
    }

    public function test_authenticated_users_land_on_home(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('public/home'));
    }
}
