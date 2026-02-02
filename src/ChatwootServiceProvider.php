<?php

namespace ESolution\Chatwoot;

use Illuminate\Support\ServiceProvider;

class ChatwootServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/chatwoot.php', 'chatwoot');

        // Bind core bridge service (will be implemented in Step 3)
        // $this->app->singleton('chatwoot-bridge', function ($app) { ... });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/chatwoot.php' => config_path('chatwoot.php'),
            ], 'chatwoot-config');

            $this->publishes([
                __DIR__ . '/../database/migrations/' => database_path('migrations'),
            ], 'chatwoot-migrations');
        }

        $this->registerRoutes();
    }

    /**
     * Register the bridge routes.
     */
    protected function registerRoutes(): void
    {
        $prefix = config('chatwoot.prefix', 'chatwoot');

        \Illuminate\Support\Facades\Route::prefix($prefix)
            ->middleware('api')
            ->any('{any}', [\ESolution\Chatwoot\Http\Controllers\ChatwootBridgeController::class, 'handle'])
            ->where('any', '.*');
    }
}
