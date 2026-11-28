<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    <title>{{ $branding['platform_name'] ?? 'ShieldPass' }} — Shopify App</title>
    @if(!empty($appBridgeClientId))
        <meta name="shopify-api-key" content="{{ $appBridgeClientId }}">
        <script src="https://cdn.shopify.com/shopifycloud/app-bridge.js"></script>
    @endif
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: #f4f4f5;
            color: #18181b;
            font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", sans-serif;
            padding: 24px 16px;
        }
        .wrap { max-width: 780px; margin: 0 auto; }
        .card {
            background: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            margin-bottom: 16px;
        }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; border-bottom: 1px solid #f4f4f5; padding-bottom: 16px; margin-bottom: 18px; }
        .badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .badge-ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .badge-warn { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .badge-err { background: #fff1f2; color: #9f1239; border: 1px solid #fecdd3; }
        h1 { margin: 0; font-size: 18px; font-weight: 700; color: #09090b; }
        h2 { margin: 0 0 12px; font-size: 14px; font-weight: 700; color: #18181b; }
        p { margin: 0; font-size: 13px; color: #52525b; line-height: 1.55; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-top: 16px; }
        .stat { background: #fafafa; border: 1px solid #e4e4e7; border-radius: 12px; padding: 12px 14px; }
        .stat-label { font-size: 11px; font-weight: 600; color: #71717a; text-transform: uppercase; letter-spacing: 0.04em; }
        .stat-val { font-size: 14px; font-weight: 700; color: #09090b; margin-top: 4px; word-break: break-word; }
        .banner { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; border-radius: 12px; padding: 12px 14px; font-size: 13px; font-weight: 500; margin-bottom: 16px; }
        .err-box { background: #fff1f2; border: 1px solid #fda4af; color: #9f1239; border-radius: 12px; padding: 14px; font-size: 13px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 10px; background: #09090b; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600; }
        .btn:hover { background: #27272a; }
        table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #f4f4f5; }
        th { color: #71717a; font-weight: 600; font-size: 11px; text-transform: uppercase; }
        code { background: #f4f4f5; padding: 2px 6px; border-radius: 6px; font-size: 12px; }
    </style>
</head>
<body>
    <main class="wrap">
        <section class="card">
            <div class="header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <img src="{{ $branding['logo_light_url'] ?? '/brand/shieldpass-logo-light.svg' }}" alt="{{ $branding['platform_name'] ?? 'ShieldPass' }}" style="height:30px;max-width:210px;width:auto;object-fit:contain;">
                </div>
                @if($website && $website->connection_status === 'connected')
                    <span class="badge badge-ok">● Connected to {{ $branding['platform_name'] ?? 'ShieldPass' }}</span>
                @elseif($website)
                    <span class="badge badge-warn">● {{ ucfirst($website->connection_status) }}</span>
                @elseif(empty($appBridgeClientId))
                    <span class="badge badge-err">Not Connected</span>
                @endif
            </div>

            @if($installedJustNow)
                <div class="banner">
                    ShieldPass Connect was successfully installed on <strong>{{ $shopDomain }}</strong>. Store telemetry and real-time webhooks are active.
                </div>
            @endif

            @if($errorMessage)
                <div class="err-box">{{ $errorMessage }}</div>
            @elseif($website)
                <h1>{{ $website->name }}</h1>
                <p style="margin-top:4px;">Connected Shopify store managed centrally through {{ $branding['platform_name'] ?? 'ShieldPass' }} access governance &amp; audit logging.</p>

                <div class="grid">
                    <div class="stat">
                        <div class="stat-label">Shop Domain</div>
                        <div class="stat-val">{{ $website->shopifyStoreDomain() ?: $shopDomain }}</div>
                    </div>
                    <div class="stat">
                        <div class="stat-label">Shopify Plan</div>
                        <div class="stat-val">{{ $website->platformConfigValue('plan_name', 'Shopify') }}</div>
                    </div>
                    <div class="stat">
                        <div class="stat-label">Workspace Scope</div>
                        <div class="stat-val">
                            {{ $website->company?->name ?? 'Global Server' }}
                            @if($website->branch) · {{ $website->branch->name }} @endif
                        </div>
                    </div>
                    <div class="stat">
                        <div class="stat-label">Active Webhooks</div>
                        <div class="stat-val">{{ count((array) $website->platformConfigValue('webhooks', [])) }} subscribed</div>
                    </div>
                </div>

                <div style="margin-top:18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                    <p>To manage employee access roles, Collaborator codes, or Multipass SSO, open this store in {{ $branding['platform_name'] ?? 'ShieldPass' }}:</p>
                    <a href="{{ route('websites.show', $website) }}" target="_blank" rel="noopener noreferrer" class="btn">
                        Open in {{ $branding['platform_name'] ?? 'ShieldPass' }} &rarr;
                    </a>
                </div>
            @elseif(!empty($appBridgeClientId))
                <h1>Open {{ $branding['platform_name'] ?? 'ShieldPass' }} in Shopify Admin</h1>
                <p style="margin-top:6px;">Use the ShieldPass Connect app in Shopify Admin to view the store’s connection and activity.</p>
                @if($shopDomain !== '')
                    <p style="margin-top:12px;"><a class="btn" href="https://{{ $shopDomain }}/admin" target="_top">Open Shopify Admin</a></p>
                @endif
            @else
                <h1>Connect Your Shopify Store</h1>
                <p style="margin-top:6px;">
                    This Shopify store ({{ $shopDomain ?: 'unknown domain' }}) is not linked to a {{ $branding['platform_name'] ?? 'ShieldPass' }} workspace yet.
                    Ask your administrator for a 1-click {{ $branding['platform_name'] ?? 'ShieldPass' }} Shopify install link or install via <code>{{ rtrim((string) config('app.url'), '/') }}/shopify/install?shop={{ $shopDomain ?: 'your-store.myshopify.com' }}</code>.
                </p>
            @endif
        </section>

        @if($website && $recentLogs->count() > 0)
            <section class="card">
                <h2>Recent {{ $branding['platform_name'] ?? 'ShieldPass' }} Activity ({{ $recentLogs->count() }})</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Event</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentLogs as $log)
                            <tr>
                                <td style="white-space:nowrap;color:#71717a;">{{ $log->created_at?->format('M j, H:i') }}</td>
                                <td><code>{{ $log->event }}</code></td>
                                <td>{{ $log->message }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    </main>
@if(!empty($appBridgeClientId))
    <script>
        (async () => {
            if (window.top === window.self) return;
            try {
                const token = await window.shopify.idToken();
                const response = await fetch(location.pathname + location.search, {
                    headers: { Authorization: 'Bearer ' + token },
                    credentials: 'omit',
                    cache: 'no-store',
                });
                if (!response.ok) throw new Error('Unable to verify Shopify session');
                const documentWithStore = new DOMParser().parseFromString(await response.text(), 'text/html');
                const store = documentWithStore.querySelector('main');
                if (store) document.querySelector('main').replaceWith(store);
            } catch {
                const error = document.createElement('p');
                error.setAttribute('role', 'alert');
                error.textContent = '{{ addslashes($branding['platform_name'] ?? 'ShieldPass') }} could not verify this Shopify session. Reopen the app in Shopify Admin.';
                document.querySelector('main').append(error);
            }
        })();
    </script>
@endif
</body>
</html>
