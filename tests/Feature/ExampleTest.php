<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePublicViewAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response()
    {
        Config::set('public.require_password', true);

        $response = $this->withSession([
            EnsurePublicViewAccess::SESSION_KEY => true,
        ])->get(route('home'));

        $response->assertOk();
    }
}
