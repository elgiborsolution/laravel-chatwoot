<?php

namespace ESolution\Chatwoot\Models;

use Illuminate\Database\Eloquent\Model;

class ChatwootConfig extends Model
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'chatwoot_configs';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Values (API token etc.) are encrypted at rest with the app key.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'value' => 'encrypted',
    ];
}
