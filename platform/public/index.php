<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// 1. Pre-flight PHP version check BEFORE Composer autoloader (prevents blank HTTP 500 on cPanel PHP < 8.3)
if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>PHP 8.3+ Required — Techvizo/RMB OneAccess</title>'
        .'<style>body{font-family:system-ui,sans-serif;background:#0f172a;color:#e2e8f0;display:grid;place-items:center;min-height:100vh;margin:0;padding:1.5rem}'
        .'.box{max-width:560px;background:#1e293b;border:1px solid #334155;border-radius:14px;padding:2rem}h1{margin:0 0 .75rem;font-size:1.3rem;color:#fff}'
        .'p{color:#cbd5e1;line-height:1.6}code{background:#0f172a;padding:.2rem .45rem;border-radius:6px;color:#38bdf8}</style></head><body>'
        .'<div class="box"><h1>PHP 8.3 or Higher Required</h1>'
        .'<p><strong>Techvizo/RMB OneAccess</strong> requires <code>PHP 8.3+</code>. Your server is currently running <code>PHP '.htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8').'</code>.</p>'
        .'<p>In <strong>cPanel &rarr; MultiPHP Manager</strong>, select this domain and set its PHP version to <strong>PHP 8.3</strong> (or 8.4), then refresh this page.</p>'
        .'</div></body></html>';
    exit;
}

// 2. First-boot self-healing for fresh cPanel uploads / git clones (before Laravel boots)
$oneaccessBaseDir = dirname(__DIR__);

// Ensure required writable runtime directories exist
foreach ([
    '/storage/app/plugins',
    '/storage/framework/cache/data',
    '/storage/framework/sessions',
    '/storage/framework/views',
    '/storage/logs',
    '/bootstrap/cache',
] as $relDir) {
    $dirPath = $oneaccessBaseDir.$relDir;
    if (! is_dir($dirPath)) {
        @mkdir($dirPath, 0775, true);
    }
}

// Ensure .env exists and has a valid APP_KEY so EncryptCookies / StartSession never throw MissingAppKeyException on /install
$envFile = $oneaccessBaseDir.'/.env';
$envExample = $oneaccessBaseDir.'/.env.example';
if (! is_file($envFile) && is_file($envExample)) {
    @copy($envExample, $envFile);
}
if (is_file($envFile) && is_writable($envFile)) {
    $envContent = (string) @file_get_contents($envFile);
    if (! preg_match('/^APP_KEY=\S+/m', $envContent)) {
        $generatedKey = 'base64:'.base64_encode(random_bytes(32));
        if (preg_match('/^APP_KEY=.*$/m', $envContent)) {
            $envContent = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$generatedKey, $envContent, 1);
        } else {
            $envContent .= "\nAPP_KEY=".$generatedKey."\n";
        }
        @file_put_contents($envFile, $envContent);
    }
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
