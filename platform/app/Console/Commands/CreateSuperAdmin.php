<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CreateSuperAdmin extends Command
{
    protected $signature = 'shieldpass:create-admin {--name= : Full name} {--email= : Email address} {--password= : Password (min 10 chars)} {--lock : Lock web installer after creation}';

    protected $description = 'Create or promote a Super Administrator account for ShieldPass';

    public function handle(): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Super Administrator full name'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $password = (string) ($this->option('password') ?: $this->secret('Password (min 10 characters)'));

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            $this->error('Valid name, email, and password (at least 10 characters) are required.');

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'role' => User::ROLE_SUPER_ADMIN,
                'job_title' => 'Super Administrator',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        if ($this->option('lock')) {
            $lockPath = config('shieldpass.installer_lock_path', storage_path('app/installed.lock'));
            File::ensureDirectoryExists(dirname($lockPath));
            File::put($lockPath, json_encode([
                'installed_at' => now()->toIso8601String(),
                'super_admin_email' => $user->email,
            ], JSON_PRETTY_PRINT));
        }

        $this->info("Super Administrator ready: {$user->name} <{$user->email}>");

        return self::SUCCESS;
    }
}
