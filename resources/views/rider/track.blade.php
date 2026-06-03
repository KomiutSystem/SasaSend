<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title>SasaSend — Rider Tracking</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body { font-family: system-ui, sans-serif; margin: 0; padding: 1.25rem;
               display: flex; flex-direction: column; gap: 1rem; max-width: 520px;
               margin-inline: auto; }
        h1 { font-size: 1.15rem; margin: 0; }
        .code { font-family: ui-monospace, monospace; opacity: .7; }
        .card { border: 1px solid color-mix(in srgb, currentColor 18%, transparent);
                border-radius: 14px; padding: 1rem; }
        button { font-size: 1rem; padding: .85rem 1rem; border-radius: 12px; border: 0;
                 width: 100%; cursor: pointer; background: #16a34a; color: #fff; }
        button.stop { background: #dc2626; }
        button:disabled { opacity: .5; cursor: default; }
        .row { display: flex; justify-content: space-between; gap: .5rem; font-size: .9rem; }
        .muted { opacity: .65; }
        #status { font-weight: 600; }
    </style>
</head>
<body>
    <h1>SasaSend Rider Tracking</h1>
    <div class="muted">Parcel <span class="code">{{ $trackingCode }}</span></div>

    @unless($trackable)
        <div class="card">This parcel is not currently out for delivery, so location sharing is off.</div>
    @endunless

    <div class="card">
        <div class="row"><span>Status</span><span id="status">Idle</span></div>
        <div class="row"><span>Last sent</span><span id="last" class="muted">—</span></div>
        <div class="row"><span>Pings</span><span id="count" class="muted">0</span></div>
    </div>

    <button id="toggle">Start sharing my location</button>
    <p class="muted" style="font-size:.8rem">Keep this page open while delivering. Your location is shared only until the parcel is delivered, and the recipient never sees your name or number.</p>

    <script>
        const TOKEN = @json($token);
        const ENDPOINT = `/api/rider/${TOKEN}/location`;
        const INTERVAL_MS = 10000;

        const $status = document.getElementById('status');
        const $last = document.getElementById('last');
        const $count = document.getElementById('count');
        const $toggle = document.getElementById('toggle');

        let watchId = null, timer = null, latest = null, count = 0, sharing = false;

        function setStatus(t) { $status.textContent = t; }

        async function send() {
            if (!latest) return;
            try {
                const res = await fetch(ENDPOINT, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(latest),
                });
                if (res.ok) {
                    count++; $count.textContent = count;
                    $last.textContent = new Date().toLocaleTimeString();
                    setStatus('Sharing');
                } else if (res.status === 422) {
                    setStatus('Delivery finished — stopping'); stop();
                } else {
                    setStatus('Send error (' + res.status + ')');
                }
            } catch (e) { setStatus('Offline — will retry'); }
        }

        function start() {
            if (!('geolocation' in navigator)) { setStatus('No GPS on this device'); return; }
            sharing = true;
            $toggle.textContent = 'Stop sharing';
            $toggle.classList.add('stop');
            setStatus('Locating…');
            watchId = navigator.geolocation.watchPosition(
                (pos) => {
                    latest = { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy };
                },
                () => setStatus('Location permission denied'),
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 }
            );
            send();
            timer = setInterval(send, INTERVAL_MS);
        }

        function stop() {
            sharing = false;
            $toggle.textContent = 'Start sharing my location';
            $toggle.classList.remove('stop');
            if (watchId !== null) navigator.geolocation.clearWatch(watchId);
            if (timer) clearInterval(timer);
            watchId = timer = null;
            if ($status.textContent === 'Sharing') setStatus('Stopped');
        }

        $toggle.addEventListener('click', () => sharing ? stop() : start());
    </script>
</body>
</html>
