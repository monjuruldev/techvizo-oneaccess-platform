@php
    $dark = ! empty($dark);
    $platformName = $branding['platform_name'] ?? 'ShieldPass';
    $taglineText = $branding['tagline'] ?? '';
    $useTextLogo = ! empty($branding['use_text_logo']);
    $split = (! empty($branding['wordmark_primary']))
        ? ['primary' => $branding['wordmark_primary'], 'accent' => $branding['wordmark_accent'] ?? '']
        : \App\Services\BrandingService::splitWordmark((string) $platformName);
    $hasCustomLogo = ! empty($branding['has_custom_logo_dark']) || ! empty($branding['has_custom_logo_light']);
    $hasCustomIcon = ! empty($branding['has_custom_icon']);
    $isShieldPax = strtolower(trim((string) $platformName)) === 'shieldpax';
    $isBuiltin = ! empty($branding['has_builtin_lockup']);
    $fullLogoUrl = $dark
        ? ($branding['logo_dark_url'] ?? '/brand/shieldpass-logo-dark.svg')
        : ($branding['logo_light_url'] ?? '/brand/shieldpass-logo-light.svg');
@endphp

@if(! $useTextLogo && ($hasCustomLogo || ($isBuiltin && (! $hasCustomIcon || $isShieldPax))))
    <img
        src="{{ $fullLogoUrl }}"
        alt="{{ $platformName }}"
        style="height:{{ $height ?? '34px' }};max-width:{{ $maxWidth ?? '230px' }};width:auto;display:block;object-fit:contain;"
    >
@else
    <div style="display:inline-flex;align-items:center;gap:{{ $gap ?? '10px' }};min-width:0;">
        <img
            src="{{ $branding['icon_url'] ?? '/brand/shieldpass-icon.svg' }}"
            alt="{{ $platformName }}"
            style="width:{{ $iconSize ?? '36px' }};height:{{ $iconSize ?? '36px' }};border-radius:10px;object-fit:contain;display:block;flex-shrink:0;"
        >
        <div style="min-width:0;line-height:1.1;text-align:left;">
            <div style="font-family:var(--font-heading, 'Outfit', ui-sans-serif, system-ui, sans-serif);font-size:{{ $titleSize ?? '1.35rem' }};font-weight:800;letter-spacing:-0.03em;line-height:1;white-space:nowrap;">
                <span style="color:{{ $dark ? '#ffffff' : '#09090b' }};">{{ $split['primary'] }}</span>@if($split['accent'] !== '')<span style="color:{{ $dark ? '#38bdf8' : '#0284c7' }};">{{ $split['accent'] }}</span>@endif
            </div>
            @if($taglineText !== '')
                <div style="margin-top:3px;font-family:var(--font-sans, 'Poppins', ui-sans-serif, system-ui, sans-serif);font-size:{{ $taglineSize ?? '0.72rem' }};font-weight:500;color:{{ $dark ? '#94a3b8' : '#52525b' }};letter-spacing:0.01em;line-height:1.25;">
                    {{ $taglineText }}
                </div>
            @endif
        </div>
    </div>
@endif
