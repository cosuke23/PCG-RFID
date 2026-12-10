<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#001f5b">
    <title>@yield('title') · PCG RFID ID System</title>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/app.css') }}">
    <script>document.documentElement.classList.add('js');</script>
</head>
<body @guest class="guest" @endguest>
<a href="#main" class="skip-link">Skip to content</a>
@auth
    @php
        $seal = file_exists(public_path('img/pcg-seal.png')) ? asset('img/pcg-seal.png') : null;
        $user = auth()->user();
        // [route, label, route patterns that mark it current, shown to this user]
        $nav = [
            ['dashboard', 'Dashboard', ['dashboard'], $user->canEditPersonnel()],
            ['personnel.index', 'Personnel', ['personnel.*'], true],
            ['verify', 'Verify', ['verify*'], $user->canVerify()],
            ['attendance.daily', 'Attendance', ['attendance.*'], $user->canEditPersonnel()],
            ['attendance.kiosk', 'Attendance kiosk', ['attendance.kiosk'], $user->canVerify() && ! $user->canEditPersonnel()],
            ['scans.index', 'Scan log', ['scans.*'], $user->canEditPersonnel()],
            ['idcards.expiring', 'ID cards', ['idcards.*', 'stock.*'], $user->canEditPersonnel()],
            ['reports.show', 'Reports', ['reports.*'], $user->canEditPersonnel()],
            ['users.index', 'Users', ['users.*'], $user->isAdmin()],
            ['stations.index', 'Stations', ['stations.*'], $user->isAdmin()],
            ['audit.index', 'Audit log', ['audit.*'], $user->isAdmin()],
        ];
    @endphp
    <header class="topbar" id="topbar">
        <a href="{{ route('home') }}" class="brand">
            @if ($seal)<img src="{{ $seal }}" alt="">@endif
            PCG RFID ID System
        </a>
        <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="main-nav">Menu</button>
        <nav id="main-nav" aria-label="Main">
            @foreach ($nav as [$route, $label, $patterns, $show])
                @continue(! $show)
                <a href="{{ route($route) }}" @class(['active' => request()->routeIs(...$patterns)]) @if (request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="who">
            <span>{{ $user->name }} · {{ $user->roleLabel() }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="btn-link">Log out</button></form>
        </div>
    </header>
    <script>
        (() => {
            const bar = document.getElementById('topbar');
            const btn = bar.querySelector('.nav-toggle');
            btn.addEventListener('click', () => {
                const open = bar.classList.toggle('open');
                btn.setAttribute('aria-expanded', String(open));
                btn.textContent = open ? 'Close' : 'Menu';
            });
        })();
    </script>
@endauth
<main id="main" tabindex="-1">
    @if (session('status'))
        <div class="flash" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
