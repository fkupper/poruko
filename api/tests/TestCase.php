<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\PermissionsSeeder::class);
    }

    /**
     * Send the next requests the way the Poruko web app does, so Sanctum treats them as
     * first-party (session cookie) requests.
     */
    protected function fromWebApp(): static
    {
        // The browser sends the XSRF-TOKEN cookie back as a header; tests skip that round trip.
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
        ]);

        return $this->withHeader('Origin', 'http://localhost');
    }
}
