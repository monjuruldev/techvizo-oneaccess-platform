<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\WordPressConnectorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OneClickLoginController extends Controller
{
    public function __construct(
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Issue a single-use signed login token and render an auto-submitting POST handoff form.
     * Using POST keeps tokens completely out of browser URLs, server access logs, and Referer headers.
     */
    public function launch(Request $request, Website $website): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $handoff = $this->connector->issueLoginToken($user, $website, $request);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if (($handoff['mode'] ?? 'post_handoff') === 'redirect' && ! empty($handoff['redirect_url'])) {
            return redirect()
                ->away((string) $handoff['redirect_url'])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache')
                ->header('Referrer-Policy', 'no-referrer');
        }

        return response()
            ->view('sso.handoff', [
                'websiteName' => $website->name,
                'websiteUrl' => $website->url,
                'platformLabel' => $handoff['platform_label'] ?? $website->platformLabel(),
                'adminLabel' => $handoff['admin_label'] ?? $website->adminLabel(),
                'callbackUrl' => $handoff['callback_url'],
                'token' => $handoff['token'],
                'siteKey' => $website->site_key,
                'wpRole' => $handoff['wp_role'],
                'wpUserLogin' => $handoff['wp_user_login'] ?? null,
                'ttl' => $handoff['ttl'],
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Launch an authenticated cPanel hosting session for the website.
     * Supports:
     *  - whm_token:   True 1-click passwordless SSO via WHM API 1 create_user_session
     *  - credentials: Encrypted credential auto-POST handoff to {cpanel_url}/login/
     *  - url_only:    Audited direct redirect to the configured cPanel portal URL
     */
    public function launchCpanel(Request $request, Website $website): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canLoginCpanelFor($website)) {
            $this->audit->log(
                'security',
                'cpanel.login_denied',
                "{$user->email} was denied cPanel login for {$website->name}.",
                [
                    'actor_id' => $user->id,
                    'website_id' => $website->id,
                    'project_id' => $website->project_id,
                    'company_id' => $website->company_id,
                    'branch_id' => $website->branch_id,
                ],
                'warning',
                'failure',
                $request
            );

            abort(403, 'You are not authorized to launch cPanel login for this website.');
        }

        $mode = (string) ($website->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS);

        // Mode 1: Direct cPanel Portal Link (URL only)
        if ($mode === Website::CPANEL_AUTH_URL_ONLY) {
            $portalUrl = trim((string) ($website->cpanel_url ?? ''));
            if (! $this->isSafeHttpUrl($portalUrl)) {
                return $this->cpanelErrorView($website, 'Configured cPanel URL is invalid. Please update it to start with https:// or http://.', 422);
            }

            $this->audit->log(
                'sso',
                'cpanel.login_launched',
                "{$user->email} opened cPanel portal for {$website->name} (url_only).",
                [
                    'actor_id' => $user->id,
                    'website_id' => $website->id,
                    'project_id' => $website->project_id,
                    'company_id' => $website->company_id,
                    'branch_id' => $website->branch_id,
                    'metadata' => [
                        'mode' => $mode,
                        'cpanel_host' => $website->cpanelHostLabel(),
                    ],
                ],
                'info',
                'success',
                $request
            );

            return redirect()
                ->away($portalUrl)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Referrer-Policy', 'no-referrer');
        }

        // Mode 2: WHM API 1 Single-Use SSO Session (create_user_session)
        if ($mode === Website::CPANEL_AUTH_WHM_TOKEN) {
            $whmBase = rtrim(trim((string) ($website->cpanel_whm_url ?? '')), '/');
            $whmUser = trim((string) ($website->cpanel_whm_username ?? ''));
            try {
                $whmToken = trim((string) ($website->cpanel_whm_api_token ?? ''));
            } catch (\Throwable) {
                $whmToken = '';
            }
            $cpUser = trim((string) ($website->cpanel_username ?? ''));

            if (! $this->isSafeHttpUrl($whmBase) || $whmUser === '' || $whmToken === '' || $cpUser === '') {
                return $this->cpanelErrorView($website, 'WHM API SSO is incomplete. Verify WHM URL, WHM Username, WHM API Token, and cPanel Username.', 422);
            }

            $endpoint = $whmBase.'/json-api/create_user_session';
            $timeout = max(5, (int) config('shieldpass.security.http_timeout_seconds', 15));

            try {
                $response = Http::timeout($timeout)
                    ->acceptJson()
                    ->withHeaders([
                        'Authorization' => "whm {$whmUser}:{$whmToken}",
                    ])
                    ->get($endpoint, [
                        'api.version' => 1,
                        'user' => $cpUser,
                        'service' => 'cpaneld',
                    ]);
            } catch (\Throwable $e) {
                $this->audit->log(
                    'sso',
                    'cpanel.login_failed',
                    "WHM SSO connection failed for {$website->name}: {$e->getMessage()}",
                    [
                        'actor_id' => $user->id,
                        'website_id' => $website->id,
                        'project_id' => $website->project_id,
                        'company_id' => $website->company_id,
                        'branch_id' => $website->branch_id,
                        'metadata' => ['mode' => $mode],
                    ],
                    'warning',
                    'failure',
                    $request
                );

                return $this->cpanelErrorView($website, 'Could not connect to WHM server: '.$e->getMessage(), 502);
            }

            $json = $response->json();
            $sessionUrl = is_array($json) ? trim((string) ($json['data']['url'] ?? '')) : '';
            $resultOk = is_array($json) && (int) ($json['metadata']['result'] ?? 0) === 1;

            if (! $response->successful() || ! $resultOk || ! $this->isSafeHttpUrl($sessionUrl)) {
                $reason = is_array($json) ? trim((string) ($json['metadata']['reason'] ?? '')) : '';
                if ($reason === '') {
                    $reason = "WHM API returned HTTP {$response->status()} without a valid session URL.";
                }

                $this->audit->log(
                    'sso',
                    'cpanel.login_failed',
                    "WHM SSO session creation rejected for {$website->name}: {$reason}",
                    [
                        'actor_id' => $user->id,
                        'website_id' => $website->id,
                        'project_id' => $website->project_id,
                        'company_id' => $website->company_id,
                        'branch_id' => $website->branch_id,
                        'metadata' => ['mode' => $mode, 'http_status' => $response->status()],
                    ],
                    'warning',
                    'failure',
                    $request
                );

                return $this->cpanelErrorView($website, "WHM API rejected SSO session: {$reason}", 502);
            }

            $this->audit->log(
                'sso',
                'cpanel.login_launched',
                "{$user->email} launched 1-click WHM cPanel SSO session for {$website->name} (user: {$cpUser}).",
                [
                    'actor_id' => $user->id,
                    'website_id' => $website->id,
                    'project_id' => $website->project_id,
                    'company_id' => $website->company_id,
                    'branch_id' => $website->branch_id,
                    'metadata' => [
                        'mode' => $mode,
                        'cpanel_username' => $cpUser,
                        'cpanel_host' => $website->cpanelHostLabel(),
                    ],
                ],
                'info',
                'success',
                $request
            );

            return redirect()
                ->away($sessionUrl)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                ->header('Pragma', 'no-cache')
                ->header('Referrer-Policy', 'no-referrer');
        }

        // Mode 3: Encrypted Credentials Auto-POST Handoff to {cpanel_url}/login/
        $postUrl = $website->resolvedCpanelLoginPostUrl();
        $cpUser = trim((string) ($website->cpanel_username ?? ''));
        try {
            $cpPass = (string) ($website->cpanel_password ?? '');
        } catch (\Throwable) {
            $cpPass = '';
        }

        if ($postUrl === null || $cpUser === '' || $cpPass === '') {
            return $this->cpanelErrorView($website, 'cPanel login credentials are incomplete. Verify cPanel URL, Username, and Password.', 422);
        }

        $this->audit->log(
            'sso',
            'cpanel.login_launched',
            "{$user->email} launched cPanel auto-login handoff for {$website->name} (user: {$cpUser}).",
            [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'company_id' => $website->company_id,
                'branch_id' => $website->branch_id,
                'metadata' => [
                    'mode' => $mode,
                    'cpanel_username' => $cpUser,
                    'cpanel_host' => $website->cpanelHostLabel(),
                ],
            ],
            'info',
            'success',
            $request
        );

        return response()
            ->view('sso.cpanel-handoff', [
                'websiteName' => $website->name,
                'cpanelHost' => $website->cpanelHostLabel() ?: $website->cpanel_url,
                'actionUrl' => $postUrl,
                'cpanelUsername' => $cpUser,
                'cpanelPassword' => $cpPass,
                'errorMessage' => null,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function isSafeHttpUrl(string $url): bool
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['https', 'http'], true);
    }

    private function cpanelErrorView(Website $website, string $message, int $status = 502): Response
    {
        return response()
            ->view('sso.cpanel-handoff', [
                'websiteName' => $website->name,
                'cpanelHost' => $website->cpanelHostLabel() ?: ($website->cpanel_url ?: $website->url),
                'actionUrl' => null,
                'cpanelUsername' => null,
                'cpanelPassword' => null,
                'errorMessage' => $message,
            ], $status)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
