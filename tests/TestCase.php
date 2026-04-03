<?php

namespace ESolution\Chatwoot\Tests;

use ESolution\Chatwoot\ChatwootServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            ChatwootServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        // Setup default configuration
        $app['config']->set('chatwoot.base_url', 'https://app.chatwoot.com');
        $app['config']->set('chatwoot.api_token', 'test-token');
        $app['config']->set('chatwoot.prefix', 'chatwoot');
        $app['config']->set('chatwoot.config_source', 'env');
        $app['config']->set('database.default', 'testing');
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
