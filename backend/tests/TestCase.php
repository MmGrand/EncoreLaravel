<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $database = getenv('TEST_DB_DATABASE');
        if (! is_string($database) || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*_test$/', $database)) {
            throw new RuntimeException('Set TEST_DB_DATABASE to a dedicated PostgreSQL database ending in _test.');
        }

        foreach ([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => $database,
            'DB_URL' => '',
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        $app = parent::createApplication();
        $connection = $app['db']->connection();
        $actual = $connection->selectOne('SELECT current_database() AS name');
        if (! $app->environment('testing') || $connection->getDriverName() !== 'pgsql' || $actual->name !== $database) {
            throw new RuntimeException('Refusing to run tests outside the configured PostgreSQL test database.');
        }

        return $app;
    }
}
