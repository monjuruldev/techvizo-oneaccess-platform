<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserWorkspaceMembership extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'company_id',
        'branch_id',
        'role',
        'is_primary',
        'is_active',
        'granted_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'granted_by' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function roleLabel(): string
    {
        $model = Role::findBySlug((string) $this->role);
        if ($model !== null && $model->name !== '') {
            return $model->name;
        }

        return config("shieldpass.roles.{$this->role}", ucfirst(str_replace('_', ' ', (string) $this->role)));
    }

    public function resolvedScope(): string
    {
        $model = Role::findBySlug((string) $this->role);
        if ($model !== null) {
            return $model->scope;
        }

        return match ((string) $this->role) {
            User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN => Role::SCOPE_SERVER,
            User::ROLE_MASTER_ADMIN => Role::SCOPE_ALL_BRANCHES,
            default => Role::SCOPE_BRANCH,
        };
    }
}
