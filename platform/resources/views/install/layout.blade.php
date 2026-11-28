<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <title>Install — ShieldPass</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #0f172a;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            padding: 2rem 1rem;
            line-height: 1.5;
        }
        .shell {
            max-width: 740px;
            margin: 0 auto;
        }
        .brand {
            text-align: center;
            color: #f8fafc;
            margin-bottom: 1.5rem;
        }
        .brand small {
            display: inline-block;
            font-size: 0.72rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #38bdf8;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }
        .brand h1 { margin: 0; font-size: 1.75rem; font-weight: 700; }
        .brand p { margin: 0.25rem 0 0; color: #94a3b8; font-size: 0.92rem; }
        .steps {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 0.5rem;
            list-style: none;
            padding: 0;
            margin: 0 0 1.5rem;
        }
        .steps li {
            background: rgba(255,255,255,0.08);
            color: #94a3b8;
            border-radius: 10px;
            padding: 0.6rem 0.75rem;
            font-size: 0.78rem;
            font-weight: 600;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.08);
        }
        .steps li.active {
            background: #0284c7;
            color: #fff;
            border-color: #38bdf8;
        }
        .steps li.done {
            background: rgba(16, 185, 129, 0.2);
            color: #6ee7b7;
            border-color: rgba(16, 185, 129, 0.4);
        }
        .card {
            background: #ffffff;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45);
        }
        h2 { margin: 0 0 0.5rem; font-size: 1.25rem; color: #0f172a; }
        .subtitle { margin: 0 0 1.5rem; color: #475569; font-size: 0.92rem; }
        .alert {
            padding: 0.85rem 1rem;
            border-radius: 10px;
            margin-bottom: 1.25rem;
            font-size: 0.9rem;
        }
        .alert-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .alert-success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .field { margin-block-end: 1.15rem; }
        .field label { display: block; font-size: 0.88rem; font-weight: 600; color: #1e293b; margin-block-end: 0.35rem; }
        .field input, .field select {
            width: 100%;
            font: inherit;
            font-size: max(1rem, 1em);
            min-height: 46px;
            padding: 0.6rem 0.85rem;
            border: 1px solid #94a3b8;
            border-radius: 10px;
            color: #0f172a;
            background: #fff;
        }
        .field input:focus-visible, .field select:focus-visible {
            outline: 3px solid #0284c7;
            outline-offset: 2px;
        }
        .hint { display: block; font-size: 0.8rem; color: #64748b; margin-top: 0.25rem; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; }
        .check-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.6rem 0.85rem;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.9rem;
        }
        .check-row:last-child { border-bottom: 0; }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
        }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-fail { background: #fee2e2; color: #991b1b; }
        .actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid #e2e8f0;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 46px;
            padding: 0 1.4rem;
            border-radius: 10px;
            font: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 0;
        }
        .btn-primary { background: #0f172a; color: #ffffff; }
        .btn-primary:hover { background: #0284c7; }
        .btn-secondary { background: #e2e8f0; color: #1e293b; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn:focus-visible { outline: 3px solid #0284c7; outline-offset: 2px; }
        .checkbox-line { display: flex; align-items: center; gap: 0.6rem; margin-top: 0.5rem; }
        .checkbox-line input { width: 20px; height: 20px; min-height: 20px; accent-color: #0284c7; }
        .checkbox-line label { margin: 0; font-weight: 500; }
    </style>
</head>
<body>
    <div class="shell">
        <header class="brand">
            <img src="{{ $branding['logo_dark_url'] ?? '/brand/shieldpass-logo-dark.svg' }}" alt="{{ $branding['platform_name'] ?? 'ShieldPass' }}" style="height:40px;max-width:240px;width:auto;margin:0 auto 12px;display:block;object-fit:contain;">
            <small>Production Installer</small>
            <h1>{{ $branding['platform_name'] ?? 'ShieldPass' }} Platform Setup</h1>
            <p>{{ $branding['tagline'] ?? 'Passwordless WordPress, WooCommerce &amp; cPanel SSO Control Plane' }}</p>
        </header>

        <nav aria-label="Installation progress">
            <ol class="steps">
                <li class="{{ $step === 1 ? 'active' : ($step > 1 ? 'done' : '') }}" @if($step === 1) aria-current="step" @endif>1. Server Check</li>
                <li class="{{ $step === 2 ? 'active' : ($step > 2 ? 'done' : '') }}" @if($step === 2) aria-current="step" @endif>2. Environment &amp; DB</li>
                <li class="{{ $step === 3 ? 'active' : ($step > 3 ? 'done' : '') }}" @if($step === 3) aria-current="step" @endif>3. Migrations</li>
                <li class="{{ $step === 4 ? 'active' : '' }}" @if($step === 4) aria-current="step" @endif>4. Super Admin</li>
            </ol>
        </nav>

        <main class="card">
            @if(session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-error" role="alert">
                    <strong>Please review the following:</strong>
                    <ul style="margin: 0.4rem 0 0 1.25rem; padding: 0;">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
