@extends('install.layout')

@section('content')
    <h2>Step 1: Server &amp; Directory Requirements</h2>
    <p class="subtitle">Verify your cPanel or VPS environment meets all Laravel &amp; security prerequisites before configuring MySQL.</p>

    <h3 style="font-size: 0.92rem; color: #334155; margin: 1.25rem 0 0.5rem;">PHP &amp; Extensions</h3>
    <div style="border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden;">
        @foreach($requirements as $req)
            <div class="check-row">
                <div>
                    <strong>{{ $req['name'] }}</strong>
                    <span style="color: #64748b; font-size: 0.82rem;">(Required: {{ $req['required'] }})</span>
                </div>
                <span class="badge {{ $req['passed'] ? 'badge-ok' : 'badge-fail' }}">
                    {{ $req['current'] }}
                </span>
            </div>
        @endforeach
    </div>

    <h3 style="font-size: 0.92rem; color: #334155; margin: 1.25rem 0 0.5rem;">Writable Directories</h3>
    <div style="border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden;">
        @foreach($permissions as $perm)
            <div class="check-row">
                <strong>{{ $perm['path'] }}</strong>
                <span class="badge {{ $perm['passed'] ? 'badge-ok' : 'badge-fail' }}">
                    {{ $perm['passed'] ? 'Writable' : 'Not Writable' }}
                </span>
            </div>
        @endforeach
    </div>

    <div class="actions">
        <a href="{{ route('install.index') }}" class="btn btn-secondary">Re-check</a>
        @if($allPassed)
            <a href="{{ route('install.environment') }}" class="btn btn-primary">Continue to Database Setup &rarr;</a>
        @else
            <button type="button" class="btn btn-primary" disabled>Fix Missing Requirements First</button>
        @endif
    </div>
@endsection
