<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#09090B">
    <link rel="icon" type="{{ $branding['favicon_mime'] ?? 'image/svg+xml' }}" href="{{ $branding['favicon_url'] ?? '/favicon.svg' }}">
    @if(empty($branding['has_custom_icon']))
        <link rel="icon" sizes="any" href="/favicon.ico">
    @endif
    <link rel="apple-touch-icon" href="{{ $branding['apple_touch_url'] ?? '/apple-touch-icon.png' }}">
    <title inertia>{{ $branding['platform_name'] ?? config('shieldpass.platform_name', 'ShieldPass') }}</title>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="bg-slate-50 text-slate-900 antialiased selection:bg-sky-600 selection:text-white">
    @inertia
</body>
</html>
