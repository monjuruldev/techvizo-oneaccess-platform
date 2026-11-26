<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteUnlockTombstone extends Model
{
    protected $fillable = [
        'site_key',
        'site_secret',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'site_secret' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }
}
