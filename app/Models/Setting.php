<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class Setting extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    public const SECRETS = ['waha_api_key', 'fonnte_token', 'ai_api_key'];

    public const DEFAULTS = [
        'bot_enabled' => '1',
        'default_message' => 'Maaf kak, aku belum nangkep maksudnya. Boleh sebut nama atau kode jurnalnya? Aku bantu untuk jurnal Eastasouth Institute, Sanskara Journals, dan WestScience Press, misalnya soal biaya publikasi, jadwal terbit, atau cara submit.',
        'gateway' => 'waha',
        'waha_url' => 'http://localhost:3000',
        'waha_session' => 'default',
        'match_threshold' => '0.6',
        'takeover_minutes' => '60',
        'usd_to_idr_rate' => '18000',
        'ai_enabled' => '0',
        'ai_base_url' => 'https://api.openai.com/v1',
        'ai_model' => 'gpt-4o-mini',
    ];

    private const CACHE_KEY = 'settings.all';

    private static function allSettings(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::allSettings()[$key] ?? null;

        if ($value === null || $value === '') {
            return self::DEFAULTS[$key] ?? $default;
        }

        if (in_array($key, self::SECRETS, true)) {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return $default;
            }
        }

        return $value;
    }

    public static function bool(string $key): bool
    {
        return in_array((string) self::get($key, '0'), ['1', 'true', 'on'], true);
    }

    public static function set(string $key, mixed $value): void
    {
        $value = $value === null ? null : (string) $value;

        if ($value !== null && $value !== '' && in_array($key, self::SECRETS, true)) {
            $value = Crypt::encryptString($value);
        }

        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    public static function has(string $key): bool
    {
        return (self::allSettings()[$key] ?? '') !== '';
    }

    public static function webhookSecret(): string
    {
        $secret = (string) (self::allSettings()['webhook_secret'] ?? '');

        if ($secret === '') {
            $secret = Str::random(40);
            self::set('webhook_secret', $secret);
        }

        return $secret;
    }

    public static function regenerateWebhookSecret(): string
    {
        self::set('webhook_secret', $secret = Str::random(40));

        return $secret;
    }
}
