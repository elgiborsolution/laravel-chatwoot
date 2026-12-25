<?php

namespace ESolution\Chatwoot\Tests\Unit;

use ESolution\Chatwoot\Models\ChatwootConfig as ConfigModel;
use ESolution\Chatwoot\Services\ChatwootConfig;
use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

class EncryptValuesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return include __DIR__ . '/../../database/migrations/2026_12_25_000000_encrypt_chatwoot_config_values.php';
    }

    private function raw(string $key): ?string
    {
        return DB::table('chatwoot_configs')->where('key', $key)->value('value');
    }

    #[Test]
    public function the_api_token_is_encrypted_at_rest()
    {
        Config::set('chatwoot.config_source', 'database');
        ChatwootConfig::set('api_token', 'db-secret');

        $this->assertNotSame('db-secret', $this->raw('api_token'));
        $this->assertSame('db-secret', Crypt::decryptString($this->raw('api_token')));
        $this->assertSame('db-secret', ChatwootConfig::get('api_token'));
        $this->assertSame('db-secret', ChatwootConfig::get('api_token')); // cached path
    }

    #[Test]
    public function migration_encrypts_plaintext_rows_once_and_skips_ciphertext()
    {
        $already = Crypt::encryptString('already');
        DB::table('chatwoot_configs')->insert([
            ['key' => 'api_token', 'value' => 'plain-token'],
            ['key' => 'base_url', 'value' => $already],
            ['key' => 'empty', 'value' => null],
        ]);

        $this->migration()->up();
        $this->migration()->up(); // re-run must not double-encrypt

        $this->assertSame('plain-token', Crypt::decryptString($this->raw('api_token')));
        $this->assertSame($already, $this->raw('base_url'));
        $this->assertNull($this->raw('empty'));
        $this->assertSame('plain-token', ConfigModel::where('key', 'api_token')->first()->value);

        $this->migration()->down();
        $this->assertSame('plain-token', $this->raw('api_token'));
        $this->assertSame('already', $this->raw('base_url'));
    }
}
