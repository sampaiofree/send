<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseEnvironmentTest extends TestCase
{
    public function test_integration_tests_use_mysql_84_in_the_dedicated_test_database(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', DB::connection()->getDriverName());

        $server = DB::selectOne('SELECT VERSION() AS version, DATABASE() AS database_name, @@default_storage_engine AS storage_engine');

        $this->assertMatchesRegularExpression('/^8\.4\./', $server->version);
        $this->assertSame('send_test', $server->database_name);
        $this->assertSame('InnoDB', $server->storage_engine);
    }
}
