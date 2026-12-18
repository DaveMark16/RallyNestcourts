<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Staff sign in · RallyNest Courts</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="rn-body">
    <main class="rn-login">
        <section class="rn-login-brand" aria-hidden="true">
            <div class="rn-login-court"></div>
            <div class="rn-login-brand-text">
                <span class="rn-login-kicker">Staff</span>
                <p>Bookings, open play, POS and courts, in one place.</p>
            </div>
        </section>

        <section class="rn-login-panel">
            <div class="rn-login-box">
                <a href="{{ url('/') }}" class="rn-login-logo" aria-label="RallyNest Courts home">
                    <img src="{{ asset('images/rallynest-mark.jpg') }}" alt="RallyNest Courts">
                </a>

                <h1 class="rn-h1">Sign in</h1>
                <p class="rn-sub">For owners, managers and onsite staff.</p>

                @if (session('status'))
                    <div class="rn-flash" role="status">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="rn-err" role="alert">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="rn-form">
                    @csrf

                    <label class="rn-field" for="email">
                        Email
                        <input id="email" type="email" name="email" value="{{ old('email') }}"
                               required autofocus autocomplete="username"
                               @error('email') aria-invalid="true" @enderror>
                    </label>

                    <label class="rn-field" for="password">
                        <span class="rn-login-row">
                            Password
                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}">Forgot password?</a>
                            @endif
                        </span>
                        <input id="password" type="password" name="password"
                               required autocomplete="current-password"
                               @error('password') aria-invalid="true" @enderror>
                    </label>

                    <label class="rn-login-remember" for="remember_me">
                        <input id="remember_me" type="checkbox" name="remember">
                        Keep me signed in on this device
                    </label>

                    <button type="submit" class="rn-btn primary rn-login-submit">Sign in</button>
                </form>

                <p class="rn-login-foot">Need an account? Ask the owner to add you under Staff accounts.</p>
            </div>
        </section>
    </main>
</body>
</html>
