<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $platformName }} Verification Code</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body style="margin:0;padding:24px;background-color:#f4f4f5;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#18181b;">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border:1px solid #e4e4e7;border-radius:16px;padding:28px;">
        @php
            $otpSplit = \App\Services\BrandingService::splitWordmark((string) $platformName);
            $otpTagline = $branding['tagline'] ?? '';
        @endphp
        @if(empty($branding['use_text_logo']) && (! empty($branding['has_custom_logo_light']) || ! empty($branding['has_builtin_lockup'])))
            <div style="margin:0 0 18px;">
                <img src="{{ $branding['email_logo_light_url'] }}" alt="{{ $platformName }}" height="32" style="display:block;height:32px;max-width:220px;width:auto;border:0;object-fit:contain;">
            </div>
        @elseif(empty($branding['use_text_logo']) && (strtolower(trim((string) $platformName)) === 'shieldpass' || trim((string) $platformName) === ''))
            <div style="margin:0 0 18px;">
                <img src="{{ url('/brand/shieldpax-logo-light.png') }}" alt="ShieldPax" height="30" style="display:block;height:30px;width:auto;border:0;">
            </div>
        @else
            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 18px;">
                <tr>
                    <td style="padding-right:10px;vertical-align:middle;">
                        <img src="{{ $branding['email_icon_url'] ?? url('/brand/shieldpax-icon-256.png') }}" alt="{{ $platformName }}" width="36" height="36" style="display:block;width:36px;height:36px;max-width:36px;max-height:36px;border-radius:9px;border:0;object-fit:contain;">
                    </td>
                    <td style="vertical-align:middle;line-height:1.15;">
                        <div style="font-family:'Outfit','Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:20px;font-weight:800;letter-spacing:-0.03em;color:#09090b;">
                            <span style="color:#09090b;">{{ $otpSplit['primary'] }}</span>@if($otpSplit['accent'] !== '')<span style="color:#0284c7;">{{ $otpSplit['accent'] }}</span>@endif
                        </div>
                        @if($otpTagline !== '')
                            <div style="margin-top:2px;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:11px;font-weight:500;color:#52525b;">
                                {{ $otpTagline }}
                            </div>
                        @endif
                    </td>
                </tr>
            </table>
        @endif
        <h1 style="margin:0 0 12px;font-family:'Outfit','Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:20px;font-weight:700;color:#09090b;">
            {{ $heading }}
        </h1>
        <p style="margin:0 0 20px;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:14px;line-height:1.55;color:#3f3f46;">
            Use the single-use 6-digit verification code below to finish authenticating your account. It expires in <strong>10 minutes</strong>.
        </p>

        <div style="margin:0 0 20px;padding:16px 20px;background:#f4f4f5;border:1px solid #e4e4e7;border-radius:12px;text-align:center;">
            <span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:30px;font-weight:700;letter-spacing:0.28em;color:#09090b;">
                {{ $code }}
            </span>
        </div>

        @if (!empty($ipAddress))
            <p style="margin:0 0 10px;font-size:12px;color:#71717a;">
                Requested from IP: <code style="background:#f4f4f5;padding:2px 6px;border-radius:4px;">{{ $ipAddress }}</code>
            </p>
        @endif

        <p style="margin:0;font-size:12px;line-height:1.5;color:#71717a;">
            If you did not initiate this request, change your {{ $platformName }} password immediately and contact an Administrator.
        </p>
    </div>
</body>
</html>
