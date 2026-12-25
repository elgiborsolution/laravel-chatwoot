<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Encrypts existing plaintext chatwoot_configs values (2.0 adds the `encrypted` cast).
 * Idempotent: values that already look like Laravel ciphertext are left untouched,
 * so a re-run (or a row encrypted under another key) is never double-encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('chatwoot_configs')->whereNotNull('value')->orderBy('id')->each(function ($row) {
            if (! self::looksEncrypted($row->value)) {
                DB::table('chatwoot_configs')->where('id', $row->id)->update(['value' => Crypt::encryptString($row->value)]);
            }
        });
    }

    public function down(): void
    {
        DB::table('chatwoot_configs')->whereNotNull('value')->orderBy('id')->each(function ($row) {
            if (self::looksEncrypted($row->value)) {
                DB::table('chatwoot_configs')->where('id', $row->id)->update(['value' => Crypt::decryptString($row->value)]);
            }
        });
    }

    private static function looksEncrypted(string $value): bool
    {
        $payload = json_decode((string) base64_decode($value, true), true);

        return is_array($payload) && isset($payload['iv'], $payload['value'], $payload['mac']);
    }
};
