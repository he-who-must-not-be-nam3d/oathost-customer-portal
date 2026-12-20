<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        // Runs before RefreshDatabase, so tests can never wipe a real database.
        $database = config('database.connections.pgsql.database');

        if (! str_ends_with((string) $database, '_test')) {
            throw new RuntimeException('Tests require a database ending in "_test". Run `php artisan config:clear`.');
        }

        return parent::setUpTraits();
    }
}
