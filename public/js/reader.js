// Shared card-reader loop for the Verify and Attendance kiosk pages.
// Talks to the local reader bridge (reader-bridge/start-reader-bridge.cmd).
//
// listenForCards(bridgeUrl, onCard, onStatus)
//   onCard(uid)              awaited before the next card is read
//   onStatus(text, kind)     kind: 'ready' | 'warn'
// A card left on the reader is reported once; lift it off and tap again to read it again.
window.readerState = { ok: false, name: null };

window.listenForCards = function (bridgeUrl, onCardRead, onStatusText) {
    const onCard = onCardRead;
    // Remember the reader's state for stationHeartbeat().
    const onStatus = (text, kind) => { window.readerState.ok = kind === 'ready'; onStatusText(text, kind); };
    const get = (path) => fetch(bridgeUrl + path, { cache: 'no-store' }).then((r) => r.json());
    const notRunning = 'The reader program is not running on this PC. Start "start-reader-bridge.cmd" in the reader-bridge folder and reload this page.';

    async function loop() {
        let last = '';
        while (true) {
            let r;
            try { r = await get(`/uid?timeout=10&skip=${last}`); } catch { onStatus(notRunning, 'warn'); return; }
            if (r.ok) { last = r.uid; onStatus('Reader ready. Tap a card.', 'ready'); await onCard(r.uid); continue; }
            if (r.error === 'timeout') { last = ''; continue; }   // card lifted off: same card may be read again
            if (r.error === 'still_present') continue;           // same card still on the reader
            onStatus(r.message, 'warn');
            await new Promise((res) => setTimeout(res, 3000));
        }
    }

    get('/status').then((s) => {
        if (!s.ok) return onStatus(s.message + ' Then reload this page.', 'warn');
        window.readerState.name = s.reader;
        onStatus('Reader ready (' + s.reader + '). Tap a card.', 'ready');
        loop();
    }).catch(() => onStatus(notRunning, 'warn'));
};

// Tells the server every minute that this page is open and whether its card reader works.
// The server records it only if this PC is an enrolled station (Stations page).
window.stationHeartbeat = function (url, csrf) {
    const beat = () => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ reader_ok: window.readerState.ok, reader_name: window.readerState.name }),
    }).catch(() => {});
    setTimeout(beat, 5000); // after the first reader check
    setInterval(beat, 60000);
};
