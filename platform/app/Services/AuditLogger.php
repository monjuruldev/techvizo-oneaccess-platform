<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\User;
use App\Models\Website;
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

        $branchId = $context['branch_id'] ?? null;
        if ($branchId === null && ! empty($context['website_id'])) {
            $branchId = Website::query()->whereKey($context['website_id'])->value('branch_id');
        }
        if ($branchId === null && ! empty($context['project_id'])) {
            $branchId = Project::query()->whereKey($context['project_id'])->value('branch_id');
        }
        if ($branchId === null && ! empty($context['target_user_id'])) {
            $branchId = User::query()->whereKey($context['target_user_id'])->value('branch_id');
        }
        if ($branchId === null) {
            $actor = auth()->user();
            if ($actor instanceof User && $actor->branch_id !== null) {
                $branchId = $actor->branch_id;
            }
        }

        return ActivityLog::query()->create([
            'actor_id' => $context['actor_id'] ?? auth()->id(),
            'target_user_id' => $context['target_user_id'] ?? null,
            'website_id' => $context['website_id'] ?? null,
            'project_id' => $context['project_id'] ?? null,
            'branch_id' => $branchId,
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
