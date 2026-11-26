@extends('install.layout')

@section('content')
    <h2>Step 3: Initialize Database Schema</h2>
    <p class="subtitle">Run all production database migrations to create the tables for users, projects, client websites, encrypted credentials, permissions, login tokens, revocations, audit logs, and system settings.</p>

    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1rem 1.25rem; font-size: 0.9rem;">
        <div><strong>Active Connection:</strong> {{ strtoupper((string) $dbDriver) }}</div>
        <div><strong>Target Database:</strong> {{ $dbName }}</div>
    </div>

    <form method="POST" action="{{ route('install.migrate.run') }}">
        @csrf
        <div class="actions">
            <a href="{{ route('install.environment') }}" class="btn btn-secondary">&larr; Back</a>
            <button type="submit" class="btn btn-primary">Run Database Migrations &rarr;</button>
        </div>
    </form>
@endsection
