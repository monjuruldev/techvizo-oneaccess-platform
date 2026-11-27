<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
        'group',
        'is_encrypted',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return $default;
            }

            $record = Cache::remember("shieldpass.setting.{$key}", 300, function () use ($key): ?array {
                $row = static::query()->find($key);
                if (! $row) {
                    return null;
                }

                return [
                    'value' => $row->value,
                    'is_encrypted' => (bool) $row->is_encrypted,
                ];
            });
        } catch (\Throwable) {
            return $default;
        }

        if (! is_array($record) || $record['value'] === null) {
            return $default;
        }

        if (! empty($record['is_encrypted'])) {
            try {
                return Crypt::decryptString((string) $record['value']);
            } catch (\Throwable) {
                return $default;
            }
        }

        return $record['value'];
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = static::getValue($key, $default);
        if (is_bool($val)) {
            return $val;
        }

        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        return (int) static::getValue($key, $default);
    }

    public static function setValue(string $key, mixed $value, string $group = 'general', bool $encrypted = false, ?int $updatedBy = null): void
    {
        $stored = $value === null ? null : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);

        if ($encrypted && $stored !== null) {
            $stored = Crypt::encryptString($stored);
        }

        static::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'group' => $group,
                'is_encrypted' => $encrypted,
                'updated_by' => $updatedBy,
            ]
        );

        Cache::forget("shieldpass.setting.{$key}");
    }
}
