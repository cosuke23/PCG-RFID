@extends('layout')
@section('title', 'Attendance')
@section('content')
@include('attendance._tabs')
@php($key = $date->toDateString())
@php($L = \App\Support\DailyAttendance::LABELS)
<div class="page-head">
    <h1>Attendance · {{ $date->format('l, d M Y') }}</h1>
    <form method="get" class="filters">
        <input type="date" name="date" value="{{ $key }}" aria-label="Date">
        <select name="unit" aria-label="Unit">
            <option value="">All units</option>
            @foreach ($units as $unit)<option @selected(request('unit') === $unit)>{{ $unit }}</option>@endforeach
        </select>
        <button class="btn btn-ghost">Show</button>
        <a class="btn btn-ghost" href="{{ route('attendance.export', request()->only('date', 'unit')) }}">Export CSV</a>
    </form>
</div>

<p class="summary">
    @foreach (['present', 'on_duty', 'not_in_yet', 'absent', 'no_out', 'holiday', 'rest', 'no_schedule'] as $s)
        @if (! empty($counts[$s]))<span class="tag status-{{ $s }}">{{ $L[$s] }}: {{ $counts[$s] }}</span>@endif
    @endforeach
    @if ($counts['late'])<span class="tag status-late">Late: {{ $counts['late'] }}</span>@endif
</p>

<table>
    <thead><tr><th>Personnel</th><th>Unit</th><th>Schedule</th><th>IN</th><th>OUT</th><th>Late</th><th>Undertime</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($people as $p)
        @php($r = $rows[$p->id][$key])
        <tr>
            <td><a href="{{ route('personnel.show', $p) }}">{{ $p->rank }} {{ $p->fullName() }}</a> <span class="muted">{{ $p->service_number }}</span></td>
            <td>{{ $p->unit }}</td>
            <td class="muted">{{ $p->schedule ? $p->schedule->start_time.'–'.$p->schedule->end_time : '—' }}</td>
            <td class="nowrap">{{ $r['in']?->format('H:i') }}</td>
            <td class="nowrap">{{ $r['out'] ? ($r['out']->toDateString() === $key ? $r['out']->format('H:i') : $r['out']->format('H:i').' +1d') : '' }}</td>
            <td>@if ($r['late'])<span class="tag status-late">{{ \App\Support\DailyAttendance::minutes($r['late']) }}</span>@endif</td>
            <td>{{ \App\Support\DailyAttendance::minutes($r['undertime']) }}</td>
            <td><span class="tag status-{{ $r['status'] }}">{{ $L[$r['status']] }}</span> <span class="muted">{{ $r['holiday'] }}</span></td>
            <td><a href="{{ route('attendance.dtr', [$p, 'month' => $date->format('Y-m')]) }}">DTR</a></td>
        </tr>
    @empty
        <tr><td colspan="9" class="muted">No active personnel.</td></tr>
    @endforelse
    </tbody>
</table>

@if ($rejected->isNotEmpty())
    <h2>Refused taps</h2>
    <table>
        <thead><tr><th>Time</th><th>Result</th><th>Personnel</th><th>Card</th><th>Station</th></tr></thead>
        <tbody>
        @foreach ($rejected as $log)
            <tr>
                <td class="nowrap">{{ $log->logged_at->format('H:i:s') }}</td>
                <td><span class="tag result-{{ $log->rejected_reason }}">{{ \App\Models\Scan::RESULTS[$log->rejected_reason] ?? $log->rejected_reason }}</span></td>
                <td>{{ $log->personnel ? $log->personnel->rank.' '.$log->personnel->fullName() : '—' }}</td>
                <td class="uid">{{ implode(' ', str_split((string) $log->uid, 2)) }}</td>
                <td>{{ $log->station }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
@endsection
