<nav class="tabs">
    <a href="{{ route('attendance.daily') }}" @class(['active' => request()->routeIs('attendance.daily')])>Daily</a>
    <a href="{{ route('attendance.corrections') }}" @class(['active' => request()->routeIs('attendance.corrections')])>Corrections</a>
    <a href="{{ route('attendance.settings') }}" @class(['active' => request()->routeIs('attendance.settings')])>Schedules and holidays</a>
    <a href="{{ route('attendance.kiosk') }}">Open kiosk ›</a>
</nav>
