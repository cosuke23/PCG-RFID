@extends('layout')
@section('title', 'Reader stations')
@section('content')
<div class="page-head">
    <h1>Reader stations</h1>
    <a href="{{ route('stations.create') }}" class="btn">Add station</a>
</div>

<p class="muted">
    A station is a PC with a card reader (gate kiosk, guard desk). To enrol a PC, log in as an admin <b>on that PC</b>,
    open this page and click <b>Enrol this PC</b>. Card checks and taps from it are then recorded against the station,
    and a kiosk uses the station's IN/OUT mode.
    @if ($required)
        <b>Only enrolled PCs can check cards or record taps</b> (REQUIRE_STATION=true).
    @else
        PCs that are not enrolled can still check cards and record taps. Set <code>REQUIRE_STATION=true</code> in <code>.env</code> to allow enrolled PCs only.
    @endif
</p>

<p class="card">
    This PC:
    @if ($thisPc)
        <b>enrolled as "{{ $thisPc->name }}"</b>@unless ($thisPc->is_active) <span class="tag off">Turned off</span>@endunless
    @else
        <b>not enrolled</b>
    @endif
</p>

<table>
    <thead><tr><th>Station</th><th>Mode</th><th>Status</th><th>Enrolled PC</th><th>Last seen</th><th>Card reader</th><th></th></tr></thead>
    <tbody>
    @forelse ($stations as $station)
        <tr>
            <td>
                <b>{{ $station->name }}</b>
                @if ($station->location)<br><span class="muted">{{ $station->location }}</span>@endif
            </td>
            <td>{{ \App\Models\Station::MODES[$station->mode] ?? $station->mode }}</td>
            <td>
                @if ($station->is_active)<span class="tag ok">On</span>@else<span class="tag off">Turned off</span>@endif
            </td>
            <td>
                @if ($station->isEnrolled())
                    {{ $station->enrolled_at->format('Y-m-d H:i') }}
                    <span class="muted">by {{ $station->enrolledBy?->name ?? '—' }}</span>
                    @if ($thisPc?->is($station))<span class="tag ok">This PC</span>@endif
                @else
                    <span class="muted">None</span>
                @endif
            </td>
            <td class="nowrap">
                @if ($station->last_seen_at)
                    @if ($station->isOnline())<span class="tag ok">Online</span>@else<span class="tag off">Offline</span>@endif
                    <br><span class="muted">{{ $station->last_seen_at->format('Y-m-d H:i') }} · {{ $station->last_ip }}</span>
                @else
                    <span class="muted">Never</span>
                @endif
            </td>
            <td>
                @if ($station->reader_ok === null)
                    <span class="muted">—</span>
                @elseif ($station->reader_ok)
                    <span class="tag ok">Ready</span> <span class="muted">{{ $station->reader_name }}</span>
                @else
                    <span class="tag off">Not working</span>
                @endif
            </td>
            <td>
                <div class="actions">
                    <a href="{{ route('stations.edit', $station) }}">Edit</a>
                    @if ($station->is_active && ! $thisPc?->is($station))
                        <form method="post" action="{{ route('stations.enrol', $station) }}"
                              onsubmit="return confirm(@js($station->isEnrolled() ? "Enrol this PC as \"{$station->name}\"? The PC enrolled now stops working as this station." : "Enrol this PC as \"{$station->name}\"?"))">
                            @csrf<button class="btn-link">Enrol this PC</button>
                        </form>
                    @endif
                    @if ($station->isEnrolled())
                        <form method="post" action="{{ route('stations.unenrol', $station) }}"
                              onsubmit="return confirm(@js("Remove the enrolled PC from \"{$station->name}\"?"))">
                            @csrf<button class="btn-link danger">Unenrol</button>
                        </form>
                    @endif
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">No stations yet. Add one for each PC with a card reader.</td></tr>
    @endforelse
    </tbody>
</table>
<p class="muted">"Online" means the Verify or kiosk page on that PC checked in within the last {{ \App\Models\Station::ONLINE_MINUTES }} minutes.</p>
@endsection
