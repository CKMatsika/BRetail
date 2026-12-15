<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Electronic Signature · {{ $signature->title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px 16px; background: #f1f5f9; color: #0f172a; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .card { max-width: 620px; margin: 16px auto; background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 10px 30px rgba(15,23,42,0.08); overflow: hidden; }
        .header { background: #193e35; color: #fff; padding: 24px 28px; }
        .header small { display: block; text-transform: uppercase; letter-spacing: 0.08em; font-size: 11px; opacity: 0.85; }
        .header h1 { margin: 6px 0 4px; font-size: 20px; }
        .body { padding: 26px 28px; }
        .meta { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; }
        .meta div { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
        .meta span { color: #64748b; }
        .tabs { display: flex; gap: 8px; margin-bottom: 12px; }
        .tab { flex: 1; padding: 9px; border: 1px solid #cbd5e1; background: #fff; border-radius: 8px; font-weight: 600; font-size: 13px; cursor: pointer; }
        .tab.active { background: #193e35; color: #fff; border-color: #193e35; }
        canvas { width: 100%; height: 150px; border: 1.5px dashed #94a3b8; border-radius: 10px; background: #fff; touch-action: none; display: block; }
        label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 12px; }
        input[type="text"] { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; margin-top: 4px; }
        .typed-preview { font-family: Georgia, "Times New Roman", serif; font-style: italic; font-size: 28px; color: #193e35; padding: 18px; border: 1.5px dashed #94a3b8; border-radius: 10px; text-align: center; background: #fafafa; margin-bottom: 14px; }
        .actions { display: flex; gap: 10px; margin-top: 18px; }
        .btn-sign { flex: 1; background: #0f766e; color: #fff; border: 0; border-radius: 8px; padding: 13px; font-size: 14px; font-weight: 700; cursor: pointer; }
        .btn-decline { background: #fff; color: #dc2626; border: 1px solid #fecaca; border-radius: 8px; padding: 13px 18px; font-size: 13px; font-weight: 600; cursor: pointer; }
        .badge-done { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 16px; border-radius: 10px; font-size: 14px; }
    </style>
</head>
<body>
<div class="card">
    <div class="header">
        <small>{{ $company->name }} · Betterlink One Sign</small>
        <h1>{{ $signature->title }}</h1>
        <div style="font-size:12.5px;opacity:0.9;">Electronic Signature Request</div>
    </div>
    <div class="body">
        <div class="meta">
            <div><span>Requested for</span><strong>{{ $signature->signer_name }}</strong></div>
            @if($document)
                <div><span>Linked Document</span><strong>{{ $document->display_number }} ({{ $company->base_currency }} {{ number_format((float) $document->total, 2) }})</strong></div>
            @endif
            @if($signature->notes)
                <div><span>Notes</span><strong>{{ $signature->notes }}</strong></div>
            @endif
        </div>

        @if(session('signed_status'))
            <div class="badge-done" style="margin-bottom:16px;"><strong>{{ session('signed_status') }}</strong></div>
        @endif

        @if($signature->status === 'signed')
            <div class="badge-done">
                <strong>✓ Signed Electronically</strong><br>
                Signed by <strong>{{ $signature->signer_name }}</strong>
                @if($signature->signer_title) ({{ $signature->signer_title }}) @endif
                on {{ $signature->signed_at?->format('d M Y, H:i') }}.
                <div style="margin-top:12px;background:#fff;padding:12px;border-radius:8px;text-align:center;">
                    @if($signature->signature_type === 'drawn')
                        <img src="{{ $signature->signature_data }}" alt="Signature" style="max-height:90px;">
                    @else
                        <span style="font-family:Georgia,serif;font-style:italic;font-size:26px;color:#193e35;">{{ $signature->signature_data }}</span>
                    @endif
                </div>
            </div>
        @elseif($signature->status === 'declined')
            <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:16px;border-radius:10px;">
                <strong>Signature Declined</strong>
            </div>
        @else
            <form method="POST" action="{{ route('portal.sign.submit', ['token' => $signature->token]) }}" id="signForm">
                @csrf
                <input type="hidden" name="action" id="actionInput" value="sign">
                <input type="hidden" name="signature_type" id="sigTypeInput" value="typed">
                <input type="hidden" name="signature_data" id="sigDataInput" value="{{ $signature->signer_name }}">

                <label>Full Name
                    <input type="text" name="signer_name" id="signerName" value="{{ $signature->signer_name }}" required>
                </label>
                <label>Title / Designation (optional)
                    <input type="text" name="signer_title" value="{{ $signature->signer_title }}" placeholder="e.g. Managing Director">
                </label>

                <div class="tabs">
                    <button type="button" class="tab active" id="tabTyped" onclick="setMode('typed')">Type Signature</button>
                    <button type="button" class="tab" id="tabDrawn" onclick="setMode('drawn')">Draw Signature</button>
                </div>

                <div id="typedBox">
                    <div class="typed-preview" id="typedPreview">{{ $signature->signer_name }}</div>
                </div>

                <div id="drawnBox" style="display:none;margin-bottom:14px;">
                    <canvas id="pad" width="560" height="150"></canvas>
                    <button type="button" onclick="clearPad()" style="margin-top:6px;background:none;border:0;color:#64748b;font-size:12px;cursor:pointer;">Clear pad</button>
                </div>

                <div class="actions">
                    <button type="submit" class="btn-sign" onclick="prepareSign()">✓ Sign & Accept Document</button>
                    <button type="submit" class="btn-decline" onclick="document.getElementById('actionInput').value='decline'">Decline</button>
                </div>
            </form>
        @endif
    </div>
</div>
<script>
let mode = 'typed';
const canvas = document.getElementById('pad');
const ctx = canvas ? canvas.getContext('2d') : null;
let drawing = false;
if (canvas && ctx) {
    ctx.strokeStyle = '#193e35';
    ctx.lineWidth = 2.4;
    ctx.lineCap = 'round';
    const pos = (e) => {
        const r = canvas.getBoundingClientRect();
        const pt = e.touches ? e.touches[0] : e;
        return { x: (pt.clientX - r.left) * (canvas.width / r.width), y: (pt.clientY - r.top) * (canvas.height / r.height) };
    };
    const start = (e) => { drawing = true; const p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
    const move = (e) => { if (!drawing) return; e.preventDefault(); const p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
    const stop = () => { drawing = false; };
    canvas.addEventListener('mousedown', start); canvas.addEventListener('mousemove', move); window.addEventListener('mouseup', stop);
    canvas.addEventListener('touchstart', start, {passive:false}); canvas.addEventListener('touchmove', move, {passive:false}); window.addEventListener('touchend', stop);
}
function clearPad() { if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height); }
function setMode(m) {
    mode = m;
    document.getElementById('sigTypeInput').value = m;
    document.getElementById('tabTyped').classList.toggle('active', m === 'typed');
    document.getElementById('tabDrawn').classList.toggle('active', m === 'drawn');
    document.getElementById('typedBox').style.display = m === 'typed' ? 'block' : 'none';
    document.getElementById('drawnBox').style.display = m === 'drawn' ? 'block' : 'none';
}
const nameInput = document.getElementById('signerName');
if (nameInput) nameInput.addEventListener('input', () => { document.getElementById('typedPreview').innerText = nameInput.value || 'Signature'; });
function prepareSign() {
    document.getElementById('actionInput').value = 'sign';
    document.getElementById('sigDataInput').value = mode === 'drawn' && canvas ? canvas.toDataURL('image/png') : (nameInput ? nameInput.value : '');
}
</script>
</body>
</html>
