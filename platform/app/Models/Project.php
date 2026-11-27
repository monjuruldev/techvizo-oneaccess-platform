<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_ARCHIVED = 'archived';

    public const TIER_1 = 'tier_1';
    public const TIER_2 = 'tier_2';
    public const TIER_3 = 'tier_3';
    public const TIER_4 = 'tier_4';

    public const TIERS = [
        self::TIER_1,
        self::TIER_2,
        self::TIER_3,
        self::TIER_4,
    ];

    protected $fillable = [
        'company_id',
        'branch_id',
        'name',
        'code',
        'client_name',
        'description',
        'status',
        'tier_priority',
        'created_by',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function tierLabel(): string
    {
        $tiers = config('shieldpass.project_tiers', []);

        return (string) ($tiers[$this->tier_priority] ?? 'Tier 3 (Standard)');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user')
            ->withPivot(['role', 'assigned_by'])
            ->withTimestamps();
    }

    public function managers(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'manager');
    }

    public function members(): BelongsToMany
    {
        return $this->users()->wherePivot('role', 'member');
    }
}
