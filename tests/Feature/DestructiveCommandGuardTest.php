<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DestructiveCommandGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        DB::prohibitDestructiveCommands(false);

        parent::tearDown();
    }

    public function test_the_suite_runs_against_the_test_database(): void
    {
        $this->assertSame('orbie_api_test', DB::scalar('select current_database()'));
    }

    public function test_destructive_commands_are_blocked_outside_test_databases(): void
    {
        // The connection is already open, so only the guard sees this name.
        config(['database.connections.pgsql.database' => 'orbie_api']);
        (new AppServiceProvider($this->app))->boot();

        $this->artisan('migrate:fresh')->assertFailed();
        $this->artisan('db:wipe')->assertFailed();
    }
}
