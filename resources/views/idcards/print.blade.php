<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Print ID cards · PCG RFID ID System</title>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/idcard.css') }}">
    {{-- Page size is switched by the script: CR80 card or A4 test sheet. --}}
    <style id="page-style">@page { size: 54mm 85.6mm; margin: 0; }</style>
</head>
<body class="side-front paper-card">

<div class="toolbar no-print">
    <div class="row">
        <a href="{{ url()->previous() === url()->current() ? route('personnel.index') : url()->previous() }}">‹ Back</a>
        <strong>Print {{ $people->count() }} ID card(s)</strong>
        @if ($stock !== null)
            <span @class(['stock-warn' => $stock < $people->count() || \App\Models\StockMovement::isLow($stock)])>Blank cards on hand: {{ $stock }}
                @if ($stock < $people->count()) · not enough for this batch @endif
            </span>
        @endif
    </div>

    <form method="get" class="row">
        @foreach ($people as $person)<input type="hidden" name="ids[]" value="{{ $person->id }}">@endforeach
        <label>Issued <input type="date" name="issued_on" value="{{ $issuedOn->toDateString() }}"></label>
        <label>Valid until <input type="date" name="valid_until" value="{{ $validUntil->toDateString() }}"></label>
        <button class="btn btn-ghost">Update dates</button>
    </form>

    <div class="row">
        <label>Side
            <select id="side">
                <option value="front">Front</option>
                <option value="back">Back</option>
            </select>
        </label>
        <label>Paper
            <select id="paper">
                <option value="card">PVC card (CR80)</option>
                <option value="a4">A4 test sheet (plain paper)</option>
            </select>
        </label>
        <label>Shift right (mm) <input id="offx" type="number" step="0.1" value="0"></label>
        <label>Shift down (mm) <input id="offy" type="number" step="0.1" value="0"></label>
        <label class="check"><input id="reverse" type="checkbox"> Reverse order</label>
        <button id="print" class="btn">Print</button>
    </div>

    <p class="help">
        Print dialog settings: paper size <b>CR80 / 54 × 86 mm</b> (A4 for the test sheet), margins <b>None</b>, scale <b>100%</b>.
        Print all fronts first, then turn the cards over and print the backs.
        Shift settings are saved on this PC.
    </p>

    @php
        $warnings = $people->flatMap(fn ($p) => array_filter([
            $p->photo_path ? null : "{$p->fullName()}: no photo",
            $p->signature_path ? null : "{$p->fullName()}: no signature",
            $p->consent_at ? null : "{$p->fullName()}: no privacy consent on file",
            $p->status === 'active' ? null : "{$p->fullName()}: status is {$p->status}",
        ]));
    @endphp
    @if ($warnings->isNotEmpty())
        <ul class="warnings">@foreach ($warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
    @endif
</div>

<div id="cards">
@foreach ($people as $person)
    <div class="pair">
        {{-- FRONT --}}
        <section class="face front">
            <header class="band-top">
                @if ($seal)<img src="{{ $seal }}" alt="" class="seal">@endif
                <div>
                    <div class="small">REPUBLIC OF THE PHILIPPINES</div>
                    <div class="agency">PHILIPPINE COAST GUARD</div>
                </div>
            </header>
            @if ($person->photo_path)
                <img src="{{ route('personnel.file', [$person, 'photo']) }}" alt="" class="photo">
            @else
                <div class="photo empty">PHOTO</div>
            @endif
            <div class="rank fit">{{ $person->rank }}</div>
            <div class="name fit">{{ mb_strtoupper($person->fullName()) }}</div>
            <div class="sn">SN: {{ $person->service_number }}</div>
            <div class="unit fit">{{ $person->unit }}</div>
            @if ($person->designation)<div class="designation fit">{{ $person->designation }}</div>@endif
            <footer class="band-bottom">VALID UNTIL {{ mb_strtoupper($validUntil->format('d M Y')) }}</footer>
        </section>

        {{-- BACK --}}
        <section class="face back">
            <div class="back-title">PHILIPPINE COAST GUARD</div>
            <dl>
                <dt>Service No.</dt><dd>{{ $person->service_number }}</dd>
                <dt>Blood Type</dt><dd>{{ $person->blood_type ?: '—' }}</dd>
                <dt>Station</dt><dd class="fit">{{ $person->station ?: $person->district ?: '—' }}</dd>
            </dl>
            <div class="emergency">
                <div class="label">IN CASE OF EMERGENCY, CONTACT</div>
                <div class="fit">{{ $person->emergency_contact_name ?: '—' }}</div>
                <div>{{ $person->emergency_contact_phone }}</div>
            </div>
            <div class="signature">
                @if ($person->signature_path)
                    <img src="{{ route('personnel.file', [$person, 'signature']) }}" alt="">
                @endif
                <div class="line">Signature of Bearer</div>
            </div>
            <div class="dates">
                <span>Issued: {{ $issuedOn->format('d M Y') }}</span>
                <span>Valid until: {{ $validUntil->format('d M Y') }}</span>
            </div>
            <p class="notice">
                This card is the property of the Philippine Coast Guard. It is not transferable.
                If found, please return it to the nearest Coast Guard station.
            </p>
        </section>
    </div>
@endforeach
</div>

<script>
(() => {
    const $ = (id) => document.getElementById(id);
    const cards = $('cards');
    const pairs = [...cards.children];
    const pageStyle = $('page-style');
    const ids = @json($people->pluck('id'));
    const dates = { issued_on: @json($issuedOn->toDateString()), valid_until: @json($validUntil->toDateString()) };

    // Shrink long text (names, units) until it fits its line.
    document.querySelectorAll('.fit').forEach((el) => {
        let size = parseFloat(getComputedStyle(el).fontSize);
        while (el.scrollWidth > el.clientWidth && size > 4) {
            el.style.fontSize = (size -= 0.25) + 'px';
        }
    });

    // Calibration knobs, remembered per PC.
    for (const id of ['offx', 'offy']) {
        $(id).value = localStorage.getItem('idcard.' + id) ?? 0;
        $(id).addEventListener('input', () => { localStorage.setItem('idcard.' + id, $(id).value); apply(); });
    }
    for (const id of ['side', 'paper', 'reverse']) {
        $(id).addEventListener('change', apply);
    }

    function apply() {
        cards.style.setProperty('--offx', (parseFloat($('offx').value) || 0) + 'mm');
        cards.style.setProperty('--offy', (parseFloat($('offy').value) || 0) + 'mm');
        document.body.className = `side-${$('side').value} paper-${$('paper').value}`;
        pageStyle.textContent = $('paper').value === 'a4'
            ? '@page { size: A4; margin: 10mm; }'
            : '@page { size: 54mm 85.6mm; margin: 0; }';
        (($('reverse').checked) ? [...pairs].reverse() : pairs).forEach((p) => cards.appendChild(p));
    }
    apply();

    $('print').addEventListener('click', async () => {
        await Promise.all([...document.images].map((img) => img.decode().catch(() => {})));
        window.print();

        // Only real card fronts count as printed cards. Test sheets and backs are not logged.
        if ($('paper').value !== 'card' || $('side').value !== 'front') return;
        if (!confirm(`Did all ${ids.length} card front(s) print? OK records them in the print log.`)) return;

        const res = await fetch(@json(route('idcards.log')), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
            },
            body: JSON.stringify({ ids, ...dates }),
        });
        alert(res.ok ? `${(await res.json()).logged} card(s) recorded in the print log.` : 'Could not save the print log. Please tell the administrator.');
    });
})();
</script>
</body>
</html>
