@extends('layout')
@section('title', 'Scan log')
@section('content')
<div class="page-head">
    <h1>Scan log</h1>
    <form method="get" class="filters">
        <input type="date" name="date" value="{{ request('date') }}" aria-label="Date">
        <select name="result" aria-label="Result">
            <option value="">All results</option>
            @foreach (\App\Models\Scan::RESULTS as $value => $label)
                <option value="{{ $value }}" @selected(request('result') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="station" aria-label="Station">
            <option value="">All stations</option>
            @foreach ($stations as $station)
                <option value="{{ $station->id }}" @selected(request('station') == $station->id)>{{ $station->name }}</option>
            @endforeach
        </select>
        <button class="btn btn-ghost">Filter</button>
    </form>
</div>
<table>
    <thead><tr><th>Time</th><th>Result</th><th>Personnel</th><th>Card UID</th><th>Station</th><th>Checked by</th></tr></thead>
    <tbody>
    @forelse ($scans as $scan)
        <tr>
            <td class="nowrap">{{ $scan->created_at->format('Y-m-d H:i:s') }}</td>
            <td><span class="tag result-{{ $scan->result }}">{{ $scan->label() }}</span></td>
            <td>
                @if ($scan->personnel)
                    <a href="{{ route('personnel.show', $scan->personnel_id) }}">{{ $scan->personnel->rank }} {{ $scan->personnel->fullName() }}</a>
                    <span class="muted">{{ $scan->personnel->service_number }}</span>
                @else
                    —
                @endif
            </td>
            <td class="uid">{{ implode(' ', str_split($scan->uid, 2)) }}</td>
            <td>{{ $scan->station?->name ?? '—' }}</td>
            <td>{{ $scan->user?->name ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No scans.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $scans->links('pagination') }}
@endsection
