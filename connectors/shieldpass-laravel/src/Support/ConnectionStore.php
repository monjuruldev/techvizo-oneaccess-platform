<?php

namespace ShieldPass\LaravelConnect\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ConnectionStore
{
    private const TABLE = 'shieldpass_connection';

    public function migrated(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** @return array{platform_url:string,platform_name:string,brand_tagline:string,platform_logo_url:string,platform_icon_url:string,site_key:string,site_secret:string,admin_redirect:string,revision:?string} */
    public function current(): array
    {
        $record = $this->migrated() ? DB::table(self::TABLE)->useWritePdo()->where('id', 1)->first() : null;
        if ($record !== null) {
            $connection = json_decode(Crypt::decryptString($record->credentials), true, flags: JSON_THROW_ON_ERROR);
            $connection['platform_name'] = (string) ($connection['platform_name'] ?? 'ShieldPass');
            $connection['brand_tagline'] = (string) ($connection['brand_tagline'] ?? '');
            $connection['platform_logo_url'] = (string) ($connection['platform_logo_url'] ?? '');
            $connection['platform_icon_url'] = (string) ($connection['platform_icon_url'] ?? '');
            $connection['revision'] = $record->revision;

            return $connection;
        }

        // Existing installations may still use the package's original environment configuration.
        return [
            'platform_url' => (string) config('shieldpass-connect.platform_url', ''),
            'platform_name' => 'ShieldPass',
            'brand_tagline' => '',
            'platform_logo_url' => '',
            'platform_icon_url' => '',
            'site_key' => (string) config('shieldpass-connect.site_key', ''),
            'site_secret' => (string) config('shieldpass-connect.site_secret', ''),
            'admin_redirect' => (string) config('shieldpass-connect.admin_redirect', '/admin'),
            'revision' => null,
        ];
    }

    /**
     * Compare and replace the authenticated connection in one write, including a disconnected row.
     * This prevents an in-flight request from restoring credentials after a rotation or disconnect.
     */
    public function replace(array $connection): bool
    {
        $previousRevision = $connection['revision'];
        unset($connection['revision']);
        $values = [
            'revision' => (string) Str::uuid(),
            'credentials' => Crypt::encryptString(json_encode($connection, JSON_THROW_ON_ERROR)),
        ];
        $query = DB::table(self::TABLE);
        if ($previousRevision === null) {
            return $query->insertOrIgnore(['id' => 1] + $values) === 1;
        }

        return $query->where('id', 1)->where('revision', $previousRevision)->update($values) === 1;
    }
}
