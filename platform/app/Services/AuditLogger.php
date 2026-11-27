<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Branch;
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
        $companyId = $context['company_id'] ?? null;

        if (($branchId === null || $companyId === null) && ! empty($context['website_id'])) {
            $site = Website::query()->whereKey($context['website_id'])->first(['branch_id', 'company_id']);
            if ($site) {
                $branchId ??= $site->branch_id;
                $companyId ??= $site->company_id;
            }
        }
        if (($branchId === null || $companyId === null) && ! empty($context['project_id'])) {
            $proj = Project::query()->whereKey($context['project_id'])->first(['branch_id', 'company_id']);
            if ($proj) {
                $branchId ??= $proj->branch_id;
                $companyId ??= $proj->company_id;
            }
        }
        if ($companyId === null && $branchId !== null) {
            $companyId = Branch::query()->whereKey($branchId)->value('company_id');
        }
        if (($branchId === null || $companyId === null) && ! empty($context['target_user_id'])) {
            $target = User::query()->whereKey($context['target_user_id'])->first(['branch_id', 'company_id']);
            if ($target) {
                $branchId ??= $target->branch_id;
                $companyId ??= $target->company_id;
            }
        }
        if ($branchId === null || $companyId === null) {
            $actor = auth()->user();
            if ($actor instanceof User) {
                if ($branchId === null && $actor->branch_id !== null) {
                    $branchId = $actor->branch_id;
                }
                if ($companyId === null && $actor->company_id !== null) {
                    $companyId = $actor->company_id;
                }
            }
        }

        return ActivityLog::query()->create([
            'actor_id' => $context['actor_id'] ?? auth()->id(),
            'target_user_id' => $context['target_user_id'] ?? null,
            'website_id' => $context['website_id'] ?? null,
            'project_id' => $context['project_id'] ?? null,
            'company_id' => $companyId,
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
