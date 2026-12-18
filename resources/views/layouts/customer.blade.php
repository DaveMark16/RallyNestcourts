<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'RallyNest Courts' }} · RallyNest Courts</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="rn-body">
    <div class="rn-cust">
        <div class="rn-cust-inner">
            <header class="rn-cust-top">
                @isset($back)
                    <a class="rn-back" href="{{ $back }}" aria-label="Back">←</a>
                @endisset

                <a href="{{ route('home') }}" aria-label="RallyNest Courts home">
                    <img src="{{ asset('images/rallynest-mark.jpg') }}" alt="RallyNest Courts">
                </a>
                <b>{{ $title ?? 'RallyNest Courts' }}</b>
            </header>

            <div class="rn-cust-body">
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
