<?php

return static function (string $basePath): void {
    $envPath = $basePath.'/.env';
    $lock = fopen($basePath.'/storage/app/installer-environment.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open installer lock.');
    }

    try {
        if (! flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot acquire installer lock.');
        }

        $contents = file_get_contents(is_file($envPath) ? $envPath : $basePath.'/.env.example');
        if ($contents === false) {
            throw new RuntimeException('Cannot read application environment.');
        }
        if (preg_match('/^APP_KEY[ \t]*=[ \t]*["\']?base64:[A-Za-z0-9+\/]+=*["\']?[ \t]*\r?$/m', $contents)) {
            return;
        }
        if (is_file($envPath) && ! preg_match('/^APP_KEY[ \t]*=[ \t]*(?:""|\'\')?[ \t]*\r?$/m', $contents)
            && preg_match('/^APP_KEY\s*=/m', $contents)) {
            return;
        }

        $key = 'APP_KEY=base64:'.base64_encode(random_bytes(32));
        $contents = preg_replace('/^APP_KEY[ \t]*=.*$/m', $key, $contents, 1, $replaced);
        if ($replaced === 0) {
            $contents .= "\n".$key."\n";
        }
        $temporary = tempnam($basePath, '.env.shieldpass-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot stage application environment.');
        }
        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $envPath)) {
                throw new RuntimeException('Cannot write application environment.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    } finally {
        fclose($lock);
    }
};
