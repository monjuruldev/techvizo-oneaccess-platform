<?php

namespace ShieldPass\LaravelConnect;

use Illuminate\Support\ServiceProvider;
use ShieldPass\LaravelConnect\Console\ConnectCommand;
use ShieldPass\LaravelConnect\Support\ShieldPassCrypto;

class ShieldPassConnectServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/shieldpass-connect.php', 'shieldpass-connect');

        $this->app->singleton(ShieldPassCrypto::class, static fn () => new ShieldPassCrypto());
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/shieldpass.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                ConnectCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/shieldpass-connect.php' => config_path('shieldpass-connect.php'),
            ], 'shieldpass-config');
        }
    }
}
