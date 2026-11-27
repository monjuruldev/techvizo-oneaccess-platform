<?php

namespace App\Models;

use App\Services\SigningService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_INACTIVE = 'inactive';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_INACTIVE,
    ];

    protected $fillable = [
        'name',
        'code',
        'status',
        'registration_key',
        'contact_email',
        'website_url',
        'location',
        'country',
        'region',
        'max_branches',
        'max_websites',
        'max_users',
        'notes',
        'wp_policy_override',
        'wp_password_rotation_enabled',
        'wp_password_rotation_roles',
        'wp_password_rotation_interval_minutes',
        'wp_session_destroy_after_login',
        'wp_session_ttl_minutes',
        'wp_block_login_page',
        'wp_block_login_title',
        'wp_block_login_message',
        'wp_block_login_platform_url',
        'wp_block_user_management',
        'suspended_at',
        'created_by',
    ];

    protected $hidden = [
        'registration_key',
    ];

    protected function casts(): array
    {
        return [
            'registration_key' => 'encrypted',
            'max_branches' => 'integer',
            'max_websites' => 'integer',
            'max_users' => 'integer',
            'wp_policy_override' => 'boolean',
            'wp_password_rotation_enabled' => 'boolean',
            'wp_password_rotation_roles' => 'array',
            'wp_password_rotation_interval_minutes' => 'integer',
            'wp_session_destroy_after_login' => 'boolean',
            'wp_session_ttl_minutes' => 'integer',
            'wp_block_login_page' => 'boolean',
            'wp_block_user_management' => 'boolean',
            'suspended_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function canAddBranch(): bool
    {
        return $this->max_branches === null || $this->branches()->count() < $this->max_branches;
    }

    public function canAddWebsite(): bool
    {
        return $this->max_websites === null || $this->websites()->count() < $this->max_websites;
    }

    public function canAddUser(): bool
    {
        return $this->max_users === null || $this->users()->count() < $this->max_users;
    }

    /**
     * Build the portable oa_api_... WordPress auto-connect key bound specifically to this company.
     */
    public function encodedApiKey(): ?string
    {
        $raw = (string) ($this->registration_key ?? '');
        if ($raw === '') {
            return null;
        }

        $signer = app(SigningService::class);
        $payload = json_encode([
            'url' => rtrim((string) config('app.url'), '/'),
            'key' => $raw,
            'company_code' => $this->code,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return 'oa_api_'.$signer->base64UrlEncode($payload);
    }

    /**
     * Find an active company matching a raw company registration key using constant-time comparison.
     */
    public static function findActiveByRegistrationKey(string $incomingKey): ?self
    {
        if ($incomingKey === '') {
            return null;
        }

        $companies = static::query()
            ->where('status', self::STATUS_ACTIVE)
            ->whereNotNull('registration_key')
            ->get();

        foreach ($companies as $company) {
            try {
                $stored = (string) ($company->registration_key ?? '');
            } catch (\Throwable) {
                continue;
            }

            if ($stored !== '' && hash_equals($stored, $incomingKey)) {
                return $company;
            }
        }

        return null;
    }
}
