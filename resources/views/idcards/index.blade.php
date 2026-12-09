@extends('layout')
@section('title', 'Card print log')
@section('content')
@include('idcards._tabs')
<div class="page-head">
    <h1>Card print log</h1>
    <p class="muted">{{ $goodCount }} good · {{ $spoiledCount }} spoiled</p>
</div>
<p class="muted">Each row is one physical card front printed. Mark a card spoiled if it misprinted, so the card stock count stays correct.</p>
<table>
    <thead><tr><th>Printed</th><th>Personnel</th><th>Issued</th><th>Valid until</th><th>Printed by</th><th>Status</th></tr></thead>
    <tbody>
    @forelse ($prints as $print)
        <tr>
            <td class="nowrap">{{ $print->created_at->format('Y-m-d H:i') }}</td>
            <td>
                <a href="{{ route('personnel.show', $print->personnel_id) }}">{{ $print->personnel->service_number }} · {{ $print->personnel->last_name }}, {{ $print->personnel->first_name }}</a>
            </td>
            <td class="nowrap">{{ $print->issued_on->format('Y-m-d') }}</td>
            <td class="nowrap">{{ $print->valid_until->format('Y-m-d') }}</td>
            <td>{{ $print->user?->name ?? '—' }}</td>
            <td>
                @if ($print->spoiled_at)
                    <span class="tag off">Spoiled</span> <span class="muted">{{ $print->spoil_reason }}</span>
                @else
                    <span class="tag ok">Good</span>
                    <details class="inline">
                        <summary>Mark spoiled</summary>
                        <form method="post" action="{{ route('idcards.spoil', $print) }}" class="filters">
                            @csrf
                            <input name="spoil_reason" required maxlength="200" placeholder="Reason, e.g. ink smear" aria-label="Reason">
                            <button class="btn btn-danger">Save</button>
                        </form>
                    </details>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No cards printed yet.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $prints->links('pagination') }}
@endsection
