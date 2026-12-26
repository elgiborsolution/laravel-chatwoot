<?php

namespace ESolution\Chatwoot;

use ElgiborSolution\Support\Config\LegacyConfig;
use ElgiborSolution\Support\Http\PackageRoutes;
use ESolution\Chatwoot\Http\Controllers\ChatwootBridgeController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ChatwootServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/chatwoot.php', 'chatwoot');

        // Stale config only warns while our own install command runs; everything else throws.
        LegacyConfig::installCommand('chatwoot', 'chatwoot:install');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Removed in 3.0 (UPGRADE.md): customized values fail loudly; maintenance commands only warn.
        LegacyConfig::assertAbsent('elgibor-solution/laravel-chatwoot', 'chatwoot', [
            // 2.x shipped env('CHATWOOT_PREFIX', 'chatwoot'): an untouched published file equals the resolved routes.prefix.
            'prefix' => ['moved to routes.prefix (env CHATWOOT_PREFIX unchanged)', config('chatwoot.routes.prefix')],
            'middleware' => ['moved to routes.middleware', ['api', 'auth:api']],
        ]);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/chatwoot.php' => config_path('chatwoot.php'),
            ], 'chatwoot-config');

            $this->publishes([
                __DIR__ . '/../database/migrations/' => database_path('migrations'),
            ], 'chatwoot-migrations');

            $this->commands([Console\InstallCommand::class]);
        }

        $this->registerRoutes();
    }

    /**
     * Register the bridge route (config('chatwoot.routes')).
     */
    protected function registerRoutes(): void
    {
        PackageRoutes::api('chatwoot', function () {
            Route::any('{any}', [ChatwootBridgeController::class, 'handle'])->where('any', '.*');
        });
    }
}
