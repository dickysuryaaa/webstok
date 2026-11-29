<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_guest_melihat_portal_di_halaman_utama(): void
    {
        $response = $this->get('/');

        $response->assertOk();
    }
}
