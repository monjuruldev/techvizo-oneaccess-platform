<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $platformName }} Verification Code</title>
</head>
<body style="margin:0;padding:24px;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#18181b;">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border:1px solid #e4e4e7;border-radius:16px;padding:28px;">
        <p style="margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#71717a;">
            {{ $platformName }}
        </p>
        <h1 style="margin:0 0 12px;font-size:20px;font-weight:700;color:#09090b;">
            {{ $heading }}
        </h1>
        <p style="margin:0 0 20px;font-size:14px;line-height:1.55;color:#3f3f46;">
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
            If you did not initiate this request, change your OneAccess password immediately and contact an Administrator.
        </p>
    </div>
</body>
</html>
