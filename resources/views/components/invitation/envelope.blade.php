@props([
    'experience',
    'title' => 'Votre invitation',
    'date' => null,
    'place' => null,
    'guest' => null,
    'storageKey' => null,
    'preview' => false,
])

@php
    $template = $experience['template'] ?? 'classic';
    $brand = $experience['brand'] ?? 'Accès Business';
    $initials = \Illuminate\Support\Str::of($brand)->explode(' ')->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $uid = 'ie-' . \Illuminate\Support\Str::random(6);
    $logo = $experience['logo'] ?? null;
    $video = $template === 'video' ? ($experience['video'] ?? null) : null;
    // Contenu de la carte, aussi dessiné dans la scène 3D.
    $card = ['brand' => $brand, 'initials' => $initials, 'logo' => $logo, 'guest' => $guest, 'title' => $title, 'date' => $date, 'place' => $place];
@endphp

@once
@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
<style>
    /* Expérience d'ouverture : scène WebGL plein écran + carte HTML finale (texte net, accessible). */
    .ie { align-items: center; display: flex; inset: 0; justify-content: center; overflow: hidden; position: fixed; z-index: 2000; -webkit-tap-highlight-color: transparent; }
    .ie.is-preview { border-radius: 20px; position: absolute; z-index: 5; }
    .ie[hidden] { display: none; }
    .ie-bg { inset: 0; position: absolute; }
    .ie--classic .ie-bg { background: #efe6d6; }
    .ie--prestige .ie-bg { background: #0d0c0a; }
    .ie--modern .ie-bg { background: #f4f4f6; }
    .ie--video .ie-bg { background: #000; }
    .ie-3d { display: block; height: 100%; inset: 0; position: absolute; width: 100%; }
    .ie-video { height: 100%; inset: 0; object-fit: cover; position: absolute; width: 100%; }
    .ie-hit { background: transparent; border: 0; cursor: pointer; inset: 12% 10% 18%; position: absolute; z-index: 3; }
    .ie-hit:focus-visible { outline: 2px solid rgba(255, 255, 255, .7); outline-offset: -6px; border-radius: 24px; }
    .ie-hint { align-items: center; bottom: calc(36px + env(safe-area-inset-bottom)); color: #5f574b; display: inline-flex; font-size: .86rem; font-weight: 500; gap: 8px; left: 50%; letter-spacing: .01em; margin: 0; opacity: 0; pointer-events: none; position: absolute; transform: translateX(-50%); white-space: nowrap; z-index: 4; }
    .ie--prestige .ie-hint, .ie--video .ie-hint { color: rgba(255, 244, 222, .78); }
    .ie-top { display: flex; gap: 8px; position: absolute; right: 16px; top: calc(14px + env(safe-area-inset-top)); z-index: 10; }
    .ie-skip { -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); background: rgba(255, 255, 255, .72); border: 1px solid rgba(0, 0, 0, .08); border-radius: 999px; color: #1d1d1f; font-size: .78rem; font-weight: 600; padding: 7px 14px; }
    .ie--prestige .ie-skip, .ie--video .ie-skip { background: rgba(255, 255, 255, .1); border-color: rgba(255, 255, 255, .16); color: #fff; }
    .ie-flash { background: #fff; inset: 0; opacity: 0; pointer-events: none; position: absolute; z-index: 6; }
    .ie--prestige .ie-flash { background: #ffe9b8; }
    .ie-continue { background: #1d1d1f; border: 0; border-radius: 999px; bottom: calc(34px + env(safe-area-inset-bottom)); box-shadow: 0 18px 40px -14px rgba(0, 0, 0, .55); color: #fff; font-size: .92rem; font-weight: 600; left: 50%; opacity: 0; padding: 14px 26px; position: absolute; transform: translateX(-50%); visibility: hidden; white-space: nowrap; z-index: 10; }
    .ie--prestige .ie-continue { background: #c9a35a; color: #141210; }
    .ie-continue i { margin-left: 6px; }

    /* Carte finale (HTML) : prend le relais de la carte 3D au même endroit. */
    .ie-final { container-type: inline-size; left: 0; opacity: 0; pointer-events: none; position: absolute; top: 0; transform-origin: 0 0; visibility: hidden; z-index: 5; }
    .ie-card { background: #fffdf8; border-radius: 10px; box-shadow: 0 30px 70px -30px rgba(0, 0, 0, .55); color: #1d1d1f; height: 100%; overflow: hidden; position: relative; width: 100%; }
    .ie-card-inner { align-items: center; display: flex; flex-direction: column; height: 100%; justify-content: center; padding: 6% 9%; position: relative; text-align: center; }
    .ie-card-frame { border: 1px solid color-mix(in srgb, var(--ie-accent) 55%, transparent); border-radius: 5px; inset: 5%; pointer-events: none; position: absolute; }
    .ie-card-logo { align-items: center; background: var(--ie-primary); border-radius: 50%; color: #fff; display: flex; flex-shrink: 0; font-size: clamp(.55rem, 3.4cqi, .8rem); font-weight: 700; height: clamp(22px, 10cqi, 44px); justify-content: center; margin-bottom: 3.5%; overflow: hidden; width: clamp(22px, 10cqi, 44px); }
    .ie-card-logo img { height: 100%; object-fit: cover; width: 100%; }
    .ie-card small { color: var(--ie-accent); font-size: clamp(.5rem, 2.9cqi, .72rem); font-weight: 700; letter-spacing: .2em; text-transform: uppercase; }
    .ie-card .ie-guest { font-family: "Cormorant Garamond", Georgia, serif; font-size: clamp(.8rem, 5cqi, 1.35rem); font-style: italic; margin-top: 2%; opacity: .78; }
    .ie-card strong { display: -webkit-box; font-family: "Cormorant Garamond", Georgia, serif; font-size: clamp(1rem, 7.6cqi, 2.2rem); font-weight: 600; -webkit-line-clamp: 3; -webkit-box-orient: vertical; line-height: 1.08; margin: 1.5% 0 2%; overflow: hidden; }
    .ie-card .ie-meta { font-size: clamp(.55rem, 3.3cqi, .86rem); letter-spacing: .02em; line-height: 1.45; opacity: .74; }
    .ie-card .ie-rule { background: var(--ie-accent); flex-shrink: 0; height: 1px; margin: 3% auto 2.5%; opacity: .75; width: 12%; }
    .ie-glare { display: none; }
    .ie--prestige .ie-card { background: #12110f; color: #f5ecd8; box-shadow: 0 0 0 1px rgba(216, 185, 120, .55), 0 30px 70px -26px rgba(0, 0, 0, .9); }
    .ie--prestige .ie-card small, .ie--prestige .ie-card strong { color: #e2c27d; }
    .ie--prestige .ie-card-frame { border-color: rgba(216, 185, 120, .6); }
    .ie--modern .ie-card { border-radius: 6px 16px 16px 6px; }

    /* Bouton musique (reste disponible après l'animation) */
    .ie-sound { align-items: center; -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); background: rgba(20, 20, 18, .85); border: 0; border-radius: 999px; box-shadow: 0 10px 24px -10px rgba(0, 0, 0, .5); color: #fff; display: inline-flex; font-size: .76rem; font-weight: 600; gap: 8px; height: 36px; left: 16px; padding: 0 13px; position: fixed; top: calc(14px + env(safe-area-inset-top)); z-index: 2001; }
    .ie-sound[hidden] { display: none; }
    .ie-sound.is-preview { left: 12px; position: absolute; top: 12px; z-index: 11; }
    .ie-eq { align-items: flex-end; display: inline-flex; gap: 2px; height: 12px; }
    .ie-eq span { background: #e2c27d; border-radius: 1px; height: 30%; width: 3px; }
    .ie-sound.is-playing .ie-eq span { animation: ieEq .9s ease-in-out infinite; }
    .ie-sound.is-playing .ie-eq span:nth-child(2) { animation-delay: .2s; }
    .ie-sound.is-playing .ie-eq span:nth-child(3) { animation-delay: .4s; }
    @keyframes ieEq { 0%, 100% { height: 25%; } 50% { height: 100%; } }
    body.ie-lock { overflow: hidden; }
</style>
@endpush
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script>
window.InvitationExperience = window.InvitationExperience || (() => {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- Audio ---------- */
    let sharedCtx = null;
    const audioCtx = () => {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        sharedCtx = sharedCtx || new AC();
        if (sharedCtx.state === 'suspended') sharedCtx.resume();
        return sharedCtx;
    };

    // Mélodie générative libre de droits (Web Audio) : nappe douce + arpège de cloches, en boucle.
    function synthPlayer() {
        const ctx = audioCtx();
        if (!ctx) return null;
        const master = ctx.createGain(); master.gain.value = 0; master.connect(ctx.destination);
        const reverb = ctx.createConvolver();
        const len = ctx.sampleRate * 2.6, impulse = ctx.createBuffer(2, len, ctx.sampleRate);
        for (let c = 0; c < 2; c++) { const d = impulse.getChannelData(c); for (let i = 0; i < len; i++) d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 2.6); }
        reverb.buffer = impulse;
        const wet = ctx.createGain(); wet.gain.value = .45; reverb.connect(wet); wet.connect(master);
        const dry = ctx.createGain(); dry.gain.value = .7; dry.connect(master);
        const hz = (m) => 440 * Math.pow(2, (m - 69) / 12);
        const chords = [[60, 64, 67, 71], [57, 60, 64, 67], [53, 57, 60, 64], [55, 59, 62, 67]];
        const note = (midi, t, dur, type, gain) => {
            const o = ctx.createOscillator(), g = ctx.createGain();
            o.type = type; o.frequency.value = hz(midi);
            g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(gain, t + (dur < 2 ? .01 : .8)); g.gain.exponentialRampToValueAtTime(.0001, t + dur);
            o.connect(g); g.connect(dry); g.connect(reverb); o.start(t); o.stop(t + dur + .05);
        };
        let timer = null, bar = 0, next = 0;
        const schedule = () => {
            while (next < ctx.currentTime + 1.2) {
                const chord = chords[bar % chords.length];
                chord.forEach((m) => note(m - 12, next, 4.2, 'triangle', .035));
                [0, 1, 2, 3, 2, 1, 3, 2].forEach((idx, i) => note(chord[idx] + 12, next + i * .5, 1.6, 'sine', .05 + (i === 0 ? .02 : 0)));
                next += 4; bar++;
            }
        };
        return {
            play() { ctx.resume(); if (!timer) { next = ctx.currentTime + .1; schedule(); timer = setInterval(schedule, 400); } master.gain.cancelScheduledValues(ctx.currentTime); master.gain.linearRampToValueAtTime(.9, ctx.currentTime + 2); },
            pause() { master.gain.cancelScheduledValues(ctx.currentTime); master.gain.linearRampToValueAtTime(0, ctx.currentTime + .4); },
        };
    }

    function filePlayer(url) {
        const audio = new Audio(url); audio.loop = true; audio.preload = 'auto'; audio.volume = 0;
        let fade = null;
        const ramp = (to) => { clearInterval(fade); fade = setInterval(() => { const v = audio.volume + (to > audio.volume ? .05 : -.08); audio.volume = Math.max(0, Math.min(.75, v)); if ((to > 0 && audio.volume >= to) || (to === 0 && audio.volume <= 0)) { clearInterval(fade); if (!to) audio.pause(); } }, 80); };
        return { play() { audio.play().catch(() => {}); ramp(.75); }, pause() { ramp(0); } };
    }

    const createPlayer = (music) => (music ? (music.type === 'file' ? filePlayer(music.url) : synthPlayer()) : null);

    // Bruitages synthétisés : cire qui craque et papier qui glisse.
    function sfx(kind) {
        const ctx = audioCtx();
        if (!ctx) return;
        const t = ctx.currentTime;
        const noise = (dur) => { const b = ctx.createBuffer(1, Math.ceil(ctx.sampleRate * dur), ctx.sampleRate); const d = b.getChannelData(0); for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1; const s = ctx.createBufferSource(); s.buffer = b; return s; };
        if (kind === 'crack') {
            const n = noise(.12), f = ctx.createBiquadFilter(), g = ctx.createGain();
            f.type = 'highpass'; f.frequency.value = 1800; g.gain.setValueAtTime(.35, t); g.gain.exponentialRampToValueAtTime(.001, t + .12);
            n.connect(f); f.connect(g); g.connect(ctx.destination); n.start(t);
            const o = ctx.createOscillator(), og = ctx.createGain(); o.frequency.setValueAtTime(160, t); o.frequency.exponentialRampToValueAtTime(60, t + .15);
            og.gain.setValueAtTime(.25, t); og.gain.exponentialRampToValueAtTime(.001, t + .18); o.connect(og); og.connect(ctx.destination); o.start(t); o.stop(t + .2);
        } else {
            const n = noise(.9), f = ctx.createBiquadFilter(), g = ctx.createGain();
            f.type = 'bandpass'; f.Q.value = .8; f.frequency.setValueAtTime(400, t); f.frequency.exponentialRampToValueAtTime(2600, t + .7);
            g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(.16, t + .25); g.gain.exponentialRampToValueAtTime(.001, t + .9);
            n.connect(f); f.connect(g); g.connect(ctx.destination); n.start(t);
        }
    }

    /* ---------- Textures générées (papier, cire, carte) ---------- */
    const canvasOf = (w, h) => { const c = document.createElement('canvas'); c.width = w; c.height = h; return [c, c.getContext('2d')]; };
    const shade = (hex, amt) => { const n = parseInt(hex.replace('#', ''), 16); const ch = (s) => Math.max(0, Math.min(255, ((n >> s) & 255) + amt)); return `rgb(${ch(16)},${ch(8)},${ch(0)})`; };

    // Papier : fibres et grain fins ; sert aussi de relief (bumpMap).
    function paperTexture(THREE, base, strength = 1) {
        const [c, g] = canvasOf(512, 512);
        g.fillStyle = base; g.fillRect(0, 0, 512, 512);
        for (let i = 0; i < 2600; i++) { g.fillStyle = `rgba(${Math.random() < .5 ? '0,0,0' : '255,255,255'},${Math.random() * .045 * strength})`; g.fillRect(Math.random() * 512, Math.random() * 512, 1 + Math.random() * 2, 1 + Math.random() * 2); }
        g.lineWidth = .6;
        for (let i = 0; i < 260; i++) { const x = Math.random() * 512, y = Math.random() * 512, a = Math.random() * Math.PI; g.strokeStyle = `rgba(0,0,0,${Math.random() * .05 * strength})`; g.beginPath(); g.moveTo(x, y); g.quadraticCurveTo(x + Math.cos(a) * 10, y + Math.sin(a) * 6, x + Math.cos(a) * 22, y + Math.sin(a) * 14); g.stroke(); }
        const t = new THREE.CanvasTexture(c); t.wrapS = t.wrapT = THREE.RepeatWrapping; t.encoding = THREE.sRGBEncoding; t.anisotropy = 4;
        return t;
    }

    // Doublure intérieure de l'enveloppe (motif fin à la couleur d'accent).
    function linerTexture(THREE, base, accent) {
        const [c, g] = canvasOf(512, 512);
        g.fillStyle = base; g.fillRect(0, 0, 512, 512);
        g.strokeStyle = accent; g.globalAlpha = .35; g.lineWidth = 2;
        for (let i = -512; i < 1024; i += 22) { g.beginPath(); g.moveTo(i, 0); g.lineTo(i + 512, 512); g.stroke(); g.beginPath(); g.moveTo(i + 512, 0); g.lineTo(i, 512); g.stroke(); }
        const t = new THREE.CanvasTexture(c); t.encoding = THREE.sRGBEncoding; return t;
    }

    // Emblème du cachet : initiales gravées (relief via bumpMap).
    function sealTexture(THREE, initials) {
        const [c, g] = canvasOf(256, 256);
        g.fillStyle = '#808080'; g.fillRect(0, 0, 256, 256);
        g.strokeStyle = '#3a3a3a'; g.lineWidth = 6; g.setLineDash([10, 8]); g.beginPath(); g.arc(128, 128, 92, 0, Math.PI * 2); g.stroke();
        g.setLineDash([]); g.fillStyle = '#2a2a2a'; g.font = '600 92px "Cormorant Garamond", Georgia, serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(initials || '★', 128, 134);
        return new THREE.CanvasTexture(c);
    }

    const wrapLines = (g, text, maxWidth, maxLines) => {
        const words = String(text || '').split(/\s+/); const lines = []; let line = '';
        for (const w of words) { const test = line ? line + ' ' + w : w; if (g.measureText(test).width > maxWidth && line) { lines.push(line); line = w; } else line = test; }
        if (line) lines.push(line);
        if (lines.length > maxLines) { lines.length = maxLines; lines[maxLines - 1] = lines[maxLines - 1].replace(/\s*\S*$/, '…'); }
        return lines;
    };

    // Face de la carte d'invitation, dessinée avec les vraies informations de l'événement.
    function cardTexture(THREE, card, opts, w, h, onUpdate) {
        const [c, g] = canvasOf(w, h);
        const dark = opts.template === 'prestige';
        const draw = (logoImg) => {
            g.fillStyle = dark ? '#12110f' : '#fffdf8'; g.fillRect(0, 0, w, h);
            for (let i = 0; i < 1400; i++) { g.fillStyle = `rgba(${dark ? '255,255,255' : '0,0,0'},${Math.random() * .025})`; g.fillRect(Math.random() * w, Math.random() * h, 1.5, 1.5); }
            const ink = dark ? '#f5ecd8' : '#1d1d1f', gold = dark ? '#e2c27d' : opts.accent;
            g.strokeStyle = gold; g.globalAlpha = .6; g.lineWidth = 2; g.strokeRect(w * .05, h * .05, w * .9, h * .9); g.globalAlpha = 1;
            g.textAlign = 'center'; g.textBaseline = 'middle';
            const cx = w / 2, unit = Math.min(w, h * 1.45) / 100;
            let y = h * (opts.portrait ? .2 : .17);
            const r = unit * 4.6;
            g.save(); g.beginPath(); g.arc(cx, y, r, 0, Math.PI * 2); g.closePath(); g.fillStyle = opts.primary; g.fill(); g.clip();
            if (logoImg) g.drawImage(logoImg, cx - r, y - r, r * 2, r * 2);
            else { g.fillStyle = '#fff'; g.font = `700 ${unit * 3.2}px -apple-system, Helvetica, Arial, sans-serif`; g.fillText(card.initials || '', cx, y + unit * .2); }
            g.restore();
            y += r + unit * 5;
            g.fillStyle = gold; g.font = `700 ${unit * 2.4}px -apple-system, Helvetica, Arial, sans-serif`;
            if ('letterSpacing' in g) g.letterSpacing = `${unit * .5}px`;
            g.fillText(String(card.brand || '').toUpperCase(), cx, y);
            if ('letterSpacing' in g) g.letterSpacing = '0px';
            y += unit * 6;
            if (card.guest) { g.fillStyle = ink; g.globalAlpha = .78; g.font = `italic 500 ${unit * 4.4}px "Cormorant Garamond", Georgia, serif`; g.fillText(card.guest, cx, y); g.globalAlpha = 1; y += unit * 7.5; }
            g.fillStyle = dark ? gold : ink; g.font = `600 ${unit * 7}px "Cormorant Garamond", Georgia, serif`;
            const lines = wrapLines(g, card.title, w * .78, 3);
            lines.forEach((l, i) => g.fillText(l, cx, y + i * unit * 7.6));
            y += lines.length * unit * 7.6 + unit * 1.2;
            g.fillStyle = gold; g.globalAlpha = .8; g.fillRect(cx - unit * 6, y, unit * 12, Math.max(1, unit * .25)); g.globalAlpha = 1;
            y += unit * 5;
            g.fillStyle = ink; g.globalAlpha = .74; g.font = `500 ${unit * 2.9}px -apple-system, Helvetica, Arial, sans-serif`;
            [card.date, card.place].filter(Boolean).forEach((m) => { g.fillText(m, cx, y); y += unit * 4.4; });
            g.globalAlpha = 1;
            onUpdate?.();
        };
        const tex = new THREE.CanvasTexture(c); tex.encoding = THREE.sRGBEncoding; tex.anisotropy = 8;
        const redraw = (img) => { draw(img); tex.needsUpdate = true; };
        redraw(null);
        // Redessin quand la police et le logo sont chargés.
        (document.fonts?.load ? Promise.all([document.fonts.load('600 40px "Cormorant Garamond"'), document.fonts.load('italic 500 40px "Cormorant Garamond"')]) : Promise.resolve()).then(() => {
            if (!card.logo) { redraw(null); return; }
            const img = new Image(); img.crossOrigin = 'anonymous'; img.onload = () => redraw(img); img.onerror = () => redraw(null); img.src = card.logo;
        }).catch(() => {});
        return tex;
    }

    // Petit sprite rond et doux pour la poussière lumineuse.
    function dotTexture(THREE) {
        const [c, g] = canvasOf(64, 64);
        const grd = g.createRadialGradient(32, 32, 0, 32, 32, 32); grd.addColorStop(0, 'rgba(255,255,255,1)'); grd.addColorStop(.35, 'rgba(255,255,255,.55)'); grd.addColorStop(1, 'rgba(255,255,255,0)');
        g.fillStyle = grd; g.fillRect(0, 0, 64, 64);
        return new THREE.CanvasTexture(c);
    }

    /* ---------- Scène 3D ---------- */
    const THEMES = {
        classic: { bg: '#efe6d6', paper: '#f3e9d6', fold: '#ecdfc6', liner: '#e2d3b4', dust: '#d8b978', confetti: ['#d8b978', '#ffffff', '#c79b52'], metal: false, exposure: 1.05 },
        prestige: { bg: '#0d0c0a', paper: '#1c1a17', fold: '#171512', liner: '#0f0e0c', dust: '#f3dfa8', confetti: ['#f3dfa8', '#d8b978', '#b98943'], metal: true, exposure: 1.15 },
        modern: { bg: '#f4f4f6', paper: '#ffffff', fold: '#ffffff', liner: '#ffffff', dust: '#ffffff', confetti: null, metal: false, exposure: 1.0 },
    };

    function createStage(root, template, colors, card) {
        const THREE = window.THREE;
        const canvas = root.querySelector('.ie-3d');
        let renderer;
        try { renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' }); } catch (e) { return null; }
        const theme = THEMES[template] || THEMES.classic;
        renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
        renderer.outputEncoding = THREE.sRGBEncoding;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.shadowMap.enabled = true;
        // Ombres VSM : bords flous réglables (ombre douce de studio).
        renderer.shadowMap.type = THREE.VSMShadowMap;
        renderer.physicallyCorrectLights = false;

        // Couleurs hexadécimales (sRGB) converties en linéaire : sinon le rendu les éclaircit fortement.
        const C = (value) => new THREE.Color(value).convertSRGBToLinear();
        const camera = new THREE.PerspectiveCamera(30, 1, .1, 80);
        const pointer = { x: 0, y: 0, tx: 0, ty: 0 };
        let scene = null, parts = null, raf = null, running = false, baseZ = 10, clock = new THREE.Clock();
        const updaters = new Set();

        // Environnement lumineux pour les reflets (or, cire, vernis).
        const pmrem = new THREE.PMREMGenerator(renderer);
        const envScene = new THREE.Scene();
        envScene.add(new THREE.Mesh(new THREE.BoxGeometry(30, 30, 30), new THREE.MeshBasicMaterial({ color: template === 'prestige' ? 0x2a2620 : 0xd8d4cc, side: THREE.BackSide })));
        [[0, 9, 4, 12, 2.4, 0xffffff], [-10, 3, 2, 3, 8, 0xfff1d6], [10, 2, -2, 3, 8, 0xffffff], [0, -9, 0, 18, 18, 0x302c26]].forEach(([x, y, z, w, h, col]) => {
            const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ color: col, side: THREE.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); envScene.add(m);
        });
        const envMap = pmrem.fromScene(envScene, .04).texture;

        const resize = () => {
            const r = root.getBoundingClientRect();
            if (!r.width || !r.height) return;
            renderer.setSize(r.width, r.height, false);
            camera.aspect = r.width / r.height;
            // Sur écran vertical, on recule la caméra pour que l'objet reste entier.
            baseZ = 10 / Math.min(1, camera.aspect * 1.25);
            camera.updateProjectionMatrix();
        };
        // Redimensionnement différé d'une image : évite la boucle « ResizeObserver loop » du navigateur.
        const ro = window.ResizeObserver ? new ResizeObserver(() => requestAnimationFrame(resize)) : null;
        ro?.observe(root);
        window.addEventListener('resize', resize);

        const onPointer = (e) => {
            const r = root.getBoundingClientRect(); const p = e.touches ? e.touches[0] : e;
            pointer.tx = ((p.clientX - r.left) / r.width - .5) * 2; pointer.ty = ((p.clientY - r.top) / r.height - .5) * 2;
        };
        root.addEventListener('pointermove', onPointer);
        root.addEventListener('touchmove', onPointer, { passive: true });

        const visible = () => root.getClientRects().length > 0 && !root.hidden;
        const loop = () => {
            if (!running) { raf = null; return; }
            raf = requestAnimationFrame(loop);
            if (!visible() || !scene) return;
            const dt = Math.min(.05, clock.getDelta()), t = clock.elapsedTime;
            pointer.x += (pointer.tx - pointer.x) * .05; pointer.y += (pointer.ty - pointer.y) * .05;
            // Parallaxe : la caméra suit doucement le pointeur.
            camera.position.x = parts.cam.x + pointer.x * .55;
            camera.position.y = parts.cam.y - pointer.y * .35;
            camera.position.z = parts.cam.z * baseZ / 10;
            camera.lookAt(parts.look.x, parts.look.y, 0);
            updaters.forEach((fn) => fn(dt, t));
            renderer.render(scene, camera);
        };

        const mat = (o) => new THREE.MeshStandardMaterial(Object.assign({ envMap, envMapIntensity: .6 }, o));
        const goldMat = () => new THREE.MeshStandardMaterial({ color: C(0xd4af5f), metalness: 1, roughness: .26, envMap, envMapIntensity: 1.4 });

        // Fine bande dorée entre deux points (liserés du modèle Prestige).
        const goldLine = (a, b, z, parent) => {
            const len = Math.hypot(b[0] - a[0], b[1] - a[1]);
            const m = new THREE.Mesh(new THREE.BoxGeometry(len, .018, .012), goldMat());
            m.position.set((a[0] + b[0]) / 2, (a[1] + b[1]) / 2, z); m.rotation.z = Math.atan2(b[1] - a[1], b[0] - a[0]); m.castShadow = true;
            parent.add(m); return m;
        };
        const tri = (pts, depth) => {
            const s = new THREE.Shape(); s.moveTo(pts[0][0], pts[0][1]); pts.slice(1).forEach((p) => s.lineTo(p[0], p[1])); s.closePath();
            const geo = new THREE.ExtrudeGeometry(s, { depth, bevelEnabled: true, bevelThickness: .004, bevelSize: .006, bevelSegments: 2, curveSegments: 1 });
            // UV planaires (l'extrusion n'en fournit pas d'exploitables pour le grain du papier).
            const uv = geo.attributes.uv, pos = geo.attributes.position;
            for (let i = 0; i < uv.count; i++) uv.setXY(i, pos.getX(i) / 3 + .5, pos.getY(i) / 3 + .5);
            return geo;
        };

        // Confettis 3D (instanciés) avec une petite physique.
        function confettiSystem(colorsList, metal) {
            const count = 170;
            const mesh = new THREE.InstancedMesh(new THREE.PlaneGeometry(.07, .12), new THREE.MeshStandardMaterial({ side: THREE.DoubleSide, metalness: metal ? .9 : .1, roughness: metal ? .3 : .6, envMap, envMapIntensity: metal ? 1.4 : .5 }), count);
            mesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
            const color = C(), dummy = new THREE.Object3D(), items = [];
            for (let i = 0; i < count; i++) { color.set(colorsList[i % colorsList.length]); mesh.setColorAt(i, color); }
            mesh.instanceColor.needsUpdate = true;
            mesh.visible = false; mesh.frustumCulled = false;
            const update = (dt) => {
                if (!mesh.visible) return;
                let alive = 0;
                items.forEach((p, i) => {
                    p.v.y -= 3.2 * dt; p.v.multiplyScalar(.985); p.p.addScaledVector(p.v, dt); p.r.x += p.s.x * dt; p.r.y += p.s.y * dt; p.r.z += p.s.z * dt; p.life -= dt;
                    if (p.life > 0) alive++;
                    dummy.position.copy(p.p); dummy.rotation.set(p.r.x, p.r.y, p.r.z); dummy.scale.setScalar(Math.max(0, Math.min(1, p.life * 1.5))); dummy.updateMatrix(); mesh.setMatrixAt(i, dummy.matrix);
                });
                mesh.instanceMatrix.needsUpdate = true;
                if (!alive) mesh.visible = false;
            };
            return {
                mesh, update,
                burst(origin) {
                    items.length = 0;
                    for (let i = 0; i < count; i++) {
                        const a = Math.random() * Math.PI * 2, up = 2.6 + Math.random() * 3.4, out = 1 + Math.random() * 3;
                        items.push({ p: origin.clone(), v: new THREE.Vector3(Math.cos(a) * out, up, -.4 - Math.random() * 1.2), r: new THREE.Euler(Math.random() * 6, Math.random() * 6, 0), s: new THREE.Vector3(Math.random() * 10 - 5, Math.random() * 10 - 5, Math.random() * 6 - 3), life: 2.2 + Math.random() * 1.4 });
                    }
                    mesh.visible = true;
                },
            };
        }

        // Poussière lumineuse en suspension.
        function dust(colorHex, n = 260) {
            const geo = new THREE.BufferGeometry(), pos = new Float32Array(n * 3), speed = new Float32Array(n);
            for (let i = 0; i < n; i++) { pos[i * 3] = (Math.random() - .5) * 16; pos[i * 3 + 1] = (Math.random() - .5) * 10; pos[i * 3 + 2] = (Math.random() - .5) * 8 - 1; speed[i] = .08 + Math.random() * .22; }
            geo.setAttribute('position', new THREE.BufferAttribute(pos, 3));
            const pts = new THREE.Points(geo, new THREE.PointsMaterial({ color: colorHex, size: .06, map: dotTexture(THREE), transparent: true, opacity: template === 'prestige' ? .8 : .55, depthWrite: false, blending: template === 'prestige' ? THREE.AdditiveBlending : THREE.NormalBlending }));
            const update = (dt, t) => { for (let i = 0; i < n; i++) { pos[i * 3 + 1] += speed[i] * dt; pos[i * 3] += Math.sin(t * .4 + i) * .002; if (pos[i * 3 + 1] > 5) pos[i * 3 + 1] = -5; } geo.attributes.position.needsUpdate = true; };
            return { pts, update };
        }

        // Libère la mémoire graphique de la scène précédente (aperçu rejoué plusieurs fois).
        const dispose = (root3d) => root3d?.traverse((o) => {
            o.geometry?.dispose();
            [].concat(o.material || []).forEach((m) => { Object.values(m).forEach((v) => v?.isTexture && v !== envMap && v.dispose()); m.dispose(); });
        });

        function build() {
            updaters.clear();
            dispose(scene);
            scene = new THREE.Scene();
            // Le fond est écrit tel quel (pas de conversion) pour correspondre exactement à la couleur CSS.
            scene.background = new THREE.Color(theme.bg);
            scene.fog = new THREE.Fog(theme.bg, 12, 26);
            renderer.toneMappingExposure = theme.exposure;

            // Éclairage studio : lumière principale (ombres douces), contre-jour, ambiance.
            scene.add(new THREE.HemisphereLight(0xffffff, template === 'prestige' ? 0x1a1610 : 0xb9ad98, template === 'prestige' ? .3 : .42));
            const key = new THREE.DirectionalLight(0xfff1dc, template === 'prestige' ? 1.7 : 1.55);
            key.position.set(4, 6, 7); key.castShadow = true; key.shadow.mapSize.set(1024, 1024); key.shadow.radius = 14; key.shadow.blurSamples = 16; key.shadow.bias = -.0006;
            // Lumière d'appoint froide et douce côté gauche : modelé des plis du papier.
            const fill = new THREE.DirectionalLight(0xdfe8ff, template === 'prestige' ? .25 : .35); fill.position.set(-6, 1, 5); scene.add(fill);
            Object.assign(key.shadow.camera, { left: -6, right: 6, top: 6, bottom: -6, near: .5, far: 30 }); key.shadow.camera.updateProjectionMatrix();
            scene.add(key);
            const rim = new THREE.DirectionalLight(C(colors.accent), template === 'prestige' ? 1.1 : .45); rim.position.set(-5, 3, -4); scene.add(rim);
            const glint = new THREE.PointLight(0xffffff, 0, 6); glint.position.set(-4, 1, 3); scene.add(glint);

            // Mur de fond qui reçoit l'ombre (profondeur).
            const wall = new THREE.Mesh(new THREE.PlaneGeometry(60, 40), new THREE.ShadowMaterial({ opacity: template === 'prestige' ? .4 : .1 }));
            wall.position.z = -1.1; wall.receiveShadow = true; scene.add(wall);

            const d = dust(C(theme.dust), template === 'modern' ? 120 : 260);
            if (template !== 'modern') { scene.add(d.pts); updaters.add(d.update); }
            const conf = confettiSystem(theme.confetti || [colors.accent, colors.primary, '#ffffff', '#ffd27a'], theme.metal);
            scene.add(conf.mesh); updaters.add(conf.update);

            parts = { scene, key, glint, conf, cam: { x: 0, y: .3, z: 13 }, look: { x: 0, y: 0 } };
            return template === 'modern' ? buildBooklet(parts) : buildEnvelope(parts);
        }

        function buildEnvelope(p) {
            const W = 3.4, H = 2.35;
            const group = new THREE.Group(); scene.add(group);
            const paperMap = paperTexture(THREE, theme.paper, template === 'prestige' ? .6 : 1);
            const foldMap = paperTexture(THREE, theme.fold, template === 'prestige' ? .6 : 1);
            const paper = mat({ map: paperMap, bumpMap: paperMap, bumpScale: .0025, roughness: template === 'prestige' ? .5 : .88, metalness: template === 'prestige' ? .15 : 0 });
            const fold = mat({ map: foldMap, bumpMap: foldMap, bumpScale: .0025, roughness: template === 'prestige' ? .5 : .9, metalness: template === 'prestige' ? .15 : 0 });
            const liner = mat({ map: linerTexture(THREE, theme.liner, template === 'prestige' ? '#c9a35a' : colors.accent), roughness: .8 });

            // Dos de l'enveloppe (face intérieure = doublure).
            const back = new THREE.Mesh(new THREE.BoxGeometry(W, H, .03), [paper, paper, paper, paper, liner, paper]);
            back.castShadow = true; back.receiveShadow = true; group.add(back);

            // Carte (dans la poche).
            const cardTex = cardTexture(THREE, card, { ...colors, template }, 1536, 1040);
            const cardFace = mat({ map: cardTex, roughness: .55, envMapIntensity: .35 });
            const cardEdge = mat({ color: template === 'prestige' ? 0x12110f : 0xfffdf8, roughness: .7 });
            const cardMesh = new THREE.Mesh(new THREE.BoxGeometry(W * .9, H * .86, .016), [cardEdge, cardEdge, cardEdge, cardEdge, cardFace, cardEdge]);
            cardMesh.position.set(0, -.02, .04); cardMesh.castShadow = true; cardMesh.receiveShadow = true; group.add(cardMesh);

            // Poche avant : rabats gauche, droit et bas.
            const fl = new THREE.Mesh(tri([[-W / 2, H / 2], [-W / 2, -H / 2], [.04, -.06]], .006), fold);
            const fr = new THREE.Mesh(tri([[W / 2, H / 2], [W / 2, -H / 2], [-.04, -.06]], .006), fold);
            const fb = new THREE.Mesh(tri([[-W / 2, -H / 2], [W / 2, -H / 2], [0, .12]], .006), paper);
            fl.position.z = .062; fr.position.z = .062; fb.position.z = .072;
            [fl, fr, fb].forEach((m) => { m.castShadow = true; m.receiveShadow = true; group.add(m); });

            // Rabat supérieur : charnière sur le bord haut, s'ouvre vers l'arrière.
            const hinge = new THREE.Group(); hinge.position.set(0, H / 2, 0); group.add(hinge);
            const flapShape = [[-W / 2, 0], [W / 2, 0], [0, -H * .6]];
            const flapOut = new THREE.Mesh(tri(flapShape, .006), paper); flapOut.position.z = .086; flapOut.castShadow = true;
            const flapInGeo = new THREE.ShapeGeometry(new THREE.Shape(flapShape.map(([x, y]) => new THREE.Vector2(x, y))));
            const flapIn = new THREE.Mesh(flapInGeo, new THREE.MeshStandardMaterial({ map: liner.map, roughness: .8, side: THREE.BackSide, envMap }));
            flapIn.position.z = .084;
            hinge.add(flapOut, flapIn);

            if (template === 'prestige') {
                // Liserés dorés sur les plis et le rabat.
                goldLine([-W / 2, -H / 2], [0, .12], .081, group); goldLine([W / 2, -H / 2], [0, .12], .081, group);
                goldLine([-W / 2, 0], [0, -H * .6], .094, hinge); goldLine([W / 2, 0], [0, -H * .6], .094, hinge);
                [[-W / 2, H / 2, W / 2, H / 2], [-W / 2, -H / 2, W / 2, -H / 2], [-W / 2, -H / 2, -W / 2, H / 2], [W / 2, -H / 2, W / 2, H / 2]].forEach(([a, b, c, e]) => goldLine([a, b], [c, e], .02, group));
            }

            // Cachet de cire : contour coulé irrégulier, bords arrondis, cassure en zigzag entre deux moitiés.
            const sealColor = C(template === 'prestige' ? '#a8792f' : colors.accent).multiplyScalar(.82);
            const emblem = sealTexture(THREE, card.initials);
            const wax = new THREE.MeshPhysicalMaterial({ color: sealColor, roughness: .42, metalness: template === 'prestige' ? .45 : 0, clearcoat: .45, clearcoatRoughness: .4, bumpMap: emblem, bumpScale: -.02, envMap, envMapIntensity: .4 });
            const seal = new THREE.Group(); seal.position.set(0, -H * .6 + .06, .1); hinge.add(seal);
            const R = .36;
            const rim = (t) => R + .028 * Math.sin(5 * t + .7) + .016 * Math.sin(11 * t + 2.1) + .01 * Math.sin(17 * t);
            const crack = [[.015, -R], [-.035, -.2], [.03, -.06], [-.025, .07], [.03, .2], [0, R]];
            const halfShape = (left) => {
                const s2 = new THREE.Shape();
                const from = left ? Math.PI / 2 : -Math.PI / 2, steps = 40;
                for (let i = 0; i <= steps; i++) { const t = from + (i / steps) * Math.PI; const r = rim(t); i ? s2.lineTo(Math.cos(t) * r, Math.sin(t) * r) : s2.moveTo(Math.cos(t) * r, Math.sin(t) * r); }
                (left ? crack : [...crack].reverse()).forEach(([x, y]) => s2.lineTo(x, y));
                return s2;
            };
            const halves = [true, false].map((left) => {
                const geo = new THREE.ExtrudeGeometry(halfShape(left), { depth: .035, bevelEnabled: true, bevelThickness: .03, bevelSize: .03, bevelSegments: 5, curveSegments: 8 });
                // UV communes aux deux moitiés : l'emblème reste continu à travers la cassure.
                const uv = geo.attributes.uv, pos = geo.attributes.position;
                for (let i = 0; i < uv.count; i++) uv.setXY(i, pos.getX(i) / (2.4 * R) + .5, pos.getY(i) / (2.4 * R) + .5);
                const h = new THREE.Group(); const m = new THREE.Mesh(geo, wax); m.castShadow = true; h.add(m); seal.add(h);
                return h;
            });
            const frags = Array.from({ length: 10 }, () => { const f = new THREE.Mesh(new THREE.TetrahedronGeometry(.035 + Math.random() * .03), wax); f.visible = false; seal.add(f); return f; });

            group.traverse((o) => { if (o.isMesh) o.receiveShadow = true; });
            Object.assign(p, { kind: 'envelope', group, hinge, cardMesh, cardFace, seal, halves, frags, W, H });
            return p;
        }

        function buildBooklet(p) {
            const W = 2.3, H = 3.2;
            const group = new THREE.Group(); scene.add(group);
            const cardTex = cardTexture(THREE, card, { ...colors, template, portrait: true }, 1040, 1448);
            const cardFace = mat({ map: cardTex, roughness: .55, envMapIntensity: .35 });
            const edge = mat({ color: C(0xffffff), roughness: .7 });
            const page = new THREE.Mesh(new THREE.BoxGeometry(W, H, .02), [edge, edge, edge, edge, cardFace, edge]);
            page.castShadow = true; page.receiveShadow = true; group.add(page);

            // Couverture : face avant aux couleurs de la structure, charnière à gauche.
            const [cc, cg] = canvasOf(1040, 1448);
            cg.fillStyle = colors.primary; cg.fillRect(0, 0, 1040, 1448);
            cg.textAlign = 'center'; cg.textBaseline = 'middle';
            cg.strokeStyle = colors.accent; cg.globalAlpha = .55; cg.lineWidth = 3; cg.strokeRect(60, 60, 920, 1328); cg.globalAlpha = 1;
            cg.fillStyle = colors.accent; cg.font = '700 34px -apple-system, Helvetica, Arial, sans-serif'; cg.fillText(String(card.brand || '').toUpperCase(), 520, 560);
            cg.fillStyle = '#ffffff'; cg.font = '600 96px "Cormorant Garamond", Georgia, serif'; cg.fillText('Vous êtes', 520, 690); cg.fillText('invité(e)', 520, 800);
            cg.globalAlpha = .7; cg.font = '600 28px -apple-system, Helvetica, Arial, sans-serif'; cg.fillText('TOUCHEZ POUR OUVRIR', 520, 1050); cg.globalAlpha = 1;
            const coverTex = new THREE.CanvasTexture(cc); coverTex.encoding = THREE.sRGBEncoding; coverTex.anisotropy = 8;
            document.fonts?.load?.('600 40px "Cormorant Garamond"').then(() => { cg.fillStyle = colors.primary; cg.fillRect(60, 620, 920, 260); cg.fillStyle = '#fff'; cg.font = '600 96px "Cormorant Garamond", Georgia, serif'; cg.fillText('Vous êtes', 520, 690); cg.fillText('invité(e)', 520, 800); coverTex.needsUpdate = true; });
            const coverFront = new THREE.MeshPhysicalMaterial({ map: coverTex, roughness: .45, clearcoat: .6, clearcoatRoughness: .3, envMap, envMapIntensity: .7 });
            const coverSide = mat({ color: C(colors.primary), roughness: .5 });
            const coverIn = mat({ color: C(colors.primary).lerp(C('#ffffff'), .82), roughness: .8 });
            const hinge = new THREE.Group(); hinge.position.set(-W / 2, 0, .05); group.add(hinge);
            const cover = new THREE.Mesh(new THREE.BoxGeometry(W, H, .05), [coverSide, coverSide, coverSide, coverSide, coverFront, coverIn]);
            cover.position.x = W / 2; cover.castShadow = true; hinge.add(cover);

            // Formes en suspension (motion design).
            const shapes = [];
            const shapeMat = (c) => new THREE.MeshPhysicalMaterial({ color: C(c), roughness: .25, clearcoat: 1, clearcoatRoughness: .15, envMap, envMapIntensity: .9 });
            const defs = [
                [new THREE.TorusGeometry(.42, .14, 32, 64), colors.accent, [-3.4, 1.6, -.4]],
                [new THREE.SphereGeometry(.38, 48, 32), colors.primary, [3.2, 1.9, -.6]],
                [new THREE.IcosahedronGeometry(.32, 0), colors.accent, [3.6, -1.6, .2]],
                [new THREE.CylinderGeometry(.22, .22, .7, 40), '#ffffff', [-3.1, -1.9, .1]],
                [new THREE.SphereGeometry(.16, 32, 24), colors.accent, [2.1, 2.6, .5]],
                [new THREE.TorusGeometry(.22, .07, 24, 48), colors.primary, [-2.2, -2.7, .4]],
            ];
            defs.forEach(([geo, col, pos], i) => {
                const m = new THREE.Mesh(geo, shapeMat(col)); m.position.set(...pos); m.castShadow = true; m.userData = { base: new THREE.Vector3(...pos), phase: i * 1.3, spin: .2 + Math.random() * .4 };
                scene.add(m); shapes.push(m);
            });
            updaters.add((dt, t) => shapes.forEach((m) => { const u = m.userData; m.position.y = u.base.y + Math.sin(t * .8 + u.phase) * .18; m.position.x = u.base.x + Math.cos(t * .5 + u.phase) * .1; m.rotation.x += u.spin * dt; m.rotation.y += u.spin * .7 * dt; }));

            Object.assign(p, { kind: 'booklet', group, hinge, cover, cardMesh: page, cardFace, shapes, W, H });
            return p;
        }

        return {
            THREE, camera,
            baseZ: () => baseZ,
            build() { const p = build(); resize(); return p; },
            start() { running = true; clock.getDelta(); if (!raf) loop(); },
            stop() { running = false; },
            // Rectangle à l'écran (px, relatif à la racine) d'un objet plan.
            screenRect(mesh, w, h) {
                const r = root.getBoundingClientRect(), pts = [[-w / 2, -h / 2], [w / 2, -h / 2], [w / 2, h / 2], [-w / 2, h / 2]];
                mesh.updateMatrixWorld(); camera.updateMatrixWorld();
                const xs = [], ys = [];
                pts.forEach(([x, y]) => { const v = new THREE.Vector3(x, y, 0).applyMatrix4(mesh.matrixWorld).project(camera); xs.push((v.x + 1) / 2 * r.width); ys.push((1 - v.y) / 2 * r.height); });
                return { left: Math.min(...xs), top: Math.min(...ys), width: Math.max(...xs) - Math.min(...xs), height: Math.max(...ys) - Math.min(...ys) };
            },
            // Distance caméra pour qu'un objet de largeur w occupe la fraction f de la largeur visible.
            fitZ(w, h, f) {
                const vFov = camera.fov * Math.PI / 180, aspect = camera.aspect || 1;
                const zW = (w / f) / (2 * Math.tan(vFov / 2) * aspect), zH = (h / (f * .82)) / (2 * Math.tan(vFov / 2));
                return Math.max(zW, zH);
            },
        };
    }

    /* ---------- Orchestration ---------- */
    function init(root) {
        if (root.dataset.ieReady) return;
        root.dataset.ieReady = '1';
        const gsap = window.gsap;
        const template = root.dataset.ieTemplate;
        // La musique peut changer entre deux aperçus (data-ie-music relu à chaque reset).
        let musicRaw = root.dataset.ieMusic || 'null';
        let music = JSON.parse(musicRaw);
        const card = JSON.parse(root.dataset.ieCard || '{}');
        const preview = root.classList.contains('is-preview');
        const sound = document.getElementById(root.dataset.ieSound);
        const $ = (s) => root.querySelector(s);
        const style = getComputedStyle(root);
        const colors = { accent: style.getPropertyValue('--ie-accent').trim() || '#b98943', primary: style.getPropertyValue('--ie-primary').trim() || '#171713' };
        const finalEl = $('.ie-final'), video = $('.ie-video');
        let player = null, playing = false, opened = false, finished = false, idle = [], tl = null, autoTimer = null, stage = null, p = null, resetToken = 0;

        const setPlaying = (on) => {
            playing = on;
            if (!sound) return;
            sound.hidden = !music;
            sound.classList.toggle('is-playing', on);
            sound.querySelector('[data-ie-label]').textContent = on ? 'Couper le son' : 'Écouter la musique';
        };
        const play = () => { if (!music) return; player = player || createPlayer(music); if (!player) return; player.play(); setPlaying(true); };
        const stop = () => { player?.pause(); setPlaying(false); };
        sound?.addEventListener('click', () => (playing ? stop() : play()));

        const use3D = template !== 'video' && !!(window.THREE && gsap) && !reduced;

        const finish = () => {
            if (finished) return;
            finished = true;
            clearTimeout(autoTimer);
            video?.pause();
            const done = () => {
                stage?.stop();
                root.classList.add('is-done');
                document.body.classList.remove('ie-lock');
                if (!preview) { try { localStorage.setItem(root.dataset.ieKey, '1'); } catch (e) {} root.hidden = true; }
            };
            if (gsap && !reduced) {
                gsap.to($('.ie-continue'), { autoAlpha: 0, duration: .25 });
                gsap.to(finalEl, { y: '-=30', autoAlpha: 0, duration: .55, ease: 'power2.in' });
                gsap.to(root, { autoAlpha: 0, duration: .7, delay: .3, ease: 'power1.inOut', onComplete: done });
            } else done();
        };

        // Place la carte HTML exactement sur la carte 3D (raccord invisible), sinon au centre.
        const placeFinal = (rect) => {
            const rr = root.getBoundingClientRect();
            const ratio = template === 'modern' ? 2.3 / 3.2 : (3.4 * .9) / (2.35 * .86);
            const target = rect || (() => { const w = Math.min(rr.width * .86, ratio >= 1 ? 560 : 380); return { width: w, height: w / ratio, left: (rr.width - w) / 2, top: (rr.height - w / ratio) / 2 - rr.height * .03 }; })();
            Object.assign(finalEl.style, { width: target.width + 'px', height: target.height + 'px', left: target.left + 'px', top: target.top + 'px', transform: 'none' });
        };
        const showContinue = (at) => {
            tl.fromTo($('.ie-continue'), { autoAlpha: 0, y: 16 }, { autoAlpha: 1, y: 0, duration: .6, ease: 'power3.out' }, at)
              .call(() => { autoTimer = setTimeout(finish, 7000); }, null, at);
        };

        const intro = () => {
            if (!gsap) return;
            gsap.set($('.ie-hint'), { autoAlpha: 0 });
            if (template === 'video') {
                gsap.to($('.ie-hint'), { autoAlpha: 1, duration: .6, delay: .3 });
                return;
            }
            if (!use3D) { gsap.to($('.ie-hint'), { autoAlpha: 1, duration: .6 }); return; }
            stage = stage || createStage(root, template, colors, card);
            if (!stage) { gsap.to($('.ie-hint'), { autoAlpha: 1, duration: .6 }); return; }
            p = stage.build();
            stage.start();
            // Entrée : l'objet arrive en tournoyant, la caméra se pose, la lumière monte.
            const g = p.group;
            g.position.set(0, 3.6, -3); g.rotation.set(-1.1, .7, -.5);
            p.cam.z = 15;
            const intro = gsap.timeline({ defaults: { ease: 'expo.out' } });
            intro.to(g.position, { x: 0, y: 0, z: 0, duration: 2.1 }, 0)
                 .to(g.rotation, { x: .16, y: -.22, z: .04, duration: 2.4 }, 0)
                 .to(p.cam, { z: 10, duration: 2.4, ease: 'power3.out' }, 0);
            if (p.kind === 'envelope') {
                p.seal.scale.setScalar(.001);
                intro.to(p.seal.scale, { x: 1, y: 1, z: 1, duration: 1.1, ease: 'elastic.out(1, .5)' }, 1.2);
            } else {
                p.shapes.forEach((s, i) => { s.scale.setScalar(.001); intro.to(s.scale, { x: 1, y: 1, z: 1, duration: 1.2, ease: 'back.out(1.8)' }, .5 + i * .08); });
            }
            intro.to($('.ie-hint'), { autoAlpha: 1, duration: .7, ease: 'power2.out' }, 1.6);
            // Flottement au repos.
            idle.push(gsap.to(g.position, { y: .1, duration: 2.6, repeat: -1, yoyo: true, ease: 'sine.inOut', delay: 2.2 }));
            idle.push(gsap.to(g.rotation, { y: .02, x: .08, duration: 3.2, repeat: -1, yoyo: true, ease: 'sine.inOut', delay: 2.4 }));
            idle.push(gsap.to($('.ie-hint'), { y: -4, duration: 1.2, repeat: -1, yoyo: true, ease: 'sine.inOut', delay: 2.4 }));
            if (p.kind === 'envelope') idle.push(gsap.to(p.seal.rotation, { z: .12, duration: 1.4, repeat: -1, yoyo: true, ease: 'sine.inOut', delay: 2 }));
        };

        // Fin commune : la carte 3D vient face caméra, confettis, puis la carte HTML prend le relais.
        const revealCard = (at) => {
            const cm = p.cardMesh, w = p.kind === 'envelope' ? p.W * .9 : p.W, h = p.kind === 'envelope' ? p.H * .86 : p.H;
            tl.call(() => p.scene.attach(cm), null, at)
              .to(p.cam, { z: () => stage.fitZ(w, h, .8) * 10 / stage.baseZ(), duration: 1.4, ease: 'power3.inOut' }, at)
              .to(cm.position, { x: 0, y: .05, z: 0, duration: 1.4, ease: 'power3.inOut' }, at)
              .to(cm.rotation, { x: 0, y: 0, z: 0, duration: 1.4, ease: 'power3.inOut' }, at)
              .to(p.look, { x: 0, y: .05, duration: 1.4, ease: 'power3.inOut' }, at)
              // Les confettis jaillissent de derrière la carte, sans masquer son texte.
              .call(() => { const o = new stage.THREE.Vector3(0, .1, -.35); p.conf.burst(o); }, null, at + .6)
              .to($('.ie-flash'), { autoAlpha: template === 'prestige' ? .35 : .45, duration: .18, yoyo: true, repeat: 1 }, at + .55)
              // Reflet qui balaie la carte.
              .fromTo(p.glint.position, { x: -4 }, { x: 4, duration: 1.4, ease: 'power2.inOut' }, at + .9)
              .fromTo(p.glint, { intensity: 0 }, { intensity: 2.2, duration: .5, yoyo: true, repeat: 1 }, at + .9)
              .call(() => {
                  placeFinal(stage.screenRect(cm, w, h));
                  gsap.set(finalEl, { autoAlpha: 0 });
              }, null, at + 1.7)
              .to(finalEl, { autoAlpha: 1, duration: .45, ease: 'power1.out' }, at + 1.75);
            showContinue(at + 2.2);
        };

        const open = () => {
            if (opened) return;
            opened = true;
            idle.forEach((t) => t.kill()); idle = [];
            play();
            if (navigator.vibrate) navigator.vibrate(18);
            if (!gsap) { finish(); return; }
            gsap.to([$('.ie-hint'), $('.ie-hit')], { autoAlpha: 0, duration: .25 });

            if (template === 'video') {
                // Animation importée par la structure : lecture plein écran, puis la carte.
                gsap.to($('.ie-top'), { autoAlpha: 1, duration: .3 });
                video.muted = false; video.currentTime = 0;
                video.play().catch(() => { video.muted = true; video.play().catch(() => {}); });
                video.onended = () => {
                    tl = gsap.timeline();
                    placeFinal(null);
                    tl.to(video, { autoAlpha: .25, duration: .6 }, 0).fromTo(finalEl, { autoAlpha: 0, scale: .94 }, { autoAlpha: 1, scale: 1, duration: .8, ease: 'power3.out' }, .2);
                    showContinue(.9);
                };
                return;
            }

            if (!use3D || !p) {
                tl = gsap.timeline(); placeFinal(null);
                tl.fromTo(finalEl, { autoAlpha: 0, y: 20 }, { autoAlpha: 1, y: 0, duration: .7, ease: 'power3.out' }, 0);
                showContinue(.6); return;
            }

            const g = p.group;
            tl = gsap.timeline();
            tl.to(g.rotation, { x: 0, y: 0, z: 0, duration: .8, ease: 'power3.out' }, 0)
              .to(g.position, { y: 0, z: .35, duration: .8, ease: 'power3.out' }, 0)
              .to(p.cam, { z: 8.6, duration: 1.2, ease: 'power2.inOut' }, 0);

            if (p.kind === 'envelope') {
                if (music) sfx('crack');
                tl.to(p.seal.scale, { x: 1.12, y: 1.12, z: 1.12, duration: .12, ease: 'power2.out' }, 0)
                  .to($('.ie-flash'), { autoAlpha: .3, duration: .1, yoyo: true, repeat: 1 }, .1)
                  .call(() => p.frags.forEach((f) => { f.visible = true; f.position.set(0, 0, 0); }), null, .12)
                  .to(p.frags.map((f) => f.position), { x: () => gsap.utils.random(-1.2, 1.2), y: () => gsap.utils.random(-1.4, .4), z: () => gsap.utils.random(.4, 1.6), duration: .9, ease: 'power2.out', stagger: .01 }, .12)
                  .to(p.frags.map((f) => f.rotation), { x: () => gsap.utils.random(-6, 6), y: () => gsap.utils.random(-6, 6), duration: .9, stagger: .01 }, .12)
                  .to(p.frags.map((f) => f.scale), { x: .01, y: .01, z: .01, duration: .4, stagger: .01 }, .75)
                  // Les deux moitiés du cachet se détachent et tombent.
                  .to(p.halves[0].position, { x: -.7, y: -1.6, z: .9, duration: 1, ease: 'power2.in' }, .14)
                  .to(p.halves[0].rotation, { y: -2.4, z: 1.6, duration: 1, ease: 'power1.in' }, .14)
                  .to(p.halves[1].position, { x: .7, y: -1.7, z: 1, duration: 1, ease: 'power2.in' }, .14)
                  .to(p.halves[1].rotation, { y: 2.2, z: -1.8, duration: 1, ease: 'power1.in' }, .14)
                  .to(p.halves.flatMap((h) => h.children.map((c) => c.scale)), { x: .01, y: .01, z: .01, duration: .3 }, .95)
                  // Le rabat s'ouvre vers l'arrière avec un léger rebond.
                  .to(p.hinge.rotation, { x: -Math.PI * .97, duration: 1.15, ease: 'back.inOut(1.3)' }, .4)
                  .call(() => { if (music) sfx('whoosh'); }, null, .85)
                  // La carte sort de la poche.
                  .to(p.cardMesh.position, { y: p.H * .93, z: .05, duration: 1.1, ease: 'power3.out' }, 1.35)
                  .to(p.cardMesh.rotation, { x: -.06, duration: 1.1, ease: 'power3.out' }, 1.35)
                  // L'enveloppe s'éloigne vers le bas.
                  .to(g.position, { y: -6.5, z: -1.2, duration: 1.3, ease: 'power2.in' }, 2.35)
                  .to(g.rotation, { x: .7, duration: 1.3, ease: 'power2.in' }, 2.35);
                revealCard(2.3);
            } else {
                if (music) sfx('whoosh');
                tl.to(g.position, { x: p.W / 2, duration: 1.2, ease: 'power3.inOut' }, .1)
                  .to(p.hinge.rotation, { y: -Math.PI * .96, duration: 1.5, ease: 'power3.inOut' }, .15)
                  .to(p.shapes.map((s) => s.position), { z: '+=0.8', duration: 1.6, ease: 'power2.out' }, .2)
                  .to(p.cover.position, { z: -.2, duration: .6 }, 1.4)
                  .to(p.hinge.position, { x: -p.W / 2 - 4, z: -2, duration: 1.1, ease: 'power2.in' }, 1.8)
                  .to(g.position, { x: 0, duration: 1, ease: 'power3.inOut' }, 1.8)
                  .to(p.shapes.map((s) => s.scale), { x: .6, y: .6, z: .6, duration: 1.4, ease: 'power2.inOut' }, 1.8);
                revealCard(1.9);
            }
        };

        $('.ie-hit')?.addEventListener('click', open);
        $('.ie-hit')?.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
        $('[data-ie-skip]')?.addEventListener('click', finish);
        $('[data-ie-continue]')?.addEventListener('click', finish);

        root.reset = () => {
            stop(); clearTimeout(autoTimer); idle.forEach((t) => t.kill()); idle = []; tl?.kill();
            if ((root.dataset.ieMusic || 'null') !== musicRaw) { player = null; musicRaw = root.dataset.ieMusic || 'null'; music = JSON.parse(musicRaw); setPlaying(false); }
            if (gsap) { gsap.killTweensOf([root, ...root.querySelectorAll('*')]); gsap.set([root, finalEl, $('.ie-continue'), $('.ie-hit'), $('.ie-hint'), $('.ie-flash'), video].filter(Boolean), { clearProps: 'all' }); }
            if (video) { video.pause(); video.currentTime = 0; video.onended = null; }
            root.classList.remove('is-done'); root.hidden = false; opened = false; finished = false;
            stage?.stop();
            // L'aperçu peut être relancé avant que sa fenêtre soit affichée : on attend qu'il ait une taille.
            const token = ++resetToken;
            const tryIntro = (n = 0) => {
                if (token !== resetToken) return;
                const r = root.getBoundingClientRect();
                if (r.width && r.height) intro();
                else if (n < 150) requestAnimationFrame(() => tryIntro(n + 1));
            };
            tryIntro();
        };

        let seen = false;
        try { seen = !preview && localStorage.getItem(root.dataset.ieKey) === '1'; } catch (e) {}
        if (!preview && (seen || reduced)) { root.hidden = true; setPlaying(false); return; }
        if (!preview) document.body.classList.add('ie-lock');
        setPlaying(false);
        if (sound && !preview) sound.hidden = true;
        if (!preview) intro();
    }

    const boot = () => document.querySelectorAll('[data-ie]').forEach(init);
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();
    return { init, boot, createPlayer };
})();
</script>
@endpush
@endonce

<div id="{{ $uid }}" @class(['ie', 'ie--' . $template, 'is-preview' => $preview]) data-ie data-ie-template="{{ $template }}" data-ie-key="{{ $storageKey ?? $uid }}" data-ie-music='@json($experience['music'] ?? null)' data-ie-card='@json($card)' data-ie-sound="{{ $uid }}-sound" style="--ie-primary: {{ $experience['primary'] ?? '#171713' }}; --ie-accent: {{ $experience['accent'] ?? '#b98943' }}" role="dialog" aria-modal="{{ $preview ? 'false' : 'true' }}" aria-label="Ouvrir votre invitation">
    <div class="ie-bg"></div>
    @if($video)
        <video class="ie-video" src="{{ $video }}" playsinline preload="auto"></video>
    @else
        <canvas class="ie-3d" aria-hidden="true"></canvas>
    @endif
    <div class="ie-flash" aria-hidden="true"></div>
    <button type="button" class="ie-hit" aria-label="Ouvrir l’invitation"></button>
    <div class="ie-top"><button type="button" class="ie-skip" data-ie-skip>Passer <i class="bi bi-chevron-right"></i></button></div>
    <div class="ie-final" aria-live="polite">
        <div class="ie-card"><x-invitation.card-inner :experience="$experience" :initials="$initials" :guest="$guest" :title="$title" :date="$date" :place="$place" /></div>
    </div>
    <p class="ie-hint"><i class="bi bi-hand-index"></i>{{ match ($template) { 'modern' => 'Touchez le livret pour l’ouvrir', 'video' => 'Touchez pour lancer votre invitation', default => 'Touchez le cachet pour ouvrir' } }}</p>
    <button type="button" class="ie-continue" data-ie-continue>Découvrir mon invitation<i class="bi bi-arrow-right"></i></button>
</div>
<button type="button" id="{{ $uid }}-sound" @class(['ie-sound', 'is-preview' => $preview]) hidden aria-live="polite">
    <span class="ie-eq" aria-hidden="true"><span></span><span></span><span></span></span><span data-ie-label>Écouter la musique</span>
</button>
