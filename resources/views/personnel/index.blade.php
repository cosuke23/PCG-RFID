@extends('layout')
@section('title', 'Personnel')
@section('content')
<div class="page-head">
    <h1>Personnel</h1>
    @if (auth()->user()->canEditPersonnel())
        <div class="actions">
            <a href="{{ route('personnel.import') }}" class="btn btn-ghost">Import CSV</a>
            <a href="{{ route('personnel.create') }}" class="btn">Add personnel</a>
        </div>
    @endif
</div>

<form method="get" class="filters">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search service number or name" aria-label="Search">
    <select name="unit" aria-label="Unit">
        <option value="">All units</option>
        @foreach ($units as $unit)
            <option @selected(request('unit') === $unit)>{{ $unit }}</option>
        @endforeach
    </select>
    <select name="status" aria-label="Status">
        <option value="">Any status</option>
        @foreach (\App\Models\Personnel::STATUSES as $value => $label)
            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn btn-ghost">Filter</button>
</form>

@php($canPrint = auth()->user()->canEditPersonnel())
@if ($canPrint)
    <form id="print-form" method="get" action="{{ route('idcards.print') }}" class="filters">
        <button class="btn btn-ghost">Print ID cards for selected</button>
    </form>
@endif

<table>
    <thead><tr>
        @if ($canPrint)<th class="pick"><input type="checkbox" aria-label="Select all on this page" onclick="document.querySelectorAll('input[form=print-form]').forEach(c => c.checked = this.checked)"></th>@endif
        <th></th><th>Service no.</th><th>Rank</th><th>Name</th><th>Unit</th><th>Status</th>
    </tr></thead>
    <tbody>
    @forelse ($personnel as $person)
        <tr>
            @if ($canPrint)
                <td class="pick"><input type="checkbox" name="ids[]" value="{{ $person->id }}" form="print-form" aria-label="Select {{ $person->fullName() }}"></td>
            @endif
            <td class="thumb">
                @if ($person->photo_path)
                    <img src="{{ route('personnel.file', [$person, 'photo']) }}" alt="" loading="lazy">
                @endif
            </td>
            <td class="nowrap"><a href="{{ route('personnel.show', $person) }}">{{ $person->service_number }}</a></td>
            <td>{{ $person->rank }}</td>
            <td><a href="{{ route('personnel.show', $person) }}">{{ $person->last_name }}, {{ $person->first_name }} {{ $person->suffix }}</a></td>
            <td>{{ $person->unit }}</td>
            <td><span @class(['tag', 'ok' => $person->status === 'active', 'off' => $person->status !== 'active'])>{{ \App\Models\Personnel::STATUSES[$person->status] ?? $person->status }}</span></td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">No personnel found.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $personnel->links('pagination') }}
@endsection
