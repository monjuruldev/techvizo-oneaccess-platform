<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;
use ZipArchive;

class PluginRelease extends Model
{
    protected $fillable = [
        'version',
        'file_path',
        'file_size',
        'sha256',
        'changelog',
        'requires_wp',
        'tested_up_to',
        'requires_php',
        'is_active',
        'download_count',
        'uploaded_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_active' => 'boolean',
            'download_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function absoluteFilePath(): string
    {
        if (str_starts_with($this->file_path, '/')) {
            return $this->file_path;
        }

        return storage_path('app/'.ltrim($this->file_path, '/'));
    }

    public static function currentActive(): ?self
    {
        return static::query()->where('is_active', true)->latest('published_at')->first();
    }

    /**
     * Automatically register and activate the bundled WordPress plugin archive from
     * config('oneaccess.plugin_zip_path') whenever it contains a strictly newer version
     * than the currently active release (and hasn't been published yet).
     */
    public static function syncBundledReleaseIfNewer(?int $actorId = null): ?self
    {
        $sourceZip = (string) config('oneaccess.plugin_zip_path');
        if ($sourceZip === '' || ! is_file($sourceZip) || ! class_exists(ZipArchive::class)) {
            return static::currentActive();
        }

        $bundledVersion = null;
        $zip = new ZipArchive();
        if ($zip->open($sourceZip) === true) {
            $mainFile = $zip->getFromName('techvizo-rmb-connect/techvizo-rmb-connect.php');
            if (is_string($mainFile) && preg_match('/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)/m', $mainFile, $m)) {
                $bundledVersion = $m[1];
            }
            $zip->close();
        }

        if (! $bundledVersion) {
            return static::currentActive();
        }

        $active = static::currentActive();
        if ($active && version_compare($bundledVersion, $active->version, '<=')) {
            return $active;
        }

        // Do not overwrite an explicit release row if this exact version already exists
        if (static::query()->where('version', $bundledVersion)->exists()) {
            return $active;
        }

        $relativePath = "plugins/releases/techvizo-rmb-connect-{$bundledVersion}.zip";
        $targetPath = storage_path('app/'.$relativePath);
        File::ensureDirectoryExists(dirname($targetPath));
        File::copy($sourceZip, $targetPath);

        static::query()->where('is_active', true)->update(['is_active' => false]);

        return static::query()->create([
            'version' => $bundledVersion,
            'file_path' => $relativePath,
            'file_size' => filesize($targetPath) ?: 0,
            'sha256' => hash_file('sha256', $targetPath),
            'changelog' => "Bundled platform release v{$bundledVersion} of Techvizo/RMB Connect:\n- Single-use signed one-click SSO authentication\n- Scheduled WordPress password rotation & ephemeral session destroyer\n- Encrypted WordPress password sync & on-demand rotation for authorized admins",
            'requires_wp' => '6.0',
            'tested_up_to' => '6.7',
            'requires_php' => '7.4',
            'is_active' => true,
            'uploaded_by' => $actorId,
            'published_at' => now(),
        ]);
    }
}
