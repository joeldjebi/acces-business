@extends('scan.layout')

@section('title', $event->titre)

@push('styles')
<style>
    body { background: #000; overflow: hidden; }
    .scanner { color: #fff; display: flex; flex-direction: column; height: 100dvh; position: relative; }
    .bar { align-items: center; background: rgba(0, 0, 0, .55); -webkit-backdrop-filter: blur(20px); backdrop-filter: blur(20px); display: flex; gap: 12px; justify-content: space-between; left: 0; padding: calc(10px + env(safe-area-inset-top)) 16px 10px; position: absolute; right: 0; top: 0; z-index: 5; }
    .bar a { align-items: center; color: #fff; display: inline-flex; font-size: .95rem; gap: 4px; }
    .bar-title { flex: 1; font-size: .92rem; font-weight: 600; min-width: 0; overflow: hidden; text-align: center; text-overflow: ellipsis; white-space: nowrap; }
    .count { background: rgba(255, 255, 255, .14); border-radius: 980px; font-size: .8rem; font-variant-numeric: tabular-nums; font-weight: 600; padding: 5px 11px; white-space: nowrap; }
    video { height: 100%; inset: 0; object-fit: cover; position: absolute; width: 100%; }
    /* Cadre de visée */
    .aim { height: min(68vw, 300px); left: 50%; position: absolute; top: 46%; transform: translate(-50%, -50%); width: min(68vw, 300px); z-index: 2; }
    .aim::before { border-radius: 28px; box-shadow: 0 0 0 100vmax rgba(0, 0, 0, .45); content: ""; inset: 0; position: absolute; }
    .aim i { border: 4px solid #fff; height: 44px; position: absolute; width: 44px; }
    .aim i:nth-child(1) { border-radius: 28px 0 0 0; border-width: 4px 0 0 4px; left: 0; top: 0; }
    .aim i:nth-child(2) { border-radius: 0 28px 0 0; border-width: 4px 4px 0 0; right: 0; top: 0; }
    .aim i:nth-child(3) { border-radius: 0 0 0 28px; border-width: 0 0 4px 4px; bottom: 0; left: 0; }
    .aim i:nth-child(4) { border-radius: 0 0 28px 0; border-width: 0 4px 4px 0; bottom: 0; right: 0; }
    .hint { left: 0; position: absolute; right: 0; text-align: center; top: calc(46% + min(34vw, 150px) + 22px); z-index: 2; font-size: .95rem; color: rgba(255, 255, 255, .85); }
    .manual { background: rgba(0, 0, 0, .55); -webkit-backdrop-filter: blur(20px); backdrop-filter: blur(20px); bottom: 0; display: flex; gap: 8px; left: 0; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); position: absolute; right: 0; z-index: 5; }
    .manual input { background: rgba(255, 255, 255, .14); border: 0; border-radius: 12px; color: #fff; flex: 1; font: inherit; height: 46px; padding: 0 14px; }
    .manual input::placeholder { color: rgba(255, 255, 255, .55); }
    .manual button { background: #fff; border: 0; border-radius: 12px; color: #000; font: inherit; font-weight: 600; padding: 0 16px; }
    .camera-off { align-items: center; display: flex; flex-direction: column; gap: 12px; inset: 0; justify-content: center; padding: 30px; position: absolute; text-align: center; z-index: 3; }
    .camera-off[hidden] { display: none; }
    .camera-off i { font-size: 2.6rem; opacity: .7; }
    /* Résultat du scan, lisible de loin */
    .result { align-items: center; display: flex; flex-direction: column; inset: 0; justify-content: center; opacity: 0; padding: 30px; pointer-events: none; position: absolute; text-align: center; transition: opacity .18s; z-index: 10; }
    .result.is-on { opacity: 1; pointer-events: auto; }
    .result.ok { background: rgba(36, 138, 61, .96); }
    .result.duplicate { background: rgba(201, 52, 0, .96); }
    .result.refused, .result.invalid { background: rgba(215, 0, 21, .96); }
    .result i { font-size: 5rem; line-height: 1; }
    .result h2 { font-size: 2rem; font-weight: 700; letter-spacing: -.03em; margin: 14px 0 6px; }
    .result .name { font-size: 1.35rem; font-weight: 600; }
    .result .detail { font-size: 1rem; margin-top: 6px; opacity: .85; }
    .result .next { background: rgba(255, 255, 255, .22); border: 0; border-radius: 980px; color: #fff; font: inherit; font-weight: 600; margin-top: 26px; padding: 12px 26px; }
</style>
@endpush

@section('content')
<main class="scanner">
    <video id="camera" playsinline muted></video>
    <div class="aim" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
    <p class="hint">Placez le QR code dans le cadre</p>

    <div class="camera-off" id="cameraOff" hidden>
        <i class="bi bi-camera-video-off"></i>
        <strong>Caméra indisponible</strong>
        <span style="opacity:.75">Autorisez l’accès à la caméra dans votre navigateur, ou saisissez le code inscrit sous le QR code.</span>
    </div>

    <header class="bar">
        <a href="{{ route('scan.index') }}"><i class="bi bi-chevron-left"></i>Événements</a>
        <span class="bar-title">{{ $event->titre }}</span>
        <span class="count" id="count">{{ $stats['arrived'] }} / {{ $stats['expected'] }}</span>
    </header>

    <form class="manual" id="manualForm" autocomplete="off">
        <input id="manualCode" placeholder="Saisir le code de l’invitation" aria-label="Code de l’invitation">
        <button type="submit">Valider</button>
    </form>

    <div class="result" id="result" role="status" aria-live="assertive">
        <i id="resultIcon"></i>
        <h2 id="resultTitle"></h2>
        <div class="name" id="resultName"></div>
        <div class="detail" id="resultDetail"></div>
        <button type="button" class="next" id="nextBtn">Scanner le suivant</button>
    </div>
</main>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
(() => {
    const endpoint = @json(route('scan.check', $event));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const video = document.getElementById('camera');
    const result = document.getElementById('result');
    const icons = { ok: 'bi-check-circle-fill', duplicate: 'bi-exclamation-circle-fill', refused: 'bi-x-circle-fill', invalid: 'bi-question-circle-fill' };
    let busy = false, lastCode = null, lastAt = 0, hideTimer = null, detector = null;
    const canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });

    // Son court : aigu si validé, grave sinon.
    let audio = null;
    const beep = (ok) => {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const o = audio.createOscillator(), g = audio.createGain();
            o.frequency.value = ok ? 1046 : 220; o.type = ok ? 'sine' : 'square';
            g.gain.setValueAtTime(.18, audio.currentTime); g.gain.exponentialRampToValueAtTime(.001, audio.currentTime + (ok ? .18 : .45));
            o.connect(g); g.connect(audio.destination); o.start(); o.stop(audio.currentTime + .5);
        } catch (e) {}
    };

    const show = (data) => {
        result.className = 'result is-on ' + data.status;
        document.getElementById('resultIcon').className = 'bi ' + (icons[data.status] || icons.invalid);
        document.getElementById('resultTitle').textContent = data.title;
        document.getElementById('resultName').textContent = data.name || '';
        document.getElementById('resultDetail').textContent = data.detail || '';
        if (data.stats) document.getElementById('count').textContent = data.stats.arrived + ' / ' + data.stats.expected;
        beep(data.status === 'ok');
        if (navigator.vibrate) navigator.vibrate(data.status === 'ok' ? 80 : [120, 80, 120]);
        clearTimeout(hideTimer);
        // Retour automatique au scan : plus rapide quand c'est validé.
        hideTimer = setTimeout(hide, data.status === 'ok' ? 1600 : 3200);
    };
    const hide = () => { result.className = 'result'; busy = false; };
    document.getElementById('nextBtn').addEventListener('click', () => { clearTimeout(hideTimer); hide(); });

    const submit = async (code) => {
        if (busy) return;
        // Ignore le même QR relu dans les 4 secondes (il reste souvent devant la caméra).
        if (code === lastCode && Date.now() - lastAt < 4000) return;
        busy = true; lastCode = code; lastAt = Date.now();
        try {
            const response = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ code }) });
            if (response.status === 419 || response.status === 401) { location.reload(); return; }
            show(await response.json());
        } catch (e) {
            show({ status: 'invalid', title: 'Pas de connexion', detail: 'Vérifiez le réseau puis réessayez.' });
        }
    };

    document.getElementById('manualForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const input = document.getElementById('manualCode');
        if (input.value.trim()) { lastCode = null; submit(input.value.trim()); input.value = ''; input.blur(); }
    });

    const scanFrame = async () => {
        if (!busy && video.readyState === video.HAVE_ENOUGH_DATA) {
            let code = null;
            if (detector) {
                try { const found = await detector.detect(video); code = found[0]?.rawValue || null; } catch (e) {}
            } else if (window.jsQR) {
                const w = 480, h = Math.round(480 * video.videoHeight / video.videoWidth) || 480;
                canvas.width = w; canvas.height = h; ctx.drawImage(video, 0, 0, w, h);
                code = window.jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'dontInvert' })?.data || null;
            }
            if (code) submit(code);
        }
        setTimeout(() => requestAnimationFrame(scanFrame), 120);
    };

    (async () => {
        if ('BarcodeDetector' in window) {
            try { if ((await BarcodeDetector.getSupportedFormats()).includes('qr_code')) detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e) {}
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
            video.srcObject = stream;
            await video.play();
            scanFrame();
        } catch (e) {
            document.getElementById('cameraOff').hidden = false;
        }
    })();
})();
</script>
@endpush
