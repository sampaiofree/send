<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private static bool $migratedTestDatabase = false;

    protected function setUpTraits()
    {
        // Validate the actual connection before any migrations or test
        // transaction. Never run destructive checks on another database.
        $connection = DB::connection();

        if (! app()->environment('testing') || $connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'send_test'
            || $connection->getConfig('username') !== 'send_test') {
            throw new RuntimeException('Integration tests require the dedicated send_test MySQL connection.');
        }

        $server = $connection->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, CURRENT_USER() AS username');

        if ($server->database_name !== 'send_test' || ! str_starts_with($server->version, '8.4.')
            || ! str_starts_with($server->username, 'send_test@')) {
            throw new RuntimeException('Unexpected integration test database or account.');
        }

        if (! self::$migratedTestDatabase) {
            // Apply pending migrations only. Ordinary fixture transactions are rolled back;
            // cross-process concurrency tests own their committed fictitious tenant.
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException('Test migrations failed: '.Artisan::output());
            }

            self::$migratedTestDatabase = true;
        }

        return parent::setUpTraits();
    }
}
