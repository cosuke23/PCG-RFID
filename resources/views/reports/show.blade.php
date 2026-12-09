@extends('layout')
@section('title', $title)
@section('content')
<form method="get" class="filters no-print">
    <select name="type" aria-label="Report">
        @foreach (\App\Http\Controllers\ReportController::REPORTS as $key => $label)
            <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <label>From <input type="date" name="from" value="{{ $from->toDateString() }}"></label>
    <label>To <input type="date" name="to" value="{{ $to->toDateString() }}"></label>
    <select name="unit" aria-label="Unit">
        <option value="">All units</option>
        @foreach ($units as $u)<option @selected($unit === $u)>{{ $u }}</option>@endforeach
    </select>
    <button class="btn">Show</button>
    <a class="btn btn-ghost" href="{{ route('reports.export', request()->only('type', 'from', 'to', 'unit')) }}">Export CSV (Excel)</a>
    <button type="button" class="btn btn-ghost" onclick="window.print()">Print / Save as PDF</button>
</form>

<div class="report-head">
    <div class="print-only">PHILIPPINE COAST GUARD · PCG RFID ID System</div>
    <h1>{{ $title }}</h1>
    <p>{{ $period }} · {{ $unit ?: 'All units' }}</p>
</div>

<p class="summary">
    @foreach ($summary as $label => $value)<span class="tag">{{ $label }}: <b>{{ $value }}</b></span>@endforeach
</p>
@if (! empty($note))<p class="muted">{{ $note }}</p>@endif

<table class="report">
    <thead><tr>@foreach ($columns as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}" class="muted">Nothing in this period.</td></tr>
    @endforelse
    </tbody>
</table>
<p class="print-only muted">Generated {{ now()->format('d M Y H:i') }} by {{ auth()->user()->name }}.</p>
@endsection
