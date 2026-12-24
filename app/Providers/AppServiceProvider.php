<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->protectNonTestDatabases();
    }

    /**
     * migrate:fresh, migrate:refresh, migrate:reset, migrate:rollback and db:wipe
     * only run against a database whose name ends in "_test".
     */
    private function protectNonTestDatabases(): void
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        DB::prohibitDestructiveCommands(! str_ends_with($database, '_test'));
    }
}
