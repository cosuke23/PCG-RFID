@extends('layout')
@section('title', $person->fullName())
@section('content')
<div class="page-head">
    <h1>{{ $person->rank }} {{ $person->fullName() }}</h1>
    <div class="actions">
        @if (auth()->user()->canEditPersonnel())
            <a href="{{ route('idcards.print', ['ids' => [$person->id]]) }}" class="btn btn-ghost">Print ID card</a>
            <a href="{{ route('personnel.edit', $person) }}" class="btn">Edit</a>
        @endif
        @if (auth()->user()->isAdmin())
            <form method="post" action="{{ route('personnel.destroy', $person) }}"
                  onsubmit="return confirm('Delete this personnel record? It can be restored from the database by an administrator.')">
                @csrf @method('delete')
                <button class="btn btn-danger">Delete</button>
            </form>
        @endif
    </div>
</div>

<div class="profile">
    <div class="card media">
        @if ($person->photo_path)
            <img src="{{ route('personnel.file', [$person, 'photo']) }}" alt="ID photo of {{ $person->fullName() }}" class="photo">
        @else
            <div class="photo placeholder">No photo</div>
        @endif
        @if ($person->signature_path)
            <img src="{{ route('personnel.file', [$person, 'signature']) }}" alt="Signature" class="sig">
        @else
            <p class="muted">No signature</p>
        @endif
    </div>

    <dl class="card details">
        <dt>Service number</dt><dd>{{ $person->service_number }}</dd>
        <dt>Rank</dt><dd>{{ $person->rank }}</dd>
        <dt>Unit</dt><dd>{{ $person->unit }}</dd>
        <dt>District</dt><dd>{{ $person->district ?: '—' }}</dd>
        <dt>Station</dt><dd>{{ $person->station ?: '—' }}</dd>
        <dt>Designation</dt><dd>{{ $person->designation ?: '—' }}</dd>
        <dt>Blood type</dt><dd>{{ $person->blood_type ?: '—' }}</dd>
        <dt>Emergency contact</dt><dd>{{ $person->emergency_contact_name ?: '—' }} {{ $person->emergency_contact_phone }}</dd>
        <dt>Status</dt><dd>{{ \App\Models\Personnel::STATUSES[$person->status] ?? $person->status }}</dd>
        <dt>Privacy consent</dt><dd>{{ $person->consent_at ? 'On file since '.$person->consent_at->format('Y-m-d') : 'Not on file' }}</dd>
        <dt>Last updated</dt><dd>{{ $person->updated_at?->format('Y-m-d H:i') }}</dd>
    </dl>
</div>
@php($cards = $person->cards()->with(['registeredBy', 'releasedBy'])->get())
@php($active = $cards->firstWhere('status', 'active'))
@php($canEdit = auth()->user()->canEditPersonnel())
<div class="page-head">
    <h2>RFID card</h2>
    @if ($canEdit)
        <a href="{{ route('cards.create', $person) }}" class="btn btn-ghost">{{ $active ? 'Replace card' : 'Register card' }}</a>
    @endif
</div>
@if ($cards->isEmpty())
    <p class="muted">No card registered yet.</p>
@else
    <table>
        <thead><tr><th>Issue</th><th>Card UID</th><th>Status</th><th>Valid until</th><th>Registered</th><th>Released to holder</th><th>Notes</th></tr></thead>
        <tbody>
        @foreach ($cards as $card)
            <tr>
                <td>#{{ $card->issue_no }}</td>
                <td class="uid">{{ $card->displayUid() }}</td>
                <td>
                    @if ($card->status === 'active' && $card->isExpired())
                        <span class="tag result-expired">Expired</span>
                    @else
                        <span @class(['tag', 'ok' => $card->status === 'active', 'off' => $card->status !== 'active'])>{{ ucfirst($card->status) }}</span>
                    @endif
                    @if ($card->status === 'active' && $canEdit)
                        <details class="inline">
                            <summary>Revoke</summary>
                            <form method="post" action="{{ route('cards.revoke', $card) }}" class="filters"
                                  onsubmit="return confirm('Revoke this card? It stops working and cannot be registered again.')">
                                @csrf
                                <select name="revoke_reason" required aria-label="Reason">
                                    <option value="">Reason…</option>
                                    <option>Lost</option>
                                    <option>Damaged</option>
                                    <option>Stolen</option>
                                    <option>Separated from service</option>
                                </select>
                                <button class="btn btn-danger">Revoke</button>
                            </form>
                        </details>
                    @endif
                </td>
                <td class="nowrap">{{ $card->valid_until?->format('Y-m-d') ?? '—' }}</td>
                <td class="nowrap">{{ $card->created_at->format('Y-m-d') }} <span class="muted">{{ $card->registeredBy?->name }}</span></td>
                <td class="nowrap">
                    @if ($card->released_at)
                        {{ $card->released_at->format('Y-m-d') }} <span class="muted">{{ $card->releasedBy?->name }}</span>
                    @elseif ($card->status === 'active' && $canEdit)
                        <form method="post" action="{{ route('cards.release', $card) }}"
                              onsubmit="return confirm('Confirm the card was handed to the holder?')">
                            @csrf
                            <button class="btn btn-ghost">Mark released</button>
                        </form>
                    @else
                        <span class="muted">Not released</span>
                    @endif
                </td>
                <td>{{ $card->revoke_reason }} @if ($card->revoked_at)<span class="muted">({{ $card->revoked_at->format('Y-m-d') }})</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@php($prints = $person->prints()->with('user')->get())
@if ($prints->isNotEmpty())
    <h2>Printed cards</h2>
    <table>
        <thead><tr><th>Printed</th><th>Issued</th><th>Valid until</th><th>Printed by</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($prints as $print)
            <tr>
                <td>{{ $print->created_at->format('Y-m-d H:i') }}</td>
                <td>{{ $print->issued_on->format('Y-m-d') }}</td>
                <td>{{ $print->valid_until->format('Y-m-d') }}</td>
                <td>{{ $print->user?->name ?? '—' }}</td>
                <td>{!! $print->spoiled_at ? '<span class="tag off">Spoiled</span>' : '<span class="tag ok">Good</span>' !!}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<p><a href="{{ route('personnel.index') }}">‹ Back to list</a></p>
@endsection
