@extends('layout')
@section('title', 'Expiring IDs')
@section('content')
@include('idcards._tabs')
<div class="page-head">
    <h1>Expiring IDs</h1>
    <form method="get" class="filters">
        <select name="days" onchange="this.form.submit()" aria-label="Window">
            @foreach ([30, 60, 90] as $d)
                <option value="{{ $d }}" @selected($days === $d)>Expired or expiring within {{ $d }} days</option>
            @endforeach
        </select>
    </form>
</div>
<p class="muted">
    To renew: tick the people, print new cards, then open each person and use <b>Replace card</b> to tap the new card.
    The old card is revoked automatically.
</p>

<form id="renew-form" method="get" action="{{ route('idcards.print') }}" class="filters">
    <button class="btn btn-ghost">Print renewal cards for selected</button>
</form>

<table>
    <thead><tr>
        <th class="pick"><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('input[form=renew-form]').forEach(c => c.checked = this.checked)"></th>
        <th>Personnel</th><th>Unit</th><th>Card</th><th>Valid until</th><th>Days left</th>
    </tr></thead>
    <tbody>
    @forelse ($cards as $card)
        @php($left = $card->daysLeft())
        <tr>
            <td class="pick"><input type="checkbox" name="ids[]" value="{{ $card->personnel_id }}" form="renew-form" aria-label="Select {{ $card->personnel->fullName() }}"></td>
            <td><a href="{{ route('personnel.show', $card->personnel_id) }}">{{ $card->personnel->rank }} {{ $card->personnel->fullName() }}</a> <span class="muted">{{ $card->personnel->service_number }}</span></td>
            <td>{{ $card->personnel->unit }}</td>
            <td class="uid">#{{ $card->issue_no }} · {{ $card->displayUid() }}</td>
            <td class="nowrap">{{ $card->valid_until->format('Y-m-d') }}</td>
            <td>
                @if ($left < 0)
                    <span class="tag result-revoked">Expired {{ abs($left) }} day(s) ago</span>
                @elseif ($left === 0)
                    <span class="tag result-expired">Last day today</span>
                @else
                    <span class="tag result-expired">{{ $left }} day(s)</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No active cards expire within {{ $days }} days.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
