@extends('layout')
@section('title', 'Audit log')
@section('content')
<div class="page-head">
    <h1>Audit log</h1>
    <form method="get" class="filters">
        <select name="action" onchange="this.form.submit()">
            <option value="">All actions</option>
            @foreach ($actions as $action)
                <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
            @endforeach
        </select>
    </form>
</div>
<table>
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($logs as $log)
        <tr>
            <td class="nowrap">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
            <td>{{ $log->user?->name ?? '—' }}</td>
            <td><span class="tag">{{ $log->action }}</span></td>
            <td class="nowrap">{{ $log->subjectLabel() }}</td>
            <td>
                @if ($log->changes)
                    <details><summary>{{ count($log->changes) }} field(s)</summary>
                        <pre>{{ json_encode($log->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </details>
                @endif
            </td>
            <td>{{ $log->ip }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No entries.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $logs->links('pagination') }}
@endsection
