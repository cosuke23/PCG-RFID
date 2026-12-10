@extends('layout')
@section('title', 'Verify ID')
@section('content')
<div class="page-head">
    <h1>Verify ID card
        @if ($station)<span class="tag ok" title="Checks from this PC are recorded against this station">{{ $station->name }}</span>@endif
    </h1>
    <form id="manual" class="filters" autocomplete="off">
        <input id="manual-uid" placeholder="Keyboard reader or typed UID" aria-label="Card UID" class="uid">
        <button class="btn btn-ghost">Check</button>
    </form>
</div>

<div class="reader-status" id="reader-status" role="status" aria-live="polite">Checking the card reader…</div>

<section id="result" class="verify-result" data-result="idle" aria-live="assertive">
    <div class="verify-photo"><img id="r-photo" alt="" hidden><span id="r-nophoto">Tap a card</span></div>
    <div class="verify-body">
        <div id="r-label" class="verify-label">WAITING FOR CARD</div>
        <div id="r-name" class="verify-name"></div>
        <dl class="verify-details">
            <dt>Service no.</dt><dd id="r-sn">—</dd>
            <dt>Unit</dt><dd id="r-unit">—</dd>
            <dt>Valid until</dt><dd id="r-valid">—</dd>
            <dt>Card</dt><dd id="r-uid" class="uid">—</dd>
            <dt>Checked</dt><dd id="r-time">—</dd>
        </dl>
        <p id="r-note" class="verify-note"></p>
    </div>
</section>

<h2>My recent checks</h2>
<table>
    <thead><tr><th>Time</th><th>Result</th><th>Personnel</th><th>Card</th></tr></thead>
    <tbody id="recent">
    @forelse ($recent as $scan)
        <tr>
            <td class="nowrap">{{ $scan->created_at->format('Y-m-d H:i:s') }}</td>
            <td><span class="tag result-{{ $scan->result }}">{{ $scan->label() }}</span></td>
            <td>{{ $scan->personnel ? $scan->personnel->rank.' '.$scan->personnel->fullName() : '—' }}</td>
            <td class="uid">{{ implode(' ', str_split($scan->uid, 2)) }}</td>
        </tr>
    @empty
        <tr class="empty"><td colspan="4" class="muted">No checks yet.</td></tr>
    @endforelse
    </tbody>
</table>

<script src="{{ \App\Support\Asset::url('js/reader.js') }}"></script>
<script>
(() => {
    const bridge = @json($bridgeUrl);
    const checkUrl = @json(route('verify.check'));
    const csrf = @json(csrf_token());
    const $ = (id) => document.getElementById(id);
    const say = (text, kind) => { $('reader-status').textContent = text; $('reader-status').dataset.kind = kind || ''; };
    const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    async function check(uid) {
        const res = await fetch(checkUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ uid }),
        });
        if (res.status === 419 || res.status === 401) { location.reload(); return; }
        const r = await res.json();
        if (!res.ok) { say(r.message || 'Could not check the card.', 'warn'); return; }
        show(r);
    }

    function show(r) {
        const p = r.person;
        $('result').dataset.result = r.result;
        $('r-label').textContent = r.label;
        $('r-name').textContent = p ? `${p.rank} ${p.name}` : '';
        $('r-sn').textContent = p?.service_number ?? '—';
        $('r-unit').textContent = p?.unit ?? '—';
        $('r-valid').textContent = r.valid_until ?? '—';
        $('r-uid').textContent = r.uid;
        $('r-time').textContent = r.time;
        $('r-note').textContent = r.note ?? '';
        $('r-photo').hidden = !p?.photo;
        $('r-nophoto').hidden = !!p?.photo;
        $('r-nophoto').textContent = p ? 'No photo' : '?';
        if (p?.photo) $('r-photo').src = p.photo;

        document.querySelector('#recent tr.empty')?.remove();
        $('recent').insertAdjacentHTML('afterbegin', `<tr><td class="nowrap">${esc(r.time)}</td>`
            + `<td><span class="tag result-${esc(r.result)}">${esc(r.label)}</span></td>`
            + `<td>${p ? esc(p.rank + ' ' + p.name) : '—'}</td><td class="uid">${esc(r.uid)}</td></tr>`);
        while ($('recent').rows.length > 10) $('recent').deleteRow(-1);
    }

    // Keyboard-type readers type the UID and press Enter here. Also works for typing a UID by hand.
    $('manual').addEventListener('submit', (e) => {
        e.preventDefault();
        const uid = $('manual-uid').value.trim();
        $('manual-uid').value = '';
        if (uid) check(uid);
    });

    listenForCards(bridge, check, say);
    stationHeartbeat(@json(route('stations.heartbeat')), csrf);
})();
</script>
@endsection
