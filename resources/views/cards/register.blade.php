@extends('layout')
@section('title', 'Register card')
@section('content')
<h1>Register RFID card</h1>
<p>For <b>{{ $person->rank }} {{ $person->fullName() }}</b> · {{ $person->service_number }}</p>

<form method="post" action="{{ route('cards.store', $person) }}" class="card form" id="card-form">
    @csrf
    <div class="reader-status" id="reader-status" role="status" aria-live="polite">Checking the card reader…</div>

    <label>Card UID
        <input name="uid" id="uid" value="{{ old('uid') }}" autocomplete="off" autofocus required
               placeholder="Tap the card on the reader" class="uid-input">
        <small>Filled in automatically when the card is tapped. With a keyboard-type reader, click here first and tap the card. You can also type the UID.</small>
    </label>

    <label>Valid until
        <input type="date" name="valid_until" value="{{ old('valid_until', $validUntil->toDateString()) }}" min="{{ today()->toDateString() }}" required>
        <small>
            @if ($print)
                Taken from the card printed {{ $print->created_at->format('d M Y') }} (valid until {{ $print->valid_until->format('d M Y') }}). It must match the date on the card.
            @else
                No printed card waiting for this person. Enter the date shown on the card.
            @endif
        </small>
    </label>

    @if ($activeCard)
        <label class="check">
            <input type="checkbox" name="replace" value="1" @checked(old('replace'))>
            Replace the current card {{ $activeCard->displayUid() }}. The old card is revoked and stops working.
        </label>
    @endif

    <div class="actions">
        <button class="btn">Register card</button>
        <a href="{{ route('personnel.show', $person) }}">Cancel</a>
    </div>
</form>

<script>
(() => {
    const bridge = @json($bridgeUrl);
    const statusEl = document.getElementById('reader-status');
    const uid = document.getElementById('uid');
    const say = (text, kind) => { statusEl.textContent = text; statusEl.dataset.kind = kind || ''; };
    const get = (path) => fetch(bridge + path, { cache: 'no-store' }).then((r) => r.json());

    async function listen() {
        // Keep waiting for a tap until a UID is in the box or the page is left.
        while (!uid.value) {
            let r;
            try { r = await get('/uid?timeout=10'); } catch { return offline(); }
            if (r.ok) {
                uid.value = r.uid;
                say('Card read: ' + r.uid.match(/../g).join(' ') + '. Click "Register card".', 'ok');
                return;
            }
            if (r.error !== 'timeout') { say(r.message, 'warn'); await new Promise((res) => setTimeout(res, 2000)); }
        }
    }

    function offline() {
        say('The reader program is not running on this PC. Start "start-reader-bridge.cmd" in the reader-bridge folder and reload this page, or type the UID.', 'warn');
    }

    get('/status').then((s) => {
        if (!s.ok) return say(s.message + ' Then reload this page.', 'warn');
        say('Reader ready (' + s.reader + '). Tap the card on the reader.', 'ready');
        listen();
    }).catch(offline);
})();
</script>
@endsection
