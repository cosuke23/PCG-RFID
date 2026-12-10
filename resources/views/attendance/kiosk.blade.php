<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Attendance kiosk · PCG RFID ID System</title>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/app.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/kiosk.css') }}">
</head>
<body class="kiosk">
<header class="kiosk-head">
    <strong>PHILIPPINE COAST GUARD · ATTENDANCE</strong>
    <span id="station-label"></span>
    <details class="kiosk-settings">
        <summary>Station settings</summary>
        @if ($station)
            {{-- Enrolled PC: name and mode are set by an admin on the Stations page. --}}
            <p>Enrolled station: <b>{{ $station->name }}</b><br>{{ \App\Models\Station::MODES[$station->mode] }}</p>
            <input type="hidden" id="station" value="{{ $station->name }}">
            <input type="hidden" id="mode" value="{{ $station->mode }}">
        @else
            <label>Station name <input id="station" maxlength="50"></label>
            <label>Mode
                <select id="mode">
                    <option value="auto">Automatic (IN, then OUT)</option>
                    <option value="in">IN only</option>
                    <option value="out">OUT only</option>
                </select>
            </label>
        @endif
        <a href="{{ route('personnel.index') }}">Exit kiosk</a>
    </details>
</header>

<main class="kiosk-main">
    <div id="clock" class="kiosk-clock">--:--:--</div>
    <div id="date" class="kiosk-date"></div>

    <section id="panel" class="kiosk-panel" data-outcome="idle" aria-live="assertive">
        <div class="kiosk-photo"><img id="k-photo" alt="" hidden><span id="k-nophoto">TAP YOUR ID</span></div>
        <div>
            <div id="k-label" class="kiosk-label">TAP YOUR ID CARD</div>
            <div id="k-name" class="kiosk-name"></div>
            <div id="k-unit" class="kiosk-unit"></div>
            <div id="k-message" class="kiosk-message"></div>
        </div>
    </section>

    <div class="reader-status" id="reader-status" role="status">Checking the card reader…</div>
    <form id="manual" autocomplete="off" class="kiosk-manual">
        <input id="manual-uid" placeholder="Keyboard reader / UID" aria-label="Card UID" class="uid">
    </form>
</main>

<script src="{{ \App\Support\Asset::url('js/reader.js') }}"></script>
<script>
(() => {
    const $ = (id) => document.getElementById(id);
    const tapUrl = @json(route('attendance.tap'));
    const csrf = @json(csrf_token());
    // Show the server's clock, not this PC's, so the screen matches what is recorded.
    const offset = {{ now()->getTimestampMs() }} - Date.now();
    let resetTimer;

    const enrolled = @json($station !== null);
    const modeLabels = @json(\App\Models\Station::MODES);
    if (!enrolled) {
        // Not an enrolled station: settings are remembered on this PC.
        $('station').value = localStorage.getItem('kiosk.station') || 'Station 1';
        $('mode').value = localStorage.getItem('kiosk.mode') || 'auto';
        for (const id of ['station', 'mode']) {
            $(id).addEventListener('change', () => { localStorage.setItem('kiosk.' + id, $(id).value); showStation(); });
        }
    }
    function showStation() { $('station-label').textContent = `${$('station').value} · ${modeLabels[$('mode').value]}`; }
    showStation();

    setInterval(() => {
        const now = new Date(Date.now() + offset);
        $('clock').textContent = now.toLocaleTimeString('en-PH', { hour12: false, timeZone: 'Asia/Manila' });
        $('date').textContent = now.toLocaleDateString('en-PH', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', timeZone: 'Asia/Manila' });
    }, 250);

    const say = (text, kind) => { $('reader-status').textContent = text; $('reader-status').dataset.kind = kind || ''; };

    function show(r) {
        const p = r.person;
        $('panel').dataset.outcome = r.outcome === 'ok' ? r.type : r.outcome;
        $('k-label').textContent = r.outcome === 'ok' ? `${r.label} · ${r.time}` : r.label;
        $('k-name').textContent = p ? `${p.rank} ${p.name}` : 'Unknown card';
        $('k-unit').textContent = p ? `${p.service_number} · ${p.unit}` : '';
        $('k-message').textContent = r.message || '';
        $('k-photo').hidden = !p?.photo;
        $('k-nophoto').hidden = !!p?.photo;
        $('k-nophoto').textContent = p ? 'NO PHOTO' : '?';
        if (p?.photo) $('k-photo').src = p.photo;
        clearTimeout(resetTimer);
        resetTimer = setTimeout(reset, 8000);
    }

    function reset() {
        $('panel').dataset.outcome = 'idle';
        $('k-label').textContent = 'TAP YOUR ID CARD';
        for (const id of ['k-name', 'k-unit', 'k-message']) $(id).textContent = '';
        $('k-photo').hidden = true;
        $('k-nophoto').hidden = false;
        $('k-nophoto').textContent = 'TAP YOUR ID';
    }

    async function tap(uid) {
        try {
            const res = await fetch(tapUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ uid, mode: $('mode').value, station: $('station').value }),
            });
            if (res.status === 419 || res.status === 401) { location.reload(); return; }
            const r = await res.json();
            if (!res.ok) { say(r.message || 'Could not record the tap.', 'warn'); return; }
            show(r);
        } catch {
            say('Cannot reach the attendance server. Check the network.', 'warn');
        }
    }

    // Keyboard-type readers type the UID and press Enter.
    $('manual').addEventListener('submit', (e) => {
        e.preventDefault();
        const uid = $('manual-uid').value.trim();
        $('manual-uid').value = '';
        if (uid) tap(uid);
    });
    // Keep the box focused so keyboard-type readers always type into it.
    $('manual-uid').focus();
    document.addEventListener('click', (e) => { if (!e.target.closest('.kiosk-settings')) $('manual-uid').focus(); });

    listenForCards(@json($bridgeUrl), tap, say);
    stationHeartbeat(@json(route('stations.heartbeat')), csrf);
})();
</script>
</body>
</html>
