<?php

namespace ESolution\Chatwoot\Services;

use ESolution\Chatwoot\Models\ChatwootConfig as ConfigModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class ChatwootConfig
{
    /**
     * Get a configuration value.
     * Priority: Database > Config (Env)
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        if (config('chatwoot.config_source') === 'database') {
            // Cache the ciphertext so the plaintext token never lands in the cache store.
            $encrypted = Cache::remember(self::cacheKey($key), 3600, function () use ($key) {
                return ConfigModel::where('key', $key)->toBase()->value('value');
            });

            if ($encrypted !== null) {
                return Crypt::decryptString($encrypted);
            }
        }

        return config('chatwoot.' . $key, $default);
    }

    /**
     * Set a configuration value in the database.
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public static function set(string $key, $value): void
    {
        ConfigModel::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::cacheKey($key));
    }

    protected static function cacheKey(string $key): string
    {
        // "_enc_" differs from 1.x keys, so stale plaintext cache entries are never decrypted.
        return 'chatwoot_config_enc_' . $key;
    }
}
