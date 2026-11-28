<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    <title>Signing in to {{ $websiteName }} — {{ $branding['platform_name'] ?? 'ShieldPass' }}</title>
    <style>
        :root { color-scheme: light; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #0f172a;
            color: #e2e8f0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.45);
        }
        .spinner {
            width: 44px;
            height: 44px;
            margin: 0 auto 1.25rem;
            border: 3px solid rgba(56, 189, 248, 0.25);
            border-top-color: #38bdf8;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 1.15rem; margin: 0 0 0.5rem; color: #f8fafc; }
        p { font-size: 0.92rem; color: #94a3b8; margin: 0 0 1.25rem; line-height: 1.5; }
        .meta {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            font-size: 0.82rem;
            color: #cbd5e1;
            margin-bottom: 1.25rem;
            word-break: break-all;
        }
        button {
            width: 100%;
            min-height: 48px;
            border: 0;
            border-radius: 10px;
            background: #0284c7;
            color: #ffffff;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: #0369a1; }
        button:focus-visible { outline: 3px solid #38bdf8; outline-offset: 2px; }
    </style>
</head>
<body>
    <main class="card">
        <div style="display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:1.25rem;">
            <img src="{{ $branding['logo_dark_url'] ?? '/brand/shieldpass-logo-dark.svg' }}" alt="{{ $branding['platform_name'] ?? 'ShieldPass' }}" style="height:34px;max-width:220px;width:auto;display:block;object-fit:contain;">
        </div>
        <div class="spinner" aria-hidden="true"></div>
        <h1>Authenticating with {{ $websiteName }}</h1>
        <p>Establishing a single-use, signed {{ $platformLabel ?? 'WordPress' }} session as <strong>{{ ! empty($wpUserLogin) ? $wpUserLogin . ' (' . $wpRole . ')' : $wpRole }}</strong>. Token expires in {{ $ttl }}s.</p>
        <div class="meta">{{ $websiteUrl }}</div>

        <form id="shieldpass-sso-form" method="POST" action="{{ $callbackUrl }}">
            <input type="hidden" name="shieldpass_token" value="{{ $token }}">
            <input type="hidden" name="shieldpass_site_key" value="{{ $siteKey }}">
            <button type="submit">Continue to {{ $adminLabel ?? 'WordPress Admin' }}</button>
        </form>
    </main>
    <script>
        (function () {
            var form = document.getElementById('shieldpass-sso-form');
            if (form) {
                form.submit();
            }
        })();
    </script>
</body>
</html>
