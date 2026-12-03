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
    .result.existing { background: rgba(0, 113, 227, .96); }
    .result .actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 26px; }
    .result .actions .next { margin-top: 0; }
    .result .next.primary { background: #fff; color: #0071e3; }
    .manual .add { align-items: center; background: rgba(255, 255, 255, .14); color: #fff; display: inline-flex; font-size: 1.35rem; justify-content: center; padding: 0; width: 46px; }
    /* Fiche « invité sur place » */
    .sheet-backdrop { background: rgba(0, 0, 0, .5); inset: 0; opacity: 0; pointer-events: none; position: absolute; transition: opacity .2s; z-index: 20; }
    .sheet-backdrop.is-on { opacity: 1; pointer-events: auto; }
    .sheet { background: #1c1c1e; border-radius: 22px 22px 0 0; bottom: 0; color: #fff; left: 0; max-height: 92dvh; overflow-y: auto; padding: 10px 18px calc(18px + env(safe-area-inset-bottom)); position: absolute; right: 0; transform: translateY(105%); transition: transform .28s cubic-bezier(.25, .1, .25, 1); z-index: 21; }
    .sheet.is-on { transform: none; }
    .sheet .grip { background: rgba(255, 255, 255, .3); border-radius: 3px; height: 5px; margin: 0 auto 12px; width: 38px; }
    .sheet-head { align-items: center; display: flex; justify-content: space-between; margin-bottom: 14px; }
    .sheet-head h2 { font-size: 1.15rem; font-weight: 700; margin: 0; }
    .sheet-head button { background: none; border: 0; color: #0a84ff; font: inherit; font-size: 1rem; }
    .sheet .group { background: #2c2c2e; border-radius: 12px; margin-bottom: 14px; overflow: hidden; }
    .sheet .group input:not([type=checkbox]):not([type=radio]) { background: transparent; border: 0; border-bottom: 1px solid rgba(255, 255, 255, .08); color: #fff; display: block; font: inherit; height: 48px; padding: 0 14px; width: 100%; }
    .sheet .group input:last-child { border-bottom: 0; }
    .sheet .group input::placeholder { color: rgba(255, 255, 255, .45); }
    .sheet .label { color: rgba(255, 255, 255, .6); font-size: .78rem; margin: 0 4px 6px; text-transform: none; }
    .sheet .seg { background: #2c2c2e; border-radius: 10px; display: grid; gap: 2px; grid-template-columns: repeat(3, 1fr); margin-bottom: 14px; padding: 2px; }
    .sheet .seg label { border-radius: 8px; cursor: pointer; font-size: .88rem; font-weight: 600; margin: 0; padding: 9px 4px; text-align: center; }
    .sheet .seg input { display: none; }
    .sheet .seg label:has(input:checked) { background: #636366; }
    .sheet .toggle { align-items: center; border-bottom: 1px solid rgba(255, 255, 255, .08); display: flex; gap: 10px; justify-content: space-between; margin: 0; min-height: 48px; padding: 0 14px; }
    .sheet .toggle:last-child { border-bottom: 0; }
    .sheet .toggle input { accent-color: #34c759; height: 22px; width: 22px; }
    .sheet .toggle.is-off { opacity: .4; }
    .sheet .price { color: rgba(255, 255, 255, .6); font-size: .8rem; margin: -6px 4px 14px; }
    .sheet .error { background: rgba(255, 69, 58, .16); border-radius: 10px; color: #ff6961; font-size: .88rem; margin-bottom: 12px; padding: 10px 12px; }
    .sheet .submit { background: #0a84ff; border: 0; border-radius: 14px; color: #fff; font: inherit; font-size: 1.02rem; font-weight: 600; height: 52px; width: 100%; }
    .sheet .submit:disabled { opacity: .5; }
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
        @if($event->allow_onsite_registration)
            <button type="button" class="add" id="openOnsite" aria-label="Ajouter un invité sur place" title="Invité sur place"><i class="bi bi-person-plus"></i></button>
        @endif
        <input id="manualCode" placeholder="Saisir le code de l’invitation" aria-label="Code de l’invitation">
        <button type="submit">Valider</button>
    </form>

    @if($event->allow_onsite_registration)
        @php $paid = $event->requiresPayment(); @endphp
        <div class="sheet-backdrop" id="onsiteBackdrop"></div>
        <form class="sheet" id="onsiteSheet" autocomplete="off" novalidate aria-labelledby="onsiteTitle" role="dialog">
            <div class="grip"></div>
            <div class="sheet-head">
                <button type="button" data-close-sheet>Annuler</button>
                <h2 id="onsiteTitle">Invité sur place</h2>
                <span style="width:58px"></span>
            </div>
            <div class="error" id="onsiteError" hidden></div>
            <p class="label">Identité</p>
            <div class="group">
                <input name="prenom" placeholder="Prénom" autocapitalize="words">
                <input name="nom" placeholder="Nom *" autocapitalize="words" required>
                <input name="entreprise" placeholder="Organisation (facultatif)">
            </div>
            <p class="label">Contact (facultatif, pour lui envoyer sa carte)</p>
            <div class="group">
                <input name="telephone" type="tel" inputmode="tel" placeholder="Téléphone">
                <input name="email" type="email" inputmode="email" autocapitalize="off" placeholder="Email">
            </div>
            @if($paid)
                <p class="label">Billet</p>
                <div class="seg" role="radiogroup">
                    @foreach(\App\Services\OnsiteRegistrationService::PAYMENT_MODES as $value => $label)
                        <label><input type="radio" name="payment" value="{{ $value }}">{{ $label }}</label>
                    @endforeach
                </div>
                <p class="price">Prix du billet : {{ number_format($event->ticketAmount(), 0, ',', ' ') }} XOF, à encaisser sur place.</p>
            @endif
            <div class="group">
                <label class="toggle" data-needs="email"><span>Envoyer sa carte par email</span><input type="checkbox" name="notify_email" value="1" checked></label>
                <label class="toggle" data-needs="telephone"><span>Envoyer sa carte par SMS <small style="opacity:.6">(1 crédit)</small></span><input type="checkbox" name="notify_sms" value="1"></label>
            </div>
            <button type="submit" class="submit" id="onsiteSubmit">Ajouter et valider l’entrée</button>
        </form>
    @endif

    <div class="result" id="result" role="status" aria-live="assertive">
        <i id="resultIcon"></i>
        <h2 id="resultTitle"></h2>
        <div class="name" id="resultName"></div>
        <div class="detail" id="resultDetail"></div>
        <div class="actions">
            <button type="button" class="next primary" id="checkExistingBtn" hidden>Valider son entrée</button>
            <button type="button" class="next" id="nextBtn">Scanner le suivant</button>
        </div>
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
    const icons = { ok: 'bi-check-circle-fill', duplicate: 'bi-exclamation-circle-fill', refused: 'bi-x-circle-fill', invalid: 'bi-question-circle-fill', existing: 'bi-person-check-fill' };
    let existingCode = null;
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
        // Invité déjà sur la liste (ajout sur place) : on propose de valider son entrée, sans fermeture automatique.
        existingCode = data.status === 'existing' ? data.code : null;
        document.getElementById('checkExistingBtn').hidden = !existingCode;
        beep(data.status === 'ok');
        if (navigator.vibrate) navigator.vibrate(data.status === 'ok' ? 80 : [120, 80, 120]);
        clearTimeout(hideTimer);
        // Retour automatique au scan : plus rapide quand c'est validé.
        if (!existingCode) hideTimer = setTimeout(hide, data.status === 'ok' ? 1600 : 3200);
    };
    const hide = () => { result.className = 'result'; busy = false; existingCode = null; };
    document.getElementById('checkExistingBtn').addEventListener('click', () => {
        const code = existingCode; hide(); lastCode = null; if (code) submit(code);
    });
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

    // ----- Invité sur place -----
    const sheet = document.getElementById('onsiteSheet');
    if (sheet) {
        const backdrop = document.getElementById('onsiteBackdrop');
        const error = document.getElementById('onsiteError');
        const submitBtn = document.getElementById('onsiteSubmit');
        const open = () => { busy = true; sheet.classList.add('is-on'); backdrop.classList.add('is-on'); error.hidden = true; setTimeout(() => sheet.querySelector('[name=prenom]').focus(), 250); };
        const close = () => { sheet.classList.remove('is-on'); backdrop.classList.remove('is-on'); document.activeElement?.blur(); busy = false; };
        // Les envois de carte ne sont possibles que si le contact correspondant est saisi.
        const syncToggles = () => sheet.querySelectorAll('[data-needs]').forEach((row) => {
            const filled = sheet.querySelector('[name=' + row.dataset.needs + ']').value.trim() !== '';
            row.classList.toggle('is-off', !filled);
            row.querySelector('input').disabled = !filled;
        });
        document.getElementById('openOnsite').addEventListener('click', open);
        backdrop.addEventListener('click', close);
        sheet.querySelector('[data-close-sheet]').addEventListener('click', close);
        sheet.querySelectorAll('[name=email],[name=telephone]').forEach((i) => i.addEventListener('input', syncToggles));
        syncToggles();

        sheet.addEventListener('submit', async (e) => {
            e.preventDefault();
            const body = Object.fromEntries(new FormData(sheet).entries());
            if (!String(body.nom || '').trim()) { error.textContent = 'Indiquez au moins le nom de l’invité.'; error.hidden = false; return; }
            if (sheet.querySelector('[name=payment]') && !body.payment) { error.textContent = 'Indiquez si le billet est payé ou offert.'; error.hidden = false; return; }
            submitBtn.disabled = true; error.hidden = true;
            try {
                const response = await fetch(@json(route('scan.onsite', $event)), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
                if (response.status === 419 || response.status === 401) { location.reload(); return; }
                const data = await response.json();
                if (response.status === 422) {
                    error.textContent = Object.values(data.errors || {})[0]?.[0] || data.message; error.hidden = false;
                } else if (data.status === 'refused') {
                    error.textContent = data.title + ' : ' + (data.detail || ''); error.hidden = false;
                } else {
                    close(); sheet.reset(); syncToggles();
                    busy = true; lastCode = null; show(data);
                }
            } catch (err) {
                error.textContent = 'Pas de connexion. Vérifiez le réseau puis réessayez.'; error.hidden = false;
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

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
