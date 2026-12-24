<?php

namespace App\Providers;

use App\Catalog\CatalogProvider;
use App\Catalog\ManifestCatalogProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CatalogProvider::class, fn () => new ManifestCatalogProvider(
            base_path('docs/fixtures/real-assets-v1_manifest.json'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->protectNonTestDatabases();
        $this->configureRateLimits();
    }

    private function configureRateLimits(): void
    {
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('shared', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('share', fn (Request $request) => Limit::perMinute(20)->by($request->user()->id));
        RateLimiter::for('imports', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));
        RateLimiter::for('designs', fn (Request $request) => Limit::perMinute(60)->by($request->user()->id));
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
