<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    <title>{{ $errorMessage ? 'cPanel Login Error' : 'Signing in to cPanel' }} — {{ $websiteName }} | {{ $branding['platform_name'] ?? 'ShieldPass' }}</title>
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
        .badge {
            width: 52px;
            height: 52px;
            margin: 0 auto 1.15rem;
            border-radius: 14px;
            background: #ff6c2c;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.15rem;
            letter-spacing: -0.04em;
        }
        .spinner {
            width: 40px;
            height: 40px;
            margin: 0 auto 1.15rem;
            border: 3px solid rgba(255, 108, 44, 0.25);
            border-top-color: #ff6c2c;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 1.15rem; margin: 0 0 0.5rem; color: #f8fafc; }
        p { font-size: 0.9rem; color: #94a3b8; margin: 0 0 1.25rem; line-height: 1.5; }
        .meta {
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            font-size: 0.82rem;
            color: #cbd5e1;
            margin-bottom: 1.25rem;
            word-break: break-all;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        }
        .error {
            background: rgba(244, 63, 94, 0.12);
            border: 1px solid rgba(244, 63, 94, 0.35);
            border-radius: 10px;
            padding: 0.9rem 1rem;
            font-size: 0.85rem;
            color: #fda4af;
            margin-bottom: 1.25rem;
            text-align: left;
            line-height: 1.5;
        }
        button {
            width: 100%;
            min-height: 46px;
            border: 0;
            border-radius: 10px;
            background: #ff6c2c;
            color: #ffffff;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: #ea580c; }
        button.secondary { background: #334155; }
        button.secondary:hover { background: #475569; }
        button:focus-visible { outline: 3px solid #fb923c; outline-offset: 2px; }
    </style>
</head>
<body>
    <main class="card">
        <div style="display:flex;align-items:center;justify-content:center;margin-bottom:1.15rem;">
            <img src="{{ $branding['logo_dark_url'] ?? '/brand/shieldpass-logo-dark.svg' }}" alt="{{ $branding['platform_name'] ?? 'ShieldPass' }}" style="height:32px;max-width:220px;width:auto;display:block;object-fit:contain;">
        </div>
        @if ($errorMessage)
            <div class="badge" aria-hidden="true">cP</div>
            <h1>Unable to Open cPanel</h1>
            <p>{{ $websiteName }}</p>
            <div class="error" role="alert">{{ $errorMessage }}</div>
            <button type="button" class="secondary" onclick="window.close()">Close Tab</button>
        @else
            <div class="spinner" aria-hidden="true"></div>
            <h1>Signing in to cPanel</h1>
            <p>Connecting to <strong>{{ $websiteName }}</strong> hosting control panel as <strong>{{ $cpanelUsername }}</strong>.</p>
            <div class="meta">{{ $cpanelHost }}</div>

            <form id="shieldpass-cpanel-form" method="POST" action="{{ $actionUrl }}" autocomplete="off">
                <input type="hidden" name="user" value="{{ $cpanelUsername }}">
                <input type="hidden" name="pass" value="{{ $cpanelPassword }}">
                <input type="hidden" name="goto_uri" value="/">
                <button type="submit">Continue to cPanel</button>
            </form>
        @endif
    </main>
    @if (! $errorMessage)
        <script>
            (function () {
                var form = document.getElementById('shieldpass-cpanel-form');
                if (form) {
                    form.submit();
                }
            })();
        </script>
    @endif
</body>
</html>
