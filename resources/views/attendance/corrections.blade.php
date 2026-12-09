@extends('layout')
@section('title', 'Attendance corrections')
@section('content')
@include('attendance._tabs')
<h1>Attendance corrections</h1>
<p class="muted">For a missed tap (forgotten card, reader down). Card taps are never changed. A correction counts only after an administrator who did not enter it approves it.</p>

<form method="post" action="{{ route('attendance.corrections.store') }}" class="card form">
    @csrf
    <fieldset class="grid">
        <legend>New correction</legend>
        <label>Service number <input name="service_number" value="{{ old('service_number') }}" required maxlength="30"></label>
        <label>Duty date <input type="date" name="duty_date" value="{{ old('duty_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <label>Type
            <select name="type">
                <option value="in" @selected(old('type') === 'in')>IN</option>
                <option value="out" @selected(old('type') === 'out')>OUT</option>
            </select>
        </label>
        <label>Actual time <input type="datetime-local" name="logged_at" value="{{ old('logged_at') }}" required>
            <small>For a night shift OUT after midnight, use the next day's date.</small>
        </label>
        <label>Reason <input name="reason" value="{{ old('reason') }}" required maxlength="200" placeholder="e.g. Forgot ID card, logbook signed"></label>
    </fieldset>
    <div class="actions"><button class="btn">Submit for approval</button></div>
</form>

<h2>Waiting for approval</h2>
<table>
    <thead><tr><th>Personnel</th><th>Duty date</th><th>Type</th><th>Time</th><th>Reason</th><th>Entered by</th><th></th></tr></thead>
    <tbody>
    @forelse ($pending as $log)
        <tr>
            <td>{{ $log->personnel?->rank }} {{ $log->personnel?->fullName() }} <span class="muted">{{ $log->personnel?->service_number }}</span></td>
            <td class="nowrap">{{ $log->duty_date->format('Y-m-d') }}</td>
            <td>{{ strtoupper($log->type) }}</td>
            <td class="nowrap">{{ $log->logged_at->format('Y-m-d H:i') }}</td>
            <td>{{ $log->reason }}</td>
            <td>{{ $log->recordedBy?->name }}</td>
            <td class="nowrap">
                @if (auth()->user()->isAdmin() && $log->recorded_by !== auth()->id())
                    <form method="post" action="{{ route('attendance.corrections.decide', $log) }}" class="actions">
                        @csrf
                        <button name="decision" value="approved" class="btn">Approve</button>
                        <button name="decision" value="denied" class="btn btn-danger">Deny</button>
                    </form>
                @else
                    <span class="muted">Needs another administrator</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">Nothing waiting.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Recently decided</h2>
<table>
    <thead><tr><th>Personnel</th><th>Duty date</th><th>Type</th><th>Time</th><th>Reason</th><th>Entered by</th><th>Decision</th></tr></thead>
    <tbody>
    @forelse ($decided as $log)
        <tr>
            <td>{{ $log->personnel?->rank }} {{ $log->personnel?->fullName() }}</td>
            <td class="nowrap">{{ $log->duty_date->format('Y-m-d') }}</td>
            <td>{{ strtoupper($log->type) }}</td>
            <td class="nowrap">{{ $log->logged_at->format('Y-m-d H:i') }}</td>
            <td>{{ $log->reason }}</td>
            <td>{{ $log->recordedBy?->name }}</td>
            <td><span @class(['tag', 'ok' => $log->status === 'approved', 'off' => $log->status === 'denied'])>{{ ucfirst($log->status) }}</span>
                <span class="muted">{{ $log->decidedBy?->name }}, {{ $log->decided_at?->format('Y-m-d') }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">None yet.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
