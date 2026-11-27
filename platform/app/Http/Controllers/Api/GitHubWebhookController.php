<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditLogger;
use App\Services\GitHubPlatformUpdater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GitHubWebhookController extends Controller
{
    public function __construct(
        private readonly GitHubPlatformUpdater $updater,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Receive signed GitHub push webhooks to automatically update the live server on push.
     */
    public function handle(Request $request): JsonResponse
    {
        if (! SystemSetting::getBool('github_auto_deploy_webhook', false)) {
            return response()->json(['message' => 'GitHub webhook auto-deploy is disabled in System Settings.'], 403);
        }

        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $rawBody = $request->getContent();

        if (! $this->updater->verifyWebhookSignature($rawBody, $signature)) {
            $this->audit->log('security', 'github.webhook_rejected', 'Rejected GitHub webhook with invalid HMAC signature.', [], 'critical', 'failure', $request);

            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $event = (string) $request->header('X-GitHub-Event', '');
        if ($event === 'ping') {
            return response()->json(['status' => 'pong', 'message' => 'ShieldPass GitHub webhook verified.']);
        }

        if ($event !== 'push') {
            return response()->json(['status' => 'ignored', 'event' => $event]);
        }

        $payload = json_decode($rawBody, true);
        $configuredBranch = trim((string) SystemSetting::getValue('github_branch', 'main')) ?: 'main';
        $pushedRef = (string) ($payload['ref'] ?? '');

        if ($pushedRef !== "refs/heads/{$configuredBranch}") {
            return response()->json(['status' => 'ignored', 'reason' => "Push was to {$pushedRef}, configured branch is {$configuredBranch}."]);
        }

        $result = $this->updater->runUpdate(null, 'github_webhook');

        return response()->json([
            'status' => $result['ok'] ? 'updated' : 'failed',
            'message' => $result['message'],
        ], $result['ok'] ? 200 : 500);
    }
}
