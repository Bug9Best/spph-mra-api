<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * Feature tests refresh (drop and rebuild) the database. They must never reach the hospital's shared `mra`
     * database, so anything but in-memory SQLite stops the run before RefreshDatabase gets the application.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $default = $app['config']->get('database.default');
        if ($default !== 'sqlite' || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException("Tests must run on in-memory SQLite (see phpunit.xml); refusing to use [{$default}].");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }
}
