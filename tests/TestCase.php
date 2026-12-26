<?php

namespace ESolution\Chatwoot\Tests;

use ElgiborSolution\Support\SupportServiceProvider;
use ESolution\Chatwoot\ChatwootServiceProvider;
use Illuminate\Foundation\Auth\User;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            SupportServiceProvider::class,
            ChatwootServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('chatwoot.base_url', 'https://app.chatwoot.com');
        $app['config']->set('chatwoot.api_token', 'test-token');
        $app['config']->set('chatwoot.routes.prefix', 'chatwoot');
        $app['config']->set('chatwoot.account_id', '1');
        $app['config']->set('chatwoot.config_source', 'env');
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    protected function user(): User
    {
        return (new User())->forceFill(['id' => 1]);
    }
}
