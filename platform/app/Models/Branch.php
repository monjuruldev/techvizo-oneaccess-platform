<?php

namespace App\Models;

use App\Services\SigningService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'status',
        'registration_key',
        'location',
        'country',
        'region',
        'contact_email',
        'notes',
        'created_by',
    ];

    protected $hidden = [
        'registration_key',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'registration_key' => 'encrypted',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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

    /**
     * Build the portable sp_api_... WordPress auto-connect key bound specifically to this branch.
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
            'branch_code' => $this->code,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return 'sp_api_'.$signer->base64UrlEncode($payload);
    }

    /**
     * Find an active branch matching a raw branch registration key using constant-time comparison.
     */
    public static function findActiveByRegistrationKey(string $incomingKey): ?self
    {
        if ($incomingKey === '') {
            return null;
        }

        $branches = static::query()
            ->where('status', self::STATUS_ACTIVE)
            ->whereNotNull('registration_key')
            ->get();

        foreach ($branches as $branch) {
            try {
                $stored = (string) ($branch->registration_key ?? '');
            } catch (\Throwable) {
                continue;
            }

            if ($stored !== '' && hash_equals($stored, $incomingKey)) {
                return $branch;
            }
        }

        return null;
    }
}
