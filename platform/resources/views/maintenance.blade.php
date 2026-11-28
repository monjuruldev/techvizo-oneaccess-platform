<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    <title>{{ $title }} — {{ $branding['platform_name'] ?? 'ShieldPass' }}</title>
    <style>
        :root {
            color-scheme: light;
            --bg: #f8fafc;
            --card: #ffffff;
            --border: #e2e8f0;
            --text: #09090b;
            --muted: #52525b;
            --soft: #f4f4f5;
            --accent: #0284c7;
            --amber-bg: #fffbeb;
            --amber-border: #fde68a;
            --amber-text: #92400e;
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
            background:
                radial-gradient(circle at 12% 18%, rgba(14, 165, 233, 0.09), transparent 36%),
                radial-gradient(circle at 88% 82%, rgba(245, 158, 11, 0.08), transparent 40%),
                var(--bg);
            color: var(--text);
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .shell {
            width: 100%;
            max-width: 640px;
        }
        .preview-ribbon {
            margin-bottom: 0.875rem;
            border-radius: 12px;
            border: 1px solid #bae6fd;
            background: #f0f9ff;
            color: #075985;
            padding: 0.625rem 1rem;
            font-size: 0.8125rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 2.25rem;
            box-shadow: 0 24px 60px -28px rgba(15, 23, 42, 0.16);
        }
        .header-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid #f1f5f9;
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
            max-width: 220px;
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
            color: var(--text);
        }
        .brand-sub {
            font-size: 0.75rem;
            color: var(--muted);
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border-radius: 9999px;
            border: 1px solid var(--amber-border);
            background: var(--amber-bg);
            color: var(--amber-text);
            padding: 0.35rem 0.8rem;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.01em;
        }
        .dot {
            width: 8px;
            height: 8px;
            border-radius: 9999px;
            background: #f59e0b;
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.22);
        }
        h1 {
            margin: 1.5rem 0 0.65rem;
            font-size: clamp(1.5rem, 2.8vw, 1.95rem);
            line-height: 1.2;
            letter-spacing: -0.025em;
            font-weight: 800;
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
            border-radius: 16px;
            border: 1px solid var(--border);
            background: #fafafa;
            padding: 1.25rem;
        }
        .countdown-title {
            margin: 0 0 0.85rem;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
        }
        .countdown-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.75rem;
        }
        .cd-tile {
            background: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 14px;
            padding: 0.85rem 0.5rem;
            text-align: center;
        }
        .cd-num {
            display: block;
            font-variant-numeric: tabular-nums;
            font-size: clamp(1.6rem, 4vw, 2.25rem);
            line-height: 1;
            font-weight: 800;
            color: var(--text);
            letter-spacing: -0.03em;
        }
        .cd-unit {
            display: block;
            margin-top: 0.35rem;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #71717a;
        }
        .cd-summary {
            margin: 0.9rem 0 0;
            font-size: 0.8125rem;
            color: var(--muted);
            text-align: center;
        }
        .meta-grid {
            margin-top: 1.35rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 0.75rem;
        }
        .meta-item {
            border-radius: 12px;
            background: var(--soft);
            padding: 0.75rem 0.95rem;
        }
        .meta-label {
            display: block;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #71717a;
        }
        .meta-val {
            display: block;
            margin-top: 0.2rem;
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--text);
        }
        .actions {
            margin-top: 1.5rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid #f1f5f9;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            min-height: 40px;
            border-radius: 11px;
            padding: 0 1rem;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background-color 150ms ease, border-color 150ms ease;
        }
        .btn-primary {
            background: #09090b;
            color: #ffffff;
        }
        .btn-primary:hover { background: #27272a; }
        .btn-secondary {
            background: #ffffff;
            color: #18181b;
            border-color: #d4d4d8;
        }
        .btn-secondary:hover { background: #f4f4f5; }
        .footer-note {
            margin-top: 1rem;
            text-align: center;
            font-size: 0.75rem;
            color: #71717a;
        }
        @media (max-width: 480px) {
            .card { padding: 1.5rem; }
            .countdown-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
@php
    $platformName = $branding['platform_name'] ?? 'ShieldPass';
    $orgName = $branding['organisation_name'] ?? $platformName;
    $hasCustomLogoLight = ! empty($branding['has_custom_logo_light']);
    $hasCustomLogoDark = ! empty($branding['has_custom_logo_dark']);
    $hasCustomIcon = ! empty($branding['has_custom_icon']);
    $isDefaultName = in_array(strtolower(trim((string) $platformName)), ['', 'shieldpass'], true);
@endphp
<main class="shell">
    @if(!empty($is_preview))
        <div class="preview-ribbon" role="status">
            <span>Preview Mode — Only visible to Super Administrators</span>
            <a href="{{ route('settings.index') }}" style="color:#0369a1;text-decoration:underline;">Back to Settings</a>
        </div>
    @endif

    <section class="card" aria-labelledby="maintenance-title">
        <div class="header-row">
            <div class="brand-lockup">
                @if($hasCustomLogoLight || $hasCustomLogoDark)
                    <img
                        src="{{ $hasCustomLogoLight ? $branding['logo_light_url'] : $branding['logo_dark_url'] }}"
                        alt="{{ $platformName }}"
                        class="brand-logo-img"
                    >
                @elseif($isDefaultName && !$hasCustomIcon)
                    <img
                        src="{{ $branding['logo_light_url'] ?? '/brand/shieldpass-logo-light.svg' }}"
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

            <span class="status-pill">
                <span class="dot" aria-hidden="true"></span>
                <span>{{ $window_label ?? 'Under Maintenance' }}</span>
            </span>
        </div>

        <h1 id="maintenance-title">{{ $title }}</h1>
        <p class="message">{{ $message }}</p>

        @if(!empty($countdown_target_iso))
            <div
                class="countdown-box"
                id="countdown-widget"
                data-target="{{ $countdown_target_iso }}"
                data-server-now="{{ $server_now_iso ?? '' }}"
                data-tz="{{ $timezone ?? 'UTC' }}"
                data-preview="{{ !empty($is_preview) ? '1' : '0' }}"
            >
                <p class="countdown-title">{{ $countdown_label ?? 'Time Remaining Until Resume' }}</p>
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
                    <div class="cd-tile">
                        <span class="cd-num" id="cd-seconds">00</span>
                        <span class="cd-unit">Seconds</span>
                    </div>
                </div>
                <p class="cd-summary" id="cd-summary" aria-live="polite">
                    Target completion:
                    <time datetime="{{ $countdown_target_iso }}">{{ $ends_at_formatted ?? $countdown_target_iso }}</time>
                </p>
            </div>
        @endif

        @if(!empty($starts_at_formatted) || !empty($ends_at_formatted))
            <div class="meta-grid">
                @if(!empty($starts_at_formatted))
                    <div class="meta-item">
                        <span class="meta-label">Maintenance Started</span>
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
    </section>

    <p class="footer-note">
        {{ $orgName }} • Timezone: {{ $timezone ?? 'UTC' }}
    </p>
</main>

<script>
(() => {
    const refreshBtn = document.getElementById('refresh-status-btn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => window.location.reload());
    }

    // Format scheduled start/end times alongside visitor's local timezone using Intl.DateTimeFormat
    document.querySelectorAll('time[data-local-time]').forEach((el) => {
        const iso = el.getAttribute('data-local-time');
        if (!iso) return;
        try {
            const dt = new Date(iso);
            if (!Number.isNaN(dt.getTime())) {
                const localFormatted = new Intl.DateTimeFormat(undefined, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                    timeZoneName: 'short',
                }).format(dt);
                el.textContent = localFormatted;
            }
        } catch {
            // Retain server-rendered timestamp fallback
        }
    });

    const box = document.getElementById('countdown-widget');
    if (!box) return;

    const targetIso = box.getAttribute('data-target');
    const serverNowIso = box.getAttribute('data-server-now');
    const isPreview = box.getAttribute('data-preview') === '1';
    if (!targetIso) return;

    const elDays = document.getElementById('cd-days');
    const elHours = document.getElementById('cd-hours');
    const elMinutes = document.getElementById('cd-minutes');
    const elSeconds = document.getElementById('cd-seconds');
    const elSummary = document.getElementById('cd-summary');

    const pad = (n) => String(Math.max(0, Math.floor(n))).padStart(2, '0');
    const hasTemporal = typeof globalThis.Temporal !== 'undefined' && typeof globalThis.Temporal.Instant === 'function';
    const hasDurationFormat = typeof Intl !== 'undefined' && typeof Intl.DurationFormat === 'function';

    // Account for minor client clock skew using server_now_iso
    let clockOffsetMs = 0;
    if (serverNowIso) {
        const parsedServer = Date.parse(serverNowIso);
        if (!Number.isNaN(parsedServer)) {
            clockOffsetMs = parsedServer - Date.now();
        }
    }

    const targetInstant = hasTemporal ? globalThis.Temporal.Instant.from(targetIso) : null;
    const targetEpochMs = Date.parse(targetIso);
    let reloadScheduled = false;

    const formatReadableDuration = (days, hours, minutes, seconds) => {
        const parts = { days, hours, minutes, seconds };
        if (hasDurationFormat) {
            try {
                return new Intl.DurationFormat(undefined, { style: 'long' }).format(parts);
            } catch {
                // Fall back to clean English format below
            }
        }
        return `${days}d ${pad(hours)}h ${pad(minutes)}m ${pad(seconds)}s`;
    };

    const tick = () => {
        let days = 0, hours = 0, minutes = 0, seconds = 0, totalRemainingSec = 0;

        if (targetInstant) {
            const nowInstant = globalThis.Temporal.Instant.fromEpochMilliseconds(Math.round(Date.now() + clockOffsetMs));
            if (globalThis.Temporal.Instant.compare(nowInstant, targetInstant) >= 0) {
                totalRemainingSec = 0;
            } else {
                const dur = nowInstant.until(targetInstant, { largestUnit: 'day', smallestUnit: 'second' });
                days = dur.days;
                hours = dur.hours;
                minutes = dur.minutes;
                seconds = dur.seconds;
                totalRemainingSec = (days * 86400) + (hours * 3600) + (minutes * 60) + seconds;
            }
        } else if (!Number.isNaN(targetEpochMs)) {
            totalRemainingSec = Math.max(0, Math.floor((targetEpochMs - (Date.now() + clockOffsetMs)) / 1000));
            days = Math.floor(totalRemainingSec / 86400);
            hours = Math.floor((totalRemainingSec % 86400) / 3600);
            minutes = Math.floor((totalRemainingSec % 3600) / 60);
            seconds = totalRemainingSec % 60;
        }

        if (elDays) elDays.textContent = pad(days);
        if (elHours) elHours.textContent = pad(hours);
        if (elMinutes) elMinutes.textContent = pad(minutes);
        if (elSeconds) elSeconds.textContent = pad(seconds);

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

        if (elSummary && seconds % 15 === 0) {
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
