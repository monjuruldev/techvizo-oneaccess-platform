<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $renderedSubject }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body style="margin:0;padding:24px;background-color:#f4f5f7;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;">
        <tr>
            <td style="background-color:#ffffff;border:1px solid #e4e4e7;border-radius:16px;overflow:hidden;">
                <div style="background-color:{{ $brandColor ?: '#09090B' }};padding:20px 28px;color:#ffffff;">
                    @php
                        $emailName = $brandName ?: ($branding['platform_name'] ?? 'ShieldPax');
                        $emailSplit = \App\Services\BrandingService::splitWordmark($emailName);
                        $emailTagline = $branding['tagline'] ?? '';
                    @endphp
                    @if(empty($branding['use_text_logo']) && (! empty($branding['has_custom_logo_dark']) || ! empty($branding['has_custom_logo_light']) || ! empty($branding['has_builtin_lockup'])))
                        <img src="{{ $branding['email_logo_dark_url'] }}" alt="{{ $emailName }}" height="32" style="display:block;height:32px;max-width:220px;width:auto;border:0;object-fit:contain;">
                    @elseif(empty($branding['use_text_logo']) && (strtolower(trim((string) $brandName)) === 'shieldpass' || trim((string) $brandName) === ''))
                        <img src="{{ url('/brand/shieldpax-logo-dark.png') }}" alt="ShieldPax" height="30" style="display:block;height:30px;width:auto;border:0;">
                    @else
                        <table role="presentation" cellspacing="0" cellpadding="0">
                            <tr>
                                <td style="padding-right:10px;vertical-align:middle;">
                                    <img src="{{ $branding['email_icon_url'] ?? url('/brand/shieldpax-icon-256.png') }}" alt="{{ $emailName }}" width="34" height="34" style="display:block;width:34px;height:34px;max-width:34px;max-height:34px;border-radius:8px;border:0;object-fit:contain;">
                                </td>
                                <td style="vertical-align:middle;line-height:1.15;">
                                    <div style="font-family:'Outfit','Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:19px;font-weight:800;letter-spacing:-0.03em;color:#ffffff;">
                                        <span style="color:#ffffff;">{{ $emailSplit['primary'] }}</span>@if($emailSplit['accent'] !== '')<span style="color:#38bdf8;">{{ $emailSplit['accent'] }}</span>@endif
                                    </div>
                                    @if($emailTagline !== '')
                                        <div style="margin-top:2px;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:11px;font-weight:500;color:#94a3b8;">
                                            {{ $emailTagline }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    @endif
                </div>
                <div style="padding:28px;">
                    @if($renderedHeading !== '')
                        <h1 style="margin:0 0 14px;font-family:'Outfit','Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:20px;line-height:1.3;color:#09090b;">{{ $renderedHeading }}</h1>
                    @endif
                    <div style="font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.65;color:#3f3f46;white-space:pre-line;">{{ $renderedBody }}</div>
                    @if($ctaLabel !== '' && $ctaUrl !== '')
                        <div style="margin-top:24px;">
                            <a href="{{ $ctaUrl }}" style="display:inline-block;padding:11px 22px;border-radius:10px;background-color:{{ $brandColor ?: '#09090b' }};color:#ffffff;text-decoration:none;font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:13px;font-weight:600;">
                                {{ $ctaLabel }}
                            </a>
                        </div>
                    @endif
                    @if($footerNote !== '')
                        <p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #f4f4f5;font-size:12px;line-height:1.5;color:#71717a;">
                            {{ $footerNote }}
                        </p>
                    @endif
                </div>
                @if($globalFooter !== '')
                    <div style="background-color:#fafafa;border-top:1px solid #f4f4f5;padding:14px 28px;font-size:11px;color:#a1a1aa;">
                        {{ $globalFooter }}
                    </div>
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
