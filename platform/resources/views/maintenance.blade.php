<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    <title>{{ $title }} — {{ $branding['platform_name'] ?? 'ShieldPass' }}</title>
    @include('partials.typography')
    <style>
        :root {
            color-scheme: light;
            --canvas: #f4f4f5;
            --surface: #ffffff;
            --obsidian: #09090b;
            --ink: #09090b;
            --muted: #52525b;
            --subtle: #71717a;
            --border: #e4e4e7;
            --soft: #fafafa;
            --sky: #0284c7;
            --amber: #f59e0b;
            --amber-soft: #fffbeb;
            --amber-border: #fde68a;
            --amber-ink: #92400e;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background-color: var(--canvas);
            color: var(--ink);
            font-family: var(--font-sans);
            -webkit-font-smoothing: antialiased;
        }
        .shell {
            width: 100%;
            max-width: 720px;
            animation: card-enter 420ms cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .preview-ribbon {
            margin-bottom: 0.9rem;
            border-radius: 14px;
            border: 1px solid #bae6fd;
            background-color: #f0f9ff;
            color: #075985;
            padding: 0.6875rem 1rem;
            font-size: 0.8125rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .card {
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 22px 50px -28px rgba(9, 9, 11, 0.16);
        }
        .top-bar {
            background-color: var(--obsidian);
            color: #ffffff;
            padding: 1.25rem 2rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand-lockup {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }
        .brand-lockup img.brand-logo-img {
            height: 36px;
            width: auto;
            max-width: 230px;
            object-fit: contain;
            display: block;
        }
        .brand-lockup img.brand-icon-img {
            height: 36px;
            width: 36px;
            border-radius: 10px;
            object-fit: contain;
            display: block;
        }
        .brand-text-wrap {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .brand-name {
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #ffffff;
        }
        .brand-sub {
            font-size: 0.72rem;
            color: #a1a1aa;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            border-radius: 9999px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            background-color: rgba(255, 255, 255, 0.08);
            color: #fef3c7;
            padding: 0.4rem 0.85rem;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }
        .beacon-wrap {
            position: relative;
            width: 10px;
            height: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .beacon-ring {
            position: absolute;
            inset: -3px;
            border-radius: 9999px;
            border: 1.5px solid var(--amber);
            animation: beacon-pulse 2.2s cubic-bezier(0.24, 0, 0.38, 1) infinite;
        }
        .beacon-dot {
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            background-color: var(--amber);
        }
        .progress-track {
            position: relative;
            height: 3px;
            width: 100%;
            background-color: #27272a;
            overflow: hidden;
        }
        .progress-fill {
            position: absolute;
            top: 0;
            left: 0;
            bottom: 0;
            background-color: #38bdf8;
            transition: width 600ms ease;
        }
        .progress-indeterminate {
            position: absolute;
            top: 0;
            bottom: 0;
            width: 34%;
            background-color: #38bdf8;
            animation: bar-slide 2.1s cubic-bezier(0.65, 0, 0.35, 1) infinite;
        }
        .card-body {
            padding: 2.25rem;
        }
        .section-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.09em;
            color: var(--sky);
            margin: 0 0 0.6rem;
        }
        .gear-spin {
            width: 15px;
            height: 15px;
            animation: slow-spin 9s linear infinite;
        }
        h1 {
            margin: 0 0 0.7rem;
            font-size: clamp(1.55rem, 3vw, 2.05rem);
            line-height: 1.18;
            letter-spacing: -0.025em;
            font-weight: 800;
            color: var(--ink);
        }
        .message {
            margin: 0;
            font-size: 0.96rem;
            line-height: 1.65;
            color: var(--muted);
            white-space: pre-line;
        }
        .countdown-box {
            margin-top: 1.75rem;
            border-radius: 18px;
            border: 1px solid var(--border);
            background-color: var(--soft);
            padding: 1.35rem;
        }
        .countdown-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        .countdown-title {
            margin: 0;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--subtle);
        }
        .countdown-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.75rem;
        }
        .cd-tile {
            background-color: #ffffff;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 1rem 0.5rem;
            text-align: center;
            box-shadow: 0 2px 6px rgba(9, 9, 11, 0.03);
            transition: transform 180ms ease, border-color 180ms ease;
        }
        .cd-tile.is-ticking {
            border-color: #bae6fd;
            transform: translateY(-1px);
        }
        .cd-num {
            display: inline-block;
            font-family: var(--font-heading);
            font-variant-numeric: tabular-nums;
            font-size: clamp(1.75rem, 4.2vw, 2.4rem);
            line-height: 1;
            font-weight: 800;
            color: var(--obsidian);
            letter-spacing: -0.03em;
        }
        .cd-num.tick-pop {
            animation: digit-pop 240ms cubic-bezier(0.22, 1, 0.36, 1);
        }
        .cd-unit {
            display: block;
            margin-top: 0.45rem;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.09em;
            color: var(--subtle);
        }
        .cd-summary {
            margin: 1rem 0 0;
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--muted);
            text-align: center;
        }
        .manual-status-box {
            margin-top: 1.75rem;
            border-radius: 16px;
            border: 1px solid var(--amber-border);
            background-color: var(--amber-soft);
            padding: 1.15rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .meta-grid {
            margin-top: 1.35rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 0.75rem;
        }
        .meta-item {
            border-radius: 12px;
            border: 1px solid #f4f4f5;
            background-color: var(--soft);
            padding: 0.85rem 1rem;
        }
        .meta-label {
            display: block;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--subtle);
        }
        .meta-val {
            display: block;
            margin-top: 0.25rem;
            font-size: 0.83rem;
            font-weight: 600;
            color: var(--ink);
        }
        .actions {
            margin-top: 1.65rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding-top: 1.35rem;
            border-top: 1px solid #f4f4f5;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 42px;
            border-radius: 12px;
            padding: 0 1.15rem;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background-color 150ms ease, transform 150ms ease, border-color 150ms ease;
        }
        .btn:active { transform: scale(0.98); }
        .btn-primary {
            background-color: var(--obsidian);
            color: #ffffff;
        }
        .btn-primary:hover { background-color: #27272a; }
        .btn-secondary {
            background-color: #ffffff;
            color: #18181b;
            border-color: #d4d4d8;
        }
        .btn-secondary:hover { background-color: #f4f4f5; }
        .footer-note {
            margin-top: 1.15rem;
            text-align: center;
            font-size: 0.75rem;
            color: var(--subtle);
        }

        @keyframes card-enter {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes beacon-pulse {
            0% { transform: scale(0.9); opacity: 0.9; }
            70%, 100% { transform: scale(2.15); opacity: 0; }
        }
        @keyframes bar-slide {
            0% { transform: translateX(-110%); }
            100% { transform: translateX(310%); }
        }
        @keyframes slow-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        @keyframes digit-pop {
            0% { opacity: 0.65; transform: scale(0.94); }
            100% { opacity: 1; transform: scale(1); }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
        @media (max-width: 520px) {
            .top-bar, .card-body { padding: 1.4rem; }
            .countdown-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
@php
    $platformName = $branding['platform_name'] ?? 'ShieldPass';
    $orgName = $branding['organisation_name'] ?? $platformName;
    $hasCustomLogoDark = ! empty($branding['has_custom_logo_dark']);
    $hasCustomLogoLight = ! empty($branding['has_custom_logo_light']);
    $hasCustomIcon = ! empty($branding['has_custom_icon']);
    $isDefaultName = ! empty($branding['has_builtin_lockup'])
        || in_array(strtolower(trim((string) $platformName)), ['', 'shieldpass', 'shieldpax'], true);
    $useLightHeader = !$hasCustomLogoDark && $hasCustomLogoLight;
@endphp
<main class="shell">
    @if(!empty($is_preview))
        <div class="preview-ribbon" role="status">
            <span>Preview Mode — Normal visitors still access the portal normally</span>
            <a href="{{ route('settings.index') }}" style="color:#0369a1;text-decoration:underline;">Back to Settings</a>
        </div>
    @endif

    <section class="card" aria-labelledby="maintenance-title">
        <!-- Architectural Header (adapts surface automatically for dark or light custom logo) -->
        <div class="top-bar" @if($useLightHeader) style="background-color:#ffffff;color:#09090b;border-bottom:1px solid #e4e4e7;" @endif>
            <div class="brand-lockup">
                @if($hasCustomLogoDark || $hasCustomLogoLight)
                    <img
                        src="{{ $hasCustomLogoDark ? $branding['logo_dark_url'] : $branding['logo_light_url'] }}"
                        alt="{{ $platformName }}"
                        class="brand-logo-img"
                    >
                @elseif($isDefaultName && !$hasCustomIcon)
                    <img
                        src="{{ $branding['logo_dark_url'] ?? '/brand/shieldpass-logo-dark.svg' }}"
                        alt="{{ $platformName }}"
                        class="brand-logo-img"
                    >
                @else
                    <img
                        src="{{ $branding['icon_url'] ?? '/brand/shieldpass-icon.svg' }}"
                        alt="{{ $platformName }}"
                        class="brand-icon-img"
                    >
                    <div class="brand-text-wrap">
                        <span class="brand-name">{{ $platformName }}</span>
                        @if($orgName && $orgName !== $platformName)
                            <span class="brand-sub">{{ $orgName }}</span>
                        @endif
                    </div>
                @endif
            </div>

            <span class="status-pill" @if($useLightHeader) style="background-color:#fffbeb;border-color:#fde68a;color:#92400e;" @endif>
                <span class="beacon-wrap" aria-hidden="true">
                    <span class="beacon-ring"></span>
                    <span class="beacon-dot"></span>
                </span>
                <span>{{ $window_label ?? 'Under Maintenance' }}</span>
            </span>
        </div>

        <!-- Animated Progress Strip -->
        <div class="progress-track" aria-hidden="true">
            @if(!empty($countdown_target_epoch_ms) && !empty($starts_at_epoch_ms))
                <div class="progress-fill" id="window-progress-bar" style="width: 12%;"></div>
            @else
                <div class="progress-indeterminate"></div>
            @endif
        </div>

        <div class="card-body">
            <p class="section-eyebrow">
                <svg class="gear-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                <span>System Status Notice</span>
            </p>

            <h1 id="maintenance-title">{{ $title }}</h1>
            <p class="message">{{ $message }}</p>

            @if(!empty($countdown_target_iso))
                <div
                    class="countdown-box"
                    id="countdown-widget"
                    data-target="{{ $countdown_target_iso }}"
                    data-target-epoch="{{ $countdown_target_epoch_ms ?? '' }}"
                    data-start-epoch="{{ $starts_at_epoch_ms ?? '' }}"
                    data-server-now="{{ $server_now_iso ?? '' }}"
                    data-server-now-epoch="{{ $server_now_epoch_ms ?? '' }}"
                    data-tz="{{ $timezone ?? 'UTC' }}"
                    data-preview="{{ !empty($is_preview) ? '1' : '0' }}"
                >
                    <div class="countdown-header">
                        <p class="countdown-title">{{ $countdown_label ?? 'Time Remaining Until Resume' }}</p>
                    </div>
                    <div class="countdown-grid" role="timer" aria-label="Maintenance countdown">
                        <div class="cd-tile">
                            <span class="cd-num" id="cd-days">00</span>
                            <span class="cd-unit">Days</span>
                        </div>
                        <div class="cd-tile">
                            <span class="cd-num" id="cd-hours">00</span>
                            <span class="cd-unit">Hours</span>
                        </div>
                        <div class="cd-tile">
                            <span class="cd-num" id="cd-minutes">00</span>
                            <span class="cd-unit">Minutes</span>
                        </div>
                        <div class="cd-tile is-ticking">
                            <span class="cd-num" id="cd-seconds">00</span>
                            <span class="cd-unit">Seconds</span>
                        </div>
                    </div>
                    <p class="cd-summary" id="cd-summary" aria-live="polite">
                        Target completion:
                        <time datetime="{{ $countdown_target_iso }}">{{ $ends_at_formatted ?? $countdown_target_iso }}</time>
                    </p>
                </div>
            @else
                <div class="manual-status-box">
                    <div>
                        <p style="margin:0;font-size:0.85rem;font-weight:700;color:#92400e;">
                            Maintenance Currently Underway
                        </p>
                        <p style="margin:0.2rem 0 0;font-size:0.78rem;color:#78350f;">
                            Services will restore automatically once engineers verify system stability.
                        </p>
                    </div>
                    <span class="cd-summary" style="margin:0;color:#92400e;font-weight:700;">HTTP 503</span>
                </div>
            @endif

            @if(!empty($starts_at_formatted) || !empty($ends_at_formatted))
                <div class="meta-grid">
                    @if(!empty($starts_at_formatted))
                        <div class="meta-item">
                            <span class="meta-label">Window Start</span>
                            <time class="meta-val" datetime="{{ $starts_at_iso ?? '' }}" data-local-time="{{ $starts_at_iso ?? '' }}">
                                {{ $starts_at_formatted }}
                            </time>
                        </div>
                    @endif
                    @if(!empty($ends_at_formatted))
                        <div class="meta-item">
                            <span class="meta-label">Scheduled Completion</span>
                            <time class="meta-val" datetime="{{ $ends_at_iso ?? '' }}" data-local-time="{{ $ends_at_iso ?? '' }}">
                                {{ $ends_at_formatted }}
                            </time>
                        </div>
                    @endif
                </div>
            @endif

            <div class="actions">
                <button type="button" id="refresh-status-btn" class="btn btn-primary">
                    Check Availability Now
                </button>
                @if(!empty($support_email))
                    <a href="mailto:{{ $support_email }}" class="btn btn-secondary">
                        Contact Support ({{ $support_email }})
                    </a>
                @endif
            </div>
        </div>
    </section>

    <p class="footer-note">
        {{ $orgName }} • Reference Timezone: {{ $timezone ?? 'UTC' }}
    </p>
</main>

<script>
(() => {
    const refreshBtn = document.getElementById('refresh-status-btn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => window.location.reload());
    }

    // Display start/end times in visitor's local timezone via Intl.DateTimeFormat
    document.querySelectorAll('time[data-local-time]').forEach((el) => {
        const iso = el.getAttribute('data-local-time');
        if (!iso) return;
        try {
            const dt = new Date(iso);
            if (!Number.isNaN(dt.getTime())) {
                el.textContent = new Intl.DateTimeFormat(undefined, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                    timeZoneName: 'short',
                }).format(dt);
            }
        } catch {
            // Keep server-rendered formatted timestamp
        }
    });

    const box = document.getElementById('countdown-widget');
    if (!box) return;

    const targetIso = box.getAttribute('data-target') || '';
    const targetEpochAttr = Number(box.getAttribute('data-target-epoch') || '');
    const startEpochAttr = Number(box.getAttribute('data-start-epoch') || '');
    const serverNowIso = box.getAttribute('data-server-now') || '';
    const serverNowEpochAttr = Number(box.getAttribute('data-server-now-epoch') || '');
    const tz = box.getAttribute('data-tz') || 'UTC';
    const isPreview = box.getAttribute('data-preview') === '1';

    const elDays = document.getElementById('cd-days');
    const elHours = document.getElementById('cd-hours');
    const elMinutes = document.getElementById('cd-minutes');
    const elSeconds = document.getElementById('cd-seconds');
    const elSummary = document.getElementById('cd-summary');
    const progressEl = document.getElementById('window-progress-bar');

    const pad = (n) => String(Math.max(0, Math.floor(n))).padStart(2, '0');
    const hasTemporal = typeof globalThis.Temporal !== 'undefined' && typeof globalThis.Temporal.Instant === 'function';
    const hasDurationFormat = typeof Intl !== 'undefined' && typeof Intl.DurationFormat === 'function';

    const serverNowMs = Number.isFinite(serverNowEpochAttr) && serverNowEpochAttr > 0
        ? serverNowEpochAttr
        : Date.parse(serverNowIso);
    const clockOffsetMs = Number.isFinite(serverNowMs) ? (serverNowMs - Date.now()) : 0;

    const targetEpochMs = Number.isFinite(targetEpochAttr) && targetEpochAttr > 0
        ? targetEpochAttr
        : Date.parse(targetIso);

    let targetZoned = null;
    if (hasTemporal && targetIso) {
        try {
            targetZoned = globalThis.Temporal.Instant.from(targetIso).toZonedDateTimeISO(tz);
        } catch {
            targetZoned = null;
        }
    }

    let reloadScheduled = false;
    const prevVals = { d: null, h: null, m: null, s: null };

    const updateDigit = (el, key, value) => {
        if (!el) return;
        const formatted = pad(value);
        if (prevVals[key] !== formatted) {
            prevVals[key] = formatted;
            el.textContent = formatted;
            el.classList.remove('tick-pop');
            void el.offsetWidth;
            el.classList.add('tick-pop');
        }
    };

    const formatReadableDuration = (days, hours, minutes, seconds) => {
        if (hasDurationFormat) {
            try {
                return new Intl.DurationFormat(undefined, { style: 'long' }).format({ days, hours, minutes, seconds });
            } catch {
                // Fallback below
            }
        }
        return `${days}d ${pad(hours)}h ${pad(minutes)}m ${pad(seconds)}s`;
    };

    const tick = () => {
        const nowEpochMs = Math.round(Date.now() + clockOffsetMs);
        let days = 0, hours = 0, minutes = 0, seconds = 0, totalRemainingSec = 0;

        if (targetZoned) {
            try {
                const nowZoned = globalThis.Temporal.Instant.fromEpochMilliseconds(nowEpochMs).toZonedDateTimeISO(tz);
                if (globalThis.Temporal.ZonedDateTime.compare(nowZoned, targetZoned) >= 0) {
                    totalRemainingSec = 0;
                } else {
                    const dur = nowZoned.until(targetZoned, { largestUnit: 'day', smallestUnit: 'second' });
                    days = dur.days;
                    hours = dur.hours;
                    minutes = dur.minutes;
                    seconds = dur.seconds;
                    totalRemainingSec = Math.max(0, Math.floor((targetEpochMs - nowEpochMs) / 1000));
                }
            } catch {
                targetZoned = null;
            }
        }

        if (!targetZoned && Number.isFinite(targetEpochMs)) {
            totalRemainingSec = Math.max(0, Math.floor((targetEpochMs - nowEpochMs) / 1000));
            days = Math.floor(totalRemainingSec / 86400);
            hours = Math.floor((totalRemainingSec % 86400) / 3600);
            minutes = Math.floor((totalRemainingSec % 3600) / 60);
            seconds = totalRemainingSec % 60;
        }

        updateDigit(elDays, 'd', days);
        updateDigit(elHours, 'h', hours);
        updateDigit(elMinutes, 'm', minutes);
        updateDigit(elSeconds, 's', seconds);

        if (progressEl && Number.isFinite(startEpochAttr) && Number.isFinite(targetEpochMs) && targetEpochMs > startEpochAttr) {
            const pct = Math.min(100, Math.max(4, ((nowEpochMs - startEpochAttr) / (targetEpochMs - startEpochAttr)) * 100));
            progressEl.style.width = `${pct.toFixed(1)}%`;
        }

        if (totalRemainingSec <= 0) {
            if (elSummary) {
                elSummary.textContent = isPreview
                    ? 'Preview countdown finished — normal visitors will automatically regain access.'
                    : 'Maintenance window complete — restoring access now…';
            }
            if (!isPreview && !reloadScheduled) {
                reloadScheduled = true;
                setTimeout(() => window.location.reload(), 1500);
            }
            return false;
        }

        if (elSummary) {
            elSummary.textContent = 'Resuming in ' + formatReadableDuration(days, hours, minutes, seconds);
        }
        return true;
    };

    if (tick()) {
        const timer = setInterval(() => {
            if (!tick()) clearInterval(timer);
        }, 1000);
    }
})();
</script>
</body>
</html>
