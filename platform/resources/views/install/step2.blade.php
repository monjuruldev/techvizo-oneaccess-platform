@extends('install.layout')

@section('content')
    <h2>Step 2: Application &amp; Database Configuration</h2>
    <p class="subtitle">We will verify live database connectivity, generate a cryptographic <code>APP_KEY</code>, and write your production <code>.env</code>.</p>

    <form method="POST" action="{{ route('install.environment.save') }}">
        @csrf

        <div class="grid-2">
            <div class="field">
                <label for="app_name">Platform Name <span aria-hidden="true">*</span></label>
                <input id="app_name" name="app_name" type="text" required value="{{ old('app_name', $defaults['app_name']) }}">
            </div>
            <div class="field">
                <label for="app_url">Platform Base URL <span aria-hidden="true">*</span></label>
                <input id="app_url" name="app_url" type="url" required autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('app_url', $defaults['app_url']) }}">
                <span class="hint">Use HTTPS in production (e.g. https://shieldpass.example.com)</span>
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="db_connection">Database Engine <span aria-hidden="true">*</span></label>
                <select id="db_connection" name="db_connection" required>
                    <option value="mysql" {{ old('db_connection', $defaults['db_connection']) === 'mysql' ? 'selected' : '' }}>MySQL / MariaDB (Production Recommended)</option>
                    <option value="sqlite" {{ old('db_connection', $defaults['db_connection']) === 'sqlite' ? 'selected' : '' }}>SQLite (Local Testing Only)</option>
                </select>
            </div>
            <div class="field">
                <label for="db_database">Database Name / SQLite Path <span aria-hidden="true">*</span></label>
                <input id="db_database" name="db_database" type="text" required autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('db_database', $defaults['db_database']) }}">
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="db_host">MySQL Host</label>
                <input id="db_host" name="db_host" type="text" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('db_host', $defaults['db_host']) }}">
            </div>
            <div class="field">
                <label for="db_port">MySQL Port</label>
                <input id="db_port" name="db_port" type="text" inputmode="numeric" value="{{ old('db_port', $defaults['db_port']) }}">
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="db_username">MySQL Username</label>
                <input id="db_username" name="db_username" type="text" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('db_username', $defaults['db_username']) }}">
            </div>
            <div class="field">
                <label for="db_password">MySQL Password</label>
                <input id="db_password" name="db_password" type="password" autocomplete="new-password">
            </div>
        </div>

        <div class="checkbox-line">
            <input id="require_https" name="require_https" type="checkbox" value="1" {{ old('require_https', $defaults['require_https']) ? 'checked' : '' }}>
            <label for="require_https">Enforce HTTPS-only communication for all connected WordPress websites (Recommended for Production)</label>
        </div>

        <div class="actions">
            <a href="{{ route('install.index') }}" class="btn btn-secondary">&larr; Back</a>
            <button type="submit" class="btn btn-primary" enterkeyhint="next">Test Connection &amp; Save &rarr;</button>
        </div>
    </form>
@endsection
