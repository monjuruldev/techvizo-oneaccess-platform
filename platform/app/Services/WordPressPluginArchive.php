<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use ZipArchive;

class WordPressPluginArchive
{
    public const CURRENT = 'shieldpax-connect/shieldpax-connect.php';

    public const LEGACY = 'shieldpass-connect/shieldpass-connect.php';

    public static function entry(ZipArchive $zip): ?string
    {
        $current = $zip->locateName(self::CURRENT) !== false;
        $legacy = $zip->locateName(self::LEGACY) !== false;

        return $current === $legacy ? null : ($current ? self::CURRENT : self::LEGACY);
    }

    public static function version(string $path): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }

        try {
            $entry = self::entry($zip);
            $header = $entry === null ? false : $zip->getFromName($entry, 8192);

            return is_string($header) && preg_match('/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)/m', $header, $matches)
                ? $matches[1]
                : null;
        } finally {
            $zip->close();
        }
    }

    /** Produce an archive with the same plugin files and the requested installed entry point. */
    public static function forEntry(string $path, string $targetEntry): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }
        $entry = self::entry($zip);
        $zip->close();
        if ($entry === null) {
            return null;
        }
        if ($entry === $targetEntry) {
            return $path;
        }

        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            return null;
        }
        $directory = storage_path('app/plugins/releases/layouts');
        File::ensureDirectoryExists($directory);
        $target = $directory.'/'.dirname($targetEntry).'-'.$hash.'.zip';
        $lock = fopen($directory.'/packages.lock', 'c');
        if ($lock === false) {
            return null;
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                return null;
            }
            clearstatcache(true, $target);
            if (is_file($target)) {
                return $target;
            }

            return self::rewrite($path, $entry, $targetEntry, $target) ? $target : null;
        } finally {
            fclose($lock);
        }
    }

    private static function rewrite(string $path, string $entry, string $targetEntry, string $target): bool
    {
        $temp = tempnam(dirname($target), '.layout-');
        if ($temp === false) {
            return false;
        }

        try {
            if (! copy($path, $temp)) {
                return false;
            }
            $zip = new ZipArchive;
            if ($zip->open($temp) !== true) {
                return false;
            }

            $prefix = dirname($entry).'/';
            $destination = dirname($targetEntry).'/';
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (! is_string($name) || ! str_starts_with($name, $prefix)
                    || str_contains($name, '\\') || in_array('..', explode('/', $name), true)
                    || ! $zip->renameIndex($index, $name === $entry ? $targetEntry : $destination.substr($name, strlen($prefix)))) {
                    $zip->unchangeAll();
                    $zip->close();

                    return false;
                }
            }

            return $zip->close() && rename($temp, $target);
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
