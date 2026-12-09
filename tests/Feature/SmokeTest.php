<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_dapat_diakses(): void
    {
        $this->withoutVite();

        // Admin memegang statistik.lihat, jadi berandanya dashboard.
        $this->actingAs(User::factory()->admin()->create())->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }
}
