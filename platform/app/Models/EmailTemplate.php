<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'category',
        'description',
        'subject',
        'heading',
        'body',
        'cta_label',
        'cta_url',
        'footer_note',
        'available_variables',
        'is_system',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'available_variables' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
