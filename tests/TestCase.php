<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $configuration = $app['config'];
        $driver = $configuration->get('database.default');
        $database = $configuration->get("database.connections.$driver.database");
        if (! (($driver === 'pgsql' && str_ends_with((string) $database, '_test')) || ($driver === 'sqlite' && $database === ':memory:'))) {
            throw new RuntimeException('Usa una base PostgreSQL terminada en _test o SQLite en memoria.');
        }

        return $app;
    }
}
