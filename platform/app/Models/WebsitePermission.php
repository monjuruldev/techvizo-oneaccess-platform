<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsitePermission extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'user_id',
        'wp_role',
        'wp_user_id',
        'wp_user_login',
        'wp_user_email',
        'auto_create_wp_user',
        'is_active',
        'expires_at',
        'granted_by',
        'revoked_at',
        'revoked_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'wp_user_id' => 'integer',
            'auto_create_wp_user' => 'boolean',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }
}
