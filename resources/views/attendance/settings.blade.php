@extends('layout')
@section('title', 'Schedules and holidays')
@section('content')
@include('attendance._tabs')
<h1>Schedules and holidays</h1>
@if ($unassigned)
    <p class="muted">{{ $unassigned }} active personnel have no schedule. Without one, their taps are recorded but lateness and absences are not computed.</p>
@endif

<h2>Duty schedules</h2>
<p class="muted">An end time earlier than the start time means the shift ends the next day (night shift). Late = IN after start time plus grace minutes.</p>
<table>
    <thead><tr><th>Schedule</th><th>Personnel</th><th>Edit</th><th>Assign to a unit</th></tr></thead>
    <tbody>
    @forelse ($schedules as $s)
        <tr>
            <td>{{ $s->label() }}<br><span class="muted">Grace {{ $s->grace_minutes }} min</span></td>
            <td>{{ $s->personnel_count }}</td>
            <td>
                <details class="inline"><summary>Edit</summary>
                    <form method="post" action="{{ route('attendance.schedules.update', $s) }}" class="form">
                        @csrf @method('put')
                        @include('attendance._schedule_fields', ['s' => $s])
                        <button class="btn">Save</button>
                    </form>
                </details>
            </td>
            <td>
                <form method="post" action="{{ route('attendance.schedules.assign', $s) }}" class="filters"
                      onsubmit="return confirm('Give this schedule to every active person in the unit?')">
                    @csrf
                    <select name="unit" required aria-label="Unit">
                        <option value="">Unit…</option>
                        @foreach ($units as $unit)<option>{{ $unit }}</option>@endforeach
                    </select>
                    <button class="btn btn-ghost">Assign</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="4" class="muted">No schedules yet.</td></tr>
    @endforelse
    </tbody>
</table>

<form method="post" action="{{ route('attendance.schedules.store') }}" class="card form" style="margin-top:1rem">
    @csrf
    <fieldset>
        <legend>Add schedule</legend>
        @include('attendance._schedule_fields', ['s' => null])
    </fieldset>
    <div class="actions"><button class="btn">Add schedule</button></div>
</form>

<h2>Holidays</h2>
<p class="muted">No one is marked absent on a holiday. Add each year's regular and special non-working days.</p>
<form method="post" action="{{ route('attendance.holidays.store') }}" class="filters">
    @csrf
    <input type="date" name="date" required aria-label="Date">
    <input name="name" required maxlength="150" placeholder="Holiday name" aria-label="Holiday name">
    <button class="btn btn-ghost">Add holiday</button>
</form>
<table>
    <thead><tr><th>Date</th><th>Holiday</th><th></th></tr></thead>
    <tbody>
    @forelse ($holidays as $h)
        <tr>
            <td class="nowrap">{{ $h->date->format('D, d M Y') }}</td>
            <td>{{ $h->name }}</td>
            <td>
                <form method="post" action="{{ route('attendance.holidays.destroy', $h) }}" onsubmit="return confirm('Remove this holiday?')">
                    @csrf @method('delete')
                    <button class="btn-link danger">Remove</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="3" class="muted">No holidays entered.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
