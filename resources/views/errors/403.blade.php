<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Not allowed · RallyNest Courts</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css'])
</head>
<body class="rn-body">
    <main class="rn-alone">
        <div class="rn-card">
            <img class="rn-top-mark" src="{{ asset('images/rallynest-mark.jpg') }}" alt="RallyNest Courts">
            <h1 class="rn-h1">Not allowed</h1>
            <p class="rn-sub">Your role cannot open this page. Ask the owner if you need access.</p>
            <a class="rn-btn primary" href="{{ auth()->check() ? (auth()->user()->role === 'onsite_manager' ? route('courts.index') : route('dashboard')) : url('/') }}">
                Go back
            </a>
        </div>
    </main>
</body>
</html>
