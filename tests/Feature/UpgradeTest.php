<?php

namespace ESolution\Chatwoot\Tests\Feature;

use ElgiborSolution\Support\Exceptions\LegacyConfigException;
use ESolution\Chatwoot\ChatwootServiceProvider;
use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/** 3.0 breaks: removed keys fail loudly, routes config shape, install command. */
class UpgradeTest extends TestCase
{
    /** @param  string  $command  artisan command in argv (LegacyConfig only warns in maintenance commands) */
    private function bootProviderAgain(bool $console, string $command = 'package:discover'): void
    {
        $property = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $before = [$property->getValue($this->app), $_SERVER['argv'] ?? null];
        $property->setValue($this->app, $console);
        $_SERVER['argv'] = ['artisan', $command];
        try {
            (new ChatwootServiceProvider($this->app))->boot();
        } finally {
            $property->setValue($this->app, $before[0]);
            $_SERVER['argv'] = $before[1];
        }
    }

    private function uris(): array
    {
        Route::getRoutes()->refreshNameLookups();

        return collect(Route::getRoutes()->getRoutes())->map->uri()->all();
    }

    public function test_default_route_is_unchanged(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'chatwoot/{any}');

        $this->assertNotNull($route);
        $this->assertSame(['api', 'auth:api'], $route->gatherMiddleware());
        $this->assertNull($route->getName());
    }

    public function test_untouched_old_values_are_inert(): void
    {
        config(['chatwoot.prefix' => 'chatwoot', 'chatwoot.middleware' => ['api', 'auth:api']]);

        $this->bootProviderAgain(console: false);
        $this->addToAssertionCount(1);
    }

    public function test_untouched_published_2x_config_with_env_prefix_is_inert(): void
    {
        // A 2.x published file has 'prefix' => env('CHATWOOT_PREFIX', 'chatwoot'); the 3.0 routes.prefix reads the same env.
        config(['chatwoot.prefix' => 'support', 'chatwoot.middleware' => ['api', 'auth:api'], 'chatwoot.routes.prefix' => 'support']);

        $this->bootProviderAgain(console: false);
        $this->assertContains('support/{any}', $this->uris());
    }

    public function test_customized_removed_keys_fail_except_in_maintenance_commands(): void
    {
        config(['chatwoot.prefix' => 'cw', 'chatwoot.middleware' => ['api', 'auth:sanctum']]);

        try {
            $this->bootProviderAgain(console: false);
            $this->fail('expected LegacyConfigException');
        } catch (LegacyConfigException $e) {
            $this->assertStringContainsString('chatwoot.prefix: moved to routes.prefix', $e->getMessage());
            $this->assertStringContainsString('chatwoot.middleware: moved to routes.middleware', $e->getMessage());
        }

        foreach (['route:cache', 'config:cache', 'queue:work'] as $command) {
            try {
                $this->bootProviderAgain(console: true, command: $command);
                $this->fail("expected LegacyConfigException in {$command}");
            } catch (LegacyConfigException) {
            }
        }

        Log::spy();
        $this->bootProviderAgain(console: true, command: 'package:discover');
        $this->bootProviderAgain(console: true, command: 'chatwoot:install');
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_routes_block_without_prefix_fails_route_cache_and_registers_nothing_in_maintenance_commands(): void
    {
        config(['chatwoot.routes' => ['middleware' => ['api']]]);

        try {
            $this->bootProviderAgain(console: true, command: 'route:cache');
            $this->fail('expected LegacyConfigException');
        } catch (LegacyConfigException) {
        }

        Log::spy();
        $before = count(Route::getRoutes());
        $this->bootProviderAgain(console: true);
        $this->assertSame($before, count(Route::getRoutes()));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_prefix_and_disabling_come_from_config(): void
    {
        config(['chatwoot.routes.prefix' => '/support/chat/']);
        $this->bootProviderAgain(console: true);
        $this->assertContains('support/chat/{any}', $this->uris());

        config(['chatwoot.routes' => ['enabled' => false]]);
        $before = count(Route::getRoutes());
        $this->bootProviderAgain(console: false);
        $this->assertSame($before, count(Route::getRoutes()));
    }

    public function test_install_is_idempotent_and_force_overwrites(): void
    {
        $target = config_path('chatwoot.php');
        File::delete($target);

        try {
            $this->artisan('chatwoot:install')
                ->expectsOutputToContain('Chatwoot.Messages.Send')
                ->expectsOutputToContain('CHATWOOT_ACCOUNT_ID')
                ->assertSuccessful();
            $this->assertFileExists($target);

            file_put_contents($target, "<?php return ['edited' => true];\n");
            $this->artisan('chatwoot:install')->assertSuccessful();
            $this->assertStringContainsString('edited', (string) file_get_contents($target));

            $this->artisan('chatwoot:install', ['--force' => true])->assertSuccessful();
            $this->assertStringNotContainsString('edited', (string) file_get_contents($target));
        } finally {
            File::delete($target);
        }
    }

    public function test_install_publishes_the_migration_only_with_database_config(): void
    {
        $migrations = fn () => glob(database_path('migrations/*chatwoot_config*')) ?: [];
        File::delete($migrations());

        try {
            $this->artisan('chatwoot:install')->assertSuccessful();
            $this->assertSame([], $migrations());

            $this->artisan('chatwoot:install', ['--database-config' => true])->assertSuccessful();
            $count = count($migrations());
            $this->assertGreaterThan(0, $count);

            $this->artisan('chatwoot:install', ['--database-config' => true])->assertSuccessful();
            $this->assertCount($count, $migrations(), 'no duplicate migrations');
        } finally {
            File::delete($migrations());
            File::delete(config_path('chatwoot.php'));
        }
    }

    public function test_only_this_packages_install_command_warns(): void
    {
        config(['chatwoot.prefix' => 'cw']);

        foreach (['passport:install', 'botpress:install', 'migrate'] as $command) {
            try {
                $this->bootProviderAgain(console: true, command: $command);
                $this->fail("expected LegacyConfigException in {$command}");
            } catch (LegacyConfigException) {
            }
        }

        Log::spy();
        $this->bootProviderAgain(console: true, command: 'chatwoot:install');
        Log::shouldHaveReceived('warning')->once();
    }
}
