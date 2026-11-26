<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Website;
use App\Services\WordPressConnectorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

class OneClickLoginController extends Controller
{
    public function __construct(private readonly WordPressConnectorService $connector) {}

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

        return response()
            ->view('sso.handoff', [
                'websiteName' => $website->name,
                'websiteUrl' => $website->url,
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
}
