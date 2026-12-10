@extends('layout')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
    <h1>Dashboard</h1>
    <span class="muted">{{ now()->format('l, j F Y · H:i') }}</span>
</div>

@php
    $isAdmin = auth()->user()->isAdmin();
    $attention = array_filter([
        $isAdmin && $pendingCorrections ? [route('attendance.corrections'), "{$pendingCorrections} attendance ".str('correction')->plural($pendingCorrections).' waiting for approval'] : null,
        $cards['expired'] ? [route('idcards.expiring'), "{$cards['expired']} active ".str('card')->plural($cards['expired']).' already expired'] : null,
        $cards['expiring'] ? [route('idcards.expiring'), "{$cards['expiring']} ".str('card')->plural($cards['expiring'])." expiring within {$expiringDays} days"] : null,
        $stock && $stock['low'] ? [route('stock.index'), "Blank card stock is low: {$stock['onHand']} on hand"] : null,
        $readersDown ? [$isAdmin ? route('stations.index') : null, "{$readersDown} ".str('station')->plural($readersDown).' online but the card reader is not working'] : null,
        $stations->count() > $stationsOnline ? [$isAdmin ? route('stations.index') : null, ($stations->count() - $stationsOnline).' reader '.str('station')->plural($stations->count() - $stationsOnline).' offline'] : null,
    ]);
@endphp

<section class="attention" aria-labelledby="attention-h">
    <h2 id="attention-h">Needs attention</h2>
    @if ($attention)
        <ul>
            @foreach ($attention as [$url, $text])
                <li><span class="tag warn">Check</span> @if ($url)<a href="{{ $url }}">{{ $text }}</a>@else{{ $text }}@endif</li>
            @endforeach
        </ul>
    @else
        <p><span class="tag ok">OK</span> Nothing needs attention right now.</p>
    @endif
</section>

<h2 class="dash-h">Today</h2>
<div class="stats">
    <a class="stat" href="{{ route('attendance.daily') }}"><span class="stat-value">{{ number_format($today['present']) }}</span><span class="stat-label">People timed in</span></a>
    <a class="stat" href="{{ route('attendance.daily') }}"><span class="stat-value">{{ number_format($today['taps']) }}</span><span class="stat-label">Attendance taps recorded</span></a>
    <div class="stat"><span class="stat-value">{{ number_format($today['refused']) }}</span><span class="stat-label">Attendance taps refused</span></div>
    <a class="stat" href="{{ route('scans.index', ['date' => today()->toDateString()]) }}"><span class="stat-value">{{ number_format($today['checks']) }}</span><span class="stat-label">ID card checks</span></a>
    <a class="stat" href="{{ route('scans.index', ['date' => today()->toDateString()]) }}"><span class="stat-value">{{ number_format($today['failedChecks']) }}</span><span class="stat-label">Checks not valid</span></a>
</div>
<p class="muted small">Card checks (Verify) and attendance taps (kiosk) are counted separately. A card check is not attendance.</p>

<h2 class="dash-h">Personnel and ID cards</h2>
<div class="stats">
    <a class="stat" href="{{ route('personnel.index') }}"><span class="stat-value">{{ number_format($personnel['active']) }}</span><span class="stat-label">Active personnel</span></a>
    <div class="stat"><span class="stat-value">{{ number_format($personnel['inactive']) }}</span><span class="stat-label">Inactive personnel</span></div>
    <div class="stat"><span class="stat-value">{{ number_format($personnel['withoutCard']) }}</span><span class="stat-label">Active personnel with no active card</span></div>
    <div class="stat"><span class="stat-value">{{ number_format($cards['valid']) }}</span><span class="stat-label">Active cards, not expired</span></div>
    <a class="stat" href="{{ route('idcards.expiring') }}"><span class="stat-value">{{ number_format($cards['expired']) }}</span><span class="stat-label">Active cards past expiry</span></a>
    <div class="stat"><span class="stat-value">{{ number_format($cards['notReleased']) }}</span><span class="stat-label">Active cards not yet released</span></div>
    <div class="stat"><span class="stat-value">{{ number_format($cards['revoked']) }}</span><span class="stat-label">Revoked cards</span></div>
    <a class="stat" href="{{ route('idcards.index') }}"><span class="stat-value">{{ number_format($printsToday) }}</span><span class="stat-label">Cards printed today</span></a>
    @if ($stock)
        <a class="stat" href="{{ route('stock.index') }}"><span class="stat-value">{{ number_format($stock['onHand']) }}</span><span class="stat-label">Blank cards on hand @if ($stock['low'])<span class="tag warn">Low</span>@endif</span></a>
    @endif
</div>

<div class="dash-grid">
    <section>
        <h2 class="dash-h">Refused taps and failed checks</h2>
        <table>
            <thead><tr><th>Time</th><th>Result</th><th>Personnel / card</th><th>Where</th></tr></thead>
            <tbody>
            @forelse ($attempts as $a)
                <tr>
                    <td class="nowrap">{{ $a['at']->format($a['at']->isToday() ? 'H:i:s' : 'Y-m-d H:i') }}</td>
                    <td><span class="tag result-{{ $a['result'] }}">{{ $a['label'] }}</span><br><span class="muted small">{{ $a['kind'] }}</span></td>
                    <td>
                        @if ($a['person'])
                            <a href="{{ route('personnel.show', $a['person']->id) }}">{{ $a['person']->rank }} {{ $a['person']->fullName() }}</a>
                        @else
                            <span class="uid">{{ implode(' ', str_split($a['uid'], 2)) }}</span>
                        @endif
                    </td>
                    <td>{{ $a['station'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">None recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section>
        <h2 class="dash-h">Latest attendance taps</h2>
        <table>
            <thead><tr><th>Time</th><th></th><th>Personnel</th><th>Station</th></tr></thead>
            <tbody>
            @forelse ($recentTaps as $log)
                <tr>
                    <td class="nowrap">{{ $log->logged_at->format($log->logged_at->isToday() ? 'H:i:s' : 'Y-m-d H:i') }}</td>
                    <td><span class="tag">{{ strtoupper($log->type) }}</span></td>
                    <td>@if ($log->personnel)<a href="{{ route('personnel.show', $log->personnel_id) }}">{{ $log->personnel->rank }} {{ $log->personnel->fullName() }}</a>@else — @endif</td>
                    <td>{{ $log->station ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No taps yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</div>

<h2 class="dash-h">Reader stations</h2>
@if ($stations->isEmpty())
    <p class="muted">No reader stations registered.@if ($isAdmin) <a href="{{ route('stations.create') }}">Add one</a> for each PC with a card reader.@endif</p>
@else
    <p class="muted small">{{ $stationsOnline }} of {{ $stations->count() }} online (checked in within {{ \App\Models\Station::ONLINE_MINUTES }} minutes).</p>
    <table>
        <thead><tr><th>Station</th><th>Status</th><th>Card reader</th><th>Last seen</th></tr></thead>
        <tbody>
        @foreach ($stations as $station)
            <tr>
                <td><b>{{ $station->name }}</b>@if ($station->location) <span class="muted">{{ $station->location }}</span>@endif</td>
                <td>@if ($station->isOnline())<span class="tag ok">Online</span>@else<span class="tag off">Offline</span>@endif</td>
                <td>
                    @if (! $station->isOnline() || $station->reader_ok === null)<span class="muted">—</span>
                    @elseif ($station->reader_ok)<span class="tag ok">Ready</span>
                    @else<span class="tag off">Not working</span>@endif
                </td>
                <td class="nowrap">{{ $station->last_seen_at?->format('Y-m-d H:i') ?? 'Never' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
@endsection
