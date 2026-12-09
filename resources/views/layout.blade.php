<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · PCG RFID ID System</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
    <header class="topbar">
        <a href="{{ route('personnel.index') }}" class="brand">PCG RFID ID System</a>
        <nav>
            <a href="{{ route('personnel.index') }}" @class(['active' => request()->routeIs('personnel.*')])>Personnel</a>
            @if (auth()->user()->canVerify())
                <a href="{{ route('verify') }}" @class(['active' => request()->routeIs('verify*')])>Verify</a>
            @endif
            @if (auth()->user()->canEditPersonnel())
                <a href="{{ route('attendance.daily') }}" @class(['active' => request()->routeIs('attendance.*')])>Attendance</a>
            @elseif (auth()->user()->canVerify())
                <a href="{{ route('attendance.kiosk') }}">Attendance kiosk</a>
            @endif
            @if (auth()->user()->canEditPersonnel())
                <a href="{{ route('scans.index') }}" @class(['active' => request()->routeIs('scans.*')])>Scan log</a>
                <a href="{{ route('idcards.expiring') }}" @class(['active' => request()->routeIs('idcards.*', 'stock.*')])>ID cards</a>
                <a href="{{ route('reports.show') }}" @class(['active' => request()->routeIs('reports.*')])>Reports</a>
            @endif
            @if (auth()->user()->isAdmin())
                <a href="{{ route('users.index') }}" @class(['active' => request()->routeIs('users.*')])>Users</a>
                <a href="{{ route('audit.index') }}" @class(['active' => request()->routeIs('audit.*')])>Audit log</a>
            @endif
        </nav>
        <div class="who">
            <span>{{ auth()->user()->name }} · {{ auth()->user()->roleLabel() }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="btn-link">Log out</button></form>
        </div>
    </header>
@endauth
<main>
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
