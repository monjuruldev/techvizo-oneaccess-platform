@extends('install.layout')

@section('content')
    <h2>Step 4: Create Super Administrator</h2>
    <p class="subtitle">Create the primary Super Administrator account. Submitting this form completes installation and permanently locks <code>/install</code>.</p>

    @if($existingUsersCount > 0)
        <div class="alert alert-success">
            Detected {{ $existingUsersCount }} existing user account(s) in this database. Entering an existing email will promote/update it as Super Administrator.
        </div>
    @endif

    <form method="POST" action="{{ route('install.admin.create') }}">
        @csrf

        <div class="field">
            <label for="name">Full Name <span aria-hidden="true">*</span></label>
            <input id="name" name="name" type="text" required autocomplete="name" value="{{ old('name') }}">
        </div>

        <div class="field">
            <label for="email">Work Email Address <span aria-hidden="true">*</span></label>
            <input id="email" name="email" type="email" required autocomplete="username" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('email') }}">
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="password">Password <span aria-hidden="true">*</span></label>
                <input id="password" name="password" type="password" required autocomplete="new-password" minlength="10" aria-describedby="pw-hint">
                <span id="pw-hint" class="hint">Minimum 10 characters with uppercase, lowercase, and numbers.</span>
            </div>
            <div class="field">
                <label for="password_confirmation">Confirm Password <span aria-hidden="true">*</span></label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" minlength="10">
            </div>
        </div>

        <div class="actions">
            <a href="{{ route('install.migrate') }}" class="btn btn-secondary">&larr; Back</a>
            <button type="submit" class="btn btn-primary" enterkeyhint="done">Complete Installation &amp; Launch Dashboard</button>
        </div>
    </form>
@endsection
