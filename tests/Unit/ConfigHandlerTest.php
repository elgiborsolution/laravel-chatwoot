<?php

namespace ESolution\Chatwoot\Tests\Unit;

use ESolution\Chatwoot\Services\ChatwootConfig;
use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use ESolution\Chatwoot\Models\ChatwootConfig as ConfigModel;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ConfigHandlerTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_env_config_when_source_is_env()
    {
        Config::set('chatwoot.config_source', 'env');
        Config::set('chatwoot.base_url', 'https://env.chatwoot.com');

        $this->assertEquals('https://env.chatwoot.com', ChatwootConfig::get('base_url'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_returns_db_config_when_source_is_database_and_key_exists()
    {
        Config::set('chatwoot.config_source', 'database');
        Config::set('chatwoot.base_url', 'https://env.chatwoot.com');

        ConfigModel::create([
            'key' => 'base_url',
            'value' => 'https://db.chatwoot.com'
        ]);

        $this->assertEquals('https://db.chatwoot.com', ChatwootConfig::get('base_url'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_falls_back_to_env_when_source_is_database_but_key_missing()
    {
        Config::set('chatwoot.config_source', 'database');
        Config::set('chatwoot.base_url', 'https://env.chatwoot.com');

        $this->assertEquals('https://env.chatwoot.com', ChatwootConfig::get('base_url'));
    }
}
