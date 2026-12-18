@php
    $user = auth()->user();
    $roleLabels = [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'onsite_manager' => 'Onsite manager',
    ];
    $roleLabel = $roleLabels[$user->role] ?? 'Staff';
    $pendingReschedules = in_array($user->role, ['owner', 'manager'], true)
        ? \App\Models\RescheduleRequest::query()->pending()->count()
        : 0;
    $nav = array_values(array_filter([
        ['label' => 'Dashboard', 'route' => 'dashboard', 'roles' => ['owner', 'manager']],
        ['label' => 'Bookings', 'route' => 'bookings.index', 'roles' => ['owner', 'manager']],
        ['label' => 'Open play', 'route' => 'open-play.index', 'roles' => ['owner', 'manager', 'onsite_manager']],
        ['label' => 'Rain reschedule', 'route' => 'rain.index', 'roles' => ['owner', 'manager']],
        ['label' => 'Reschedule requests', 'route' => 'reschedules.index', 'roles' => ['owner', 'manager'], 'badge' => $pendingReschedules],
        ['label' => "Today's courts", 'route' => 'courts.index', 'roles' => ['manager', 'onsite_manager']],
        ['label' => 'POS', 'route' => 'pos.index', 'roles' => ['manager', 'onsite_manager'], 'badge' => count(session('pos_cart', []))],
        ['label' => 'Reports', 'route' => 'reports.index', 'roles' => ['owner', 'manager']],
        ['label' => 'Inventory', 'route' => 'inventory.index', 'roles' => ['owner', 'manager', 'onsite_manager']],
        ['label' => 'Walk-in reschedule', 'route' => 'walkin-reschedule.index', 'roles' => ['onsite_manager']],
        ['label' => 'Audit logs', 'route' => 'audit.index', 'roles' => ['owner', 'manager']],
        ['label' => 'Settings', 'route' => 'settings.index', 'roles' => ['owner', 'manager']],
    ], fn (array $item) => in_array($user->role, $item['roles'], true)));

    // The onsite manager runs the session, so "Open play" opens the session
    // page itself, not the list with the new session form.
    if ($user->role === 'onsite_manager') {
        $nextSession = \App\Models\OpenPlaySession::query()
            ->where('status', 'open')
            ->whereDate('session_date', '>=', today())
            ->orderBy('session_date')
            ->orderBy('start_hour')
            ->first();

        if ($nextSession) {
            foreach ($nav as $index => $item) {
                if ($item['route'] === 'open-play.index') {
                    $nav[$index]['href'] = route('open-play.show', $nextSession);
                }
            }
        }
    }

    // The onsite manager starts on the court grid, so that link comes first.
    if ($user->role === 'onsite_manager') {
        $onsiteOrder = [
            'courts.index' => 0,
            'open-play.index' => 1,
            'pos.index' => 2,
            'inventory.index' => 3,
            'walkin-reschedule.index' => 4,
        ];

        usort($nav, fn (array $a, array $b) => ($onsiteOrder[$a['route']] ?? 99) <=> ($onsiteOrder[$b['route']] ?? 99));
    }
@endphp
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
    <header class="rn-top">
        <a href="{{ $user->role === 'onsite_manager' ? route('courts.index') : route('dashboard') }}" aria-label="RallyNest Courts home">
            <img class="rn-top-mark" src="{{ asset('images/rallynest-mark.jpg') }}" alt="RallyNest Courts">
        </a>
        <b>RallyNest Courts</b>
        <span class="rn-top-sub">{{ $roleLabel }}</span>
    </header>

    <div class="rn-staff">
        <aside class="rn-side">
            <div class="rn-brand">
                <img src="{{ asset('images/rallynest-mark.jpg') }}" alt="">
                <b>RallyNest Courts</b>
                <span>{{ $roleLabel }}</span>
            </div>

            @foreach ($nav as $item)
                @php
                    // Open play stays marked while a session page is open.
                    $isOn = request()->routeIs($item['route'])
                        || ($item['route'] === 'open-play.index' && request()->routeIs('open-play.*'));
                @endphp
                <a href="{{ $item['href'] ?? route($item['route']) }}"
                   class="rn-nav {{ $isOn ? 'on' : '' }}"
                   @if ($isOn) aria-current="page" @endif>
                    <span>{{ $item['label'] }}</span>
                    @if (! empty($item['badge']))
                        <span class="rn-nav-count">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endforeach

            <div class="rn-spacer"></div>

            <div class="rn-user">
                <span class="rn-avatar" aria-hidden="true"></span>
                <div class="rn-user-info">
                    <b>{{ $roleLabel }}</b>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rn-user-out">Sign out</button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="rn-main">
            @if (session('status'))
                <div class="rn-flash">{{ session('status') }}</div>
            @endif

            {{-- One place for every form error, so no page drops a field's message. --}}
            @if ($errors->any())
                <div class="rn-err" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>

    @stack('scripts')
</body>
</html>
