<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteWpCredential extends Model
{
    protected $fillable = [
        'website_id',
        'wp_user_id',
        'wp_user_login',
        'wp_user_email',
        'wp_role',
        'password_encrypted',
        'rotation_reason',
        'rotated_at',
        'password_login_state',
        'password_revision',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'wp_user_id' => 'integer',
            'password_encrypted' => 'encrypted',
            'rotated_at' => 'datetime',
            'password_revision' => 'integer',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
