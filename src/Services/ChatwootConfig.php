<?php

namespace ESolution\Chatwoot\Services;

use ESolution\Chatwoot\Models\ChatwootConfig as ConfigModel;
use Illuminate\Support\Facades\Cache;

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
            $value = Cache::remember('chatwoot_config_' . $key, 3600, function () use ($key) {
                return ConfigModel::where('key', $key)->first()?->value;
            });

            if ($value !== null) {
                return $value;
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
        Cache::forget('chatwoot_config_' . $key);
    }
}
