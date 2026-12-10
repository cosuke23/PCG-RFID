@extends('layout')
@section('title', $station->exists ? 'Edit station' : 'Add station')
@section('content')
<h1>{{ $station->exists ? 'Edit station' : 'Add station' }}</h1>
<form method="post" action="{{ $station->exists ? route('stations.update', $station) : route('stations.store') }}" class="card form">
    @csrf
    @if ($station->exists) @method('put') @endif

    <label>Station name (shown on the kiosk and in attendance records)
        <input name="name" value="{{ old('name', $station->name) }}" required maxlength="50" placeholder="Main gate">
    </label>
    <label>Location
        <input name="location" value="{{ old('location', $station->location) }}" maxlength="150" placeholder="CGS Manila, Gate 1">
    </label>
    <label>Kiosk mode
        <select name="mode">
            @foreach (\App\Models\Station::MODES as $value => $label)
                <option value="{{ $value }}" @selected(old('mode', $station->mode) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="check">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $station->is_active))>
        Station on (turned off: its PC can no longer check cards or record taps)
    </label>
    <div class="actions">
        <button class="btn">Save</button>
        <a href="{{ route('stations.index') }}">Cancel</a>
    </div>
</form>
@endsection
