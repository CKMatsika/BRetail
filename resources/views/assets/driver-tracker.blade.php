<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Betterlink One Fleet Tracker — {{ $asset->asset_tag }}</title>
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 0; background: #0f172a; color: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; }
  .card { width: 100%; max-width: 420px; background: #1e293b; border-radius: 16px; padding: 22px; box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
  h1 { font-size: 19px; margin: 0 0 4px; }
  .muted { color: #94a3b8; font-size: 13px; }
  .pill { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #334155; margin: 10px 0; }
  .pill.live { background: #166534; color: #dcfce7; }
  input { width: 100%; padding: 11px; border-radius: 8px; border: 1px solid #334155; background: #0f172a; color: #fff; font-size: 14px; margin-bottom: 10px; box-sizing: border-box; }
  button { width: 100%; padding: 13px; border-radius: 10px; border: none; font-size: 15px; font-weight: 700; cursor: pointer; margin-bottom: 10px; }
  .start { background: #16a34a; color: #fff; }
  .stop { background: #dc2626; color: #fff; }
  .once { background: #2563eb; color: #fff; }
  .log { background: #0f172a; border-radius: 8px; padding: 10px; font-family: monospace; font-size: 12px; color: #cbd5e1; min-height: 54px; }
</style>
</head>
<body>
  <div class="card">
    <h1>{{ $asset->name }}</h1>
    <div class="muted">{{ $asset->asset_tag }} @if($asset->registration_number)· {{ $asset->registration_number }}@endif</div>
    <div id="badge" class="pill">Tracking Stopped</div>

    <input id="odo" type="number" placeholder="Current Odometer (km) — optional" value="{{ $asset->current_odometer ?: '' }}" />
    <input id="note" type="text" placeholder="Trip note / Client check-in — optional" />

    <button id="toggleBtn" class="start" onclick="toggleLive()">Start Live GPS Tracking</button>
    <button class="once" onclick="sendOnce()">Send Single Location Check-In</button>

    <div id="log" class="log">Tap Start Live GPS Tracking to share your vehicle location with dispatch.</div>
  </div>

<script>
const endpoint = @json(url("/portal/fleet/track/{$token}"));
let watchId = null;
let lastSent = 0;

function log(msg) {
  document.getElementById('log').textContent = new Date().toLocaleTimeString() + ' — ' + msg;
}

async function postPos(pos) {
  const payload = {
    latitude: pos.coords.latitude,
    longitude: pos.coords.longitude,
    speed_kmh: pos.coords.speed ? Math.round(pos.coords.speed * 3.6 * 10) / 10 : 0,
    heading: pos.coords.heading ? Math.round(pos.coords.heading) : null,
    odometer: document.getElementById('odo').value ? Number(document.getElementById('odo').value) : null,
    notes: document.getElementById('note').value || 'Live phone GPS',
  };
  try {
    const res = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(payload),
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    log(`Sent (${payload.latitude.toFixed(5)}, ${payload.longitude.toFixed(5)}) · ${payload.speed_kmh} km/h`);
  } catch (e) {
    log('Send failed: ' + e.message);
  }
}

function sendOnce() {
  if (!navigator.geolocation) return log('GPS not supported on this browser.');
  log('Acquiring GPS lock...');
  navigator.geolocation.getCurrentPosition(postPos, (err) => log('GPS error: ' + err.message), { enableHighAccuracy: true });
}

function toggleLive() {
  const btn = document.getElementById('toggleBtn');
  const badge = document.getElementById('badge');
  if (watchId !== null) {
    navigator.geolocation.clearWatch(watchId);
    watchId = null;
    btn.textContent = 'Start Live GPS Tracking';
    btn.className = 'start';
    badge.textContent = 'Tracking Stopped';
    badge.className = 'pill';
    log('Live tracking stopped.');
    return;
  }
  if (!navigator.geolocation) return log('GPS not supported on this browser.');
  btn.textContent = 'Stop Live Tracking';
  btn.className = 'stop';
  badge.textContent = 'LIVE GPS ACTIVE';
  badge.className = 'pill live';
  log('Live tracking started...');
  watchId = navigator.geolocation.watchPosition((pos) => {
    const now = Date.now();
    if (now - lastSent >= 20000) {
      lastSent = now;
      postPos(pos);
    }
  }, (err) => log('GPS error: ' + err.message), { enableHighAccuracy: true });
}
</script>
</body>
</html>
