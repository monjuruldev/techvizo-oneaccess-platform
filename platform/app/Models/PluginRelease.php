<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
