<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class AuditLogger
{
    public function log(
        string $category,
        string $event,
        string $message,
        array $context = [],
        string $severity = 'info',
        string $status = 'success',
        ?Request $request = null,
    ): ActivityLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return ActivityLog::query()->create([
            'actor_id' => $context['actor_id'] ?? auth()->id(),
            'target_user_id' => $context['target_user_id'] ?? null,
            'website_id' => $context['website_id'] ?? null,
            'project_id' => $context['project_id'] ?? null,
            'source' => $context['source'] ?? 'platform',
            'external_log_id' => $context['external_log_id'] ?? null,
            'category' => $category,
            'event' => $event,
            'severity' => $severity,
            'status' => $status,
            'message' => mb_substr($message, 0, 500),
            'ip_address' => $context['ip_address'] ?? $req?->ip(),
            'user_agent' => $context['user_agent'] ?? $req?->userAgent(),
            'metadata' => $context['metadata'] ?? null,
            'created_at' => $context['created_at'] ?? now(),
        ]);
    }
}
