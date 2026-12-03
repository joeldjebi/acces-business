@php
    $ieOrganization = auth()->user()->organization;
    $iePlatform = \App\Support\InvitationExperience::platform();
    $ieTemplates = \App\Support\InvitationExperience::templates();
    $ieOrg = \App\Support\InvitationExperience::organization($ieOrganization);
    $ieChoice = isset($event) && $event ? \App\Support\InvitationExperience::eventChoice($event) : ['template' => 'inherit', 'music' => 'inherit', 'video' => null, 'music_file' => null, 'music_title' => null];
    $ieTemplate = old('invitation_experience.template', $ieChoice['template']);
    $ieMusic = old('invitation_experience.music', $ieChoice['music']);
    // Import de vidéo et de musique propres à l'événement : option des forfaits payants.
    $iePaid = \App\Support\InvitationExperience::canUseCustomMusic($ieOrganization);
    $iePaidReason = $iePaid ? null : \App\Support\InvitationExperience::customMusicDeniedReason($ieOrganization);
    $ieCustomAllowed = $iePaid && $ieOrg['custom_music'];
    $ieOrgTemplateName = $ieOrg['enabled'] ? ($ieTemplates[$ieOrg['template']]['name'] ?? $iePlatform['templates'][$iePlatform['default_template']]['name']) : 'Aucune';
    $ieOrgMusicName = ['platform' => 'Musique de la plateforme', 'custom' => 'Ma musique', 'none' => 'Sans musique'][$ieOrg['music_source']] ?? 'Musique de la plateforme';
    $ieIcons = ['classic' => 'bi-envelope-heart', 'prestige' => 'bi-gem', 'modern' => 'bi-book'];
    $ieVideoUrl = \App\Support\InvitationExperience::videoUrl($ieChoice['video']);
    $ieEventMusicUrl = \App\Support\InvitationExperience::musicUrl($ieChoice['music_file']);

    // Musique jouée pour chaque choix (aperçu et écoute).
    $ieOrgTemplate = $ieOrg['enabled'] && isset($ieTemplates[$ieOrg['template']]) ? $ieOrg['template'] : null;
    $iePlatformMusic = $iePlatform['music']
        ? ['type' => 'file', 'url' => \App\Support\InvitationExperience::musicUrl($iePlatform['music']), 'title' => $iePlatform['music_title']]
        : ['type' => 'synth', 'url' => null, 'title' => 'Mélodie de la plateforme'];
    $ieCustomMusic = $ieCustomAllowed
        ? ['type' => 'file', 'url' => \App\Support\InvitationExperience::musicUrl($ieOrg['custom_music']), 'title' => $ieOrg['custom_music_title']]
        : null;
    $ieMusicOptions = [
        'platform' => $iePlatformMusic,
        'custom' => $ieCustomMusic ?? $iePlatformMusic,
        'event' => $ieEventMusicUrl ? ['type' => 'file', 'url' => $ieEventMusicUrl, 'title' => $ieChoice['music_title']] : null,
        'none' => null,
    ];
    $ieMusicOptions['inherit'] = $ieMusicOptions[$ieOrg['music_source']] ?? $iePlatformMusic;
    $iePreviewTitle = isset($event) && $event ? $event->titre : 'Votre événement';
@endphp

@if($iePlatform['enabled'] && $ieTemplates)
    <div class="form-group" data-ie-step>
        <span class="form-label">Animation d’ouverture</span>
        <div class="choice-grid">
            <label class="choice">
                <input type="radio" name="invitation_experience[template]" value="inherit" @checked($ieTemplate === 'inherit')>
                <span class="choice-body"><i class="bi bi-building"></i><strong>Réglage de la structure</strong><small>{{ $ieOrgTemplateName }}</small>@if($ieOrgTemplate)<button type="button" class="choice-preview" data-ie-preview="{{ $ieOrgTemplate }}"><i class="bi bi-play-circle"></i>Aperçu</button>@endif</span>
            </label>
            @foreach($ieTemplates as $key => $tpl)
                <label class="choice">
                    <input type="radio" name="invitation_experience[template]" value="{{ $key }}" @checked($ieTemplate === $key)>
                    <span class="choice-body"><i class="bi {{ $ieIcons[$key] ?? 'bi-stars' }}"></i><strong>{{ $tpl['name'] }}</strong><small>{{ \Illuminate\Support\Str::limit($tpl['description'], 70) }}</small><button type="button" class="choice-preview" data-ie-preview="{{ $key }}"><i class="bi bi-play-circle"></i>Aperçu 3D</button></span>
                </label>
            @endforeach
            <label @class(['choice', 'is-locked' => !$iePaid]) @if(!$iePaid) title="{{ $iePaidReason }}" @endif>
                <input type="radio" name="invitation_experience[template]" value="video" @checked($ieTemplate === 'video') @disabled(!$iePaid) data-ie-video-radio>
                <span class="choice-body">
                    <i class="bi {{ $iePaid ? 'bi-film' : 'bi-lock' }}"></i><strong>Ma vidéo</strong>
                    <small data-ie-video-name>{{ $iePaid ? ($ieVideoUrl ? 'Vidéo importée' : 'Importez votre propre animation') : 'Forfait payant requis' }}</small>
                    @if($iePaid)<button type="button" class="choice-preview" data-ie-preview="video" @if(!$ieVideoUrl) hidden @endif><i class="bi bi-play-circle"></i>Aperçu</button>@endif
                </span>
            </label>
            <label class="choice">
                <input type="radio" name="invitation_experience[template]" value="none" @checked($ieTemplate === 'none')>
                <span class="choice-body"><i class="bi bi-slash-circle"></i><strong>Aucune</strong><small>Les invités arrivent directement sur le formulaire.</small></span>
            </label>
        </div>
        @if($iePaid)
            <div class="ie-upload" data-ie-video-panel @if($ieTemplate !== 'video') hidden @endif>
                <label class="form-label" for="invitation_video">{{ $ieVideoUrl ? 'Remplacer la vidéo' : 'Vidéo de l’animation' }}</label>
                <input type="file" class="form-control @error('invitation_video') is-invalid @enderror" id="invitation_video" name="invitation_video" accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov" data-ie-video-input>
                @error('invitation_video')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">MP4, WebM ou MOV · 50 Mo max · idéalement 5 à 20 secondes, au format vertical ou carré pour le mobile. La carte d’invitation s’affiche à la fin de la vidéo.</div>
            </div>
        @endif
        @error('invitation_experience.template')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>

    <div class="form-group">
        <span class="form-label">Musique</span>
        <div class="choice-grid">
            <label class="choice">
                <input type="radio" name="invitation_experience[music]" value="inherit" @checked($ieMusic === 'inherit')>
                <span class="choice-body"><i class="bi bi-building"></i><strong>Réglage de la structure</strong><small>{{ $ieOrgMusicName }}</small>@if($ieMusicOptions['inherit'])<button type="button" class="choice-listen" data-ie-listen="inherit"><i class="bi bi-play-fill"></i><span>Écouter</span></button>@endif</span>
            </label>
            <label class="choice">
                <input type="radio" name="invitation_experience[music]" value="platform" @checked($ieMusic === 'platform')>
                <span class="choice-body"><i class="bi bi-music-note-beamed"></i><strong>Plateforme</strong><small>{{ $iePlatform['music_title'] ?: 'Mélodie douce' }}</small><button type="button" class="choice-listen" data-ie-listen="platform"><i class="bi bi-play-fill"></i><span>Écouter</span></button></span>
            </label>
            @if($ieCustomAllowed)
                <label class="choice">
                    <input type="radio" name="invitation_experience[music]" value="custom" @checked($ieMusic === 'custom')>
                    <span class="choice-body"><i class="bi bi-vinyl"></i><strong>Musique de la structure</strong><small>{{ $ieOrg['custom_music_title'] ?: 'Votre morceau' }}</small><button type="button" class="choice-listen" data-ie-listen="custom"><i class="bi bi-play-fill"></i><span>Écouter</span></button></span>
                </label>
            @endif
            <label @class(['choice', 'is-locked' => !$iePaid]) @if(!$iePaid) title="{{ $iePaidReason }}" @endif>
                <input type="radio" name="invitation_experience[music]" value="event" @checked($ieMusic === 'event') @disabled(!$iePaid) data-ie-music-radio>
                <span class="choice-body">
                    <i class="bi {{ $iePaid ? 'bi-upload' : 'bi-lock' }}"></i><strong>Musique de l’événement</strong>
                    <small data-ie-music-name>{{ $iePaid ? ($ieChoice['music_title'] ?: 'Importez votre morceau') : 'Forfait payant requis' }}</small>
                    @if($iePaid)<button type="button" class="choice-listen" data-ie-listen="event" @if(!$ieEventMusicUrl) hidden @endif><i class="bi bi-play-fill"></i><span>Écouter</span></button>@endif
                </span>
            </label>
            <label class="choice">
                <input type="radio" name="invitation_experience[music]" value="none" @checked($ieMusic === 'none')>
                <span class="choice-body"><i class="bi bi-volume-mute"></i><strong>Sans musique</strong><small>Animation silencieuse</small></span>
            </label>
        </div>
        @if($iePaid)
            <div class="ie-upload" data-ie-music-panel @if($ieMusic !== 'event') hidden @endif>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="invitation_music">{{ $ieEventMusicUrl ? 'Remplacer le morceau' : 'Fichier audio' }}</label>
                        <input type="file" class="form-control @error('invitation_music') is-invalid @enderror" id="invitation_music" name="invitation_music" accept="audio/mpeg,audio/mp4,audio/x-m4a,audio/aac,audio/ogg,.mp3,.m4a,.ogg" data-ie-music-input>
                        @error('invitation_music')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">MP3, M4A ou OGG · 8 Mo max · joué en boucle pendant l’animation.</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="invitation_music_title">Titre affiché</label>
                        <input class="form-control" id="invitation_music_title" name="invitation_experience[music_title]" value="{{ old('invitation_experience.music_title', $ieChoice['music_title']) }}" maxlength="120" placeholder="Ex. Valse d’ouverture">
                    </div>
                    <div class="col-12">
                        <label class="form-check small m-0"><input class="form-check-input @error('invitation_music_rights') is-invalid @enderror" type="checkbox" name="invitation_music_rights" value="1" @checked(old('invitation_music_rights'))> Je certifie disposer des droits de diffusion de ce morceau (libre de droits ou licence acquise).</label>
                        @error('invitation_music_rights')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        @endif
        @error('invitation_experience.music')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        @if(auth()->user()->isSuperAdmin())
            <small class="form-text"><a href="{{ route('saas.branding') }}#experience" target="_blank" rel="noopener">Gérer l’expérience d’invitation de la structure <i class="bi bi-box-arrow-up-right"></i></a></small>
        @endif
    </div>

    @once
        @push('styles')
        <style>
            .choice.is-locked { cursor: not-allowed; opacity: .55; }
            .choice-preview, .choice-listen { align-items: center; align-self: flex-start; background: var(--app-gold-soft); border: 0; border-radius: 980px; color: var(--app-blue); display: inline-flex; font-size: .76rem; font-weight: 500; gap: 5px; margin-top: 10px; padding: 4px 11px; position: relative; z-index: 2; }
            .choice-preview:hover, .choice-listen:hover { background: rgba(0, 113, 227, .18); }
            .choice-listen.is-playing { background: var(--app-gold); color: #fff; }
            .choice-preview[hidden], .choice-listen[hidden] { display: none; }
            .ie-upload { background: var(--app-soft); border-radius: 14px; margin-top: 12px; padding: 14px 16px; }
            .ie-upload[hidden] { display: none; }
            .ie-preview-stage { background: #0d0c0a; height: min(620px, 78vh); position: relative; }
            .ie-preview-slot { inset: 0; position: absolute; }
            .ie-preview-video { background: #000; height: 100%; object-fit: contain; width: 100%; }
            .ie-preview-foot { align-items: center; border-top: 1px solid var(--app-line); display: flex; gap: 10px; justify-content: space-between; padding: 10px 14px; }
            #ieEventPreview .modal-dialog { max-width: 760px; }
        </style>
        @endpush

        {{-- Fenêtre d'aperçu placée hors du formulaire, en fin de page --}}
        @push('scripts')
        <div class="modal fade" id="ieEventPreview" tabindex="-1" aria-label="Aperçu de l’animation" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content overflow-hidden">
                    <div class="ie-preview-stage">
                        @foreach($ieTemplates as $key => $tpl)
                            <div class="ie-preview-slot" data-ie-preview-slot="{{ $key }}" hidden>
                                <x-invitation.envelope :preview="true" :experience="\App\Support\InvitationExperience::preview($key, $ieOrganization, $iePlatformMusic)" :title="$iePreviewTitle" date="Date de votre événement" place="Lieu de votre événement" guest="Nom de l’invité" />
                            </div>
                        @endforeach
                        <div class="ie-preview-slot" data-ie-preview-slot="video" hidden>
                            <video class="ie-preview-video" controls playsinline data-ie-preview-video @if($ieVideoUrl) src="{{ $ieVideoUrl }}" @endif></video>
                        </div>
                    </div>
                    <div class="ie-preview-foot">
                        <small class="text-muted" data-ie-preview-caption></small>
                        <div class="d-flex gap-2">
                            <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" data-ie-preview-replay><i class="bi bi-arrow-counterclockwise"></i>Rejouer</button>
                            <button type="button" class="ui-btn ui-btn-primary ui-btn-sm" data-bs-dismiss="modal">Fermer</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
            (() => {
                const modalEl = document.getElementById('ieEventPreview');
                if (!modalEl || !window.bootstrap) return;
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                const musics = @json($ieMusicOptions);
                const names = Object.assign(@json(collect($ieTemplates)->map(fn ($t) => $t['name'])), { video: 'Ma vidéo' });
                const previewVideo = modalEl.querySelector('[data-ie-preview-video]');
                let current = null;

                /* ---- Écoute des musiques ---- */
                let listening = null; // { key, player, button }
                const stopListening = () => {
                    if (!listening) return;
                    listening.player?.pause();
                    listening.button.classList.remove('is-playing');
                    listening.button.querySelector('i').className = 'bi bi-play-fill';
                    listening.button.querySelector('span').textContent = 'Écouter';
                    listening = null;
                };
                document.querySelectorAll('[data-ie-listen]').forEach((button) => button.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    const key = button.dataset.ieListen;
                    if (listening?.key === key) { stopListening(); return; }
                    stopListening();
                    const player = window.InvitationExperience?.createPlayer(musics[key]);
                    if (!player) return;
                    player.play();
                    listening = { key, player, button };
                    button.classList.add('is-playing');
                    button.querySelector('i').className = 'bi bi-pause-fill';
                    button.querySelector('span').textContent = 'Pause';
                }));

                /* ---- Fichiers importés : aperçu immédiat avant l'enregistrement ---- */
                const videoInput = document.querySelector('[data-ie-video-input]');
                videoInput?.addEventListener('change', () => {
                    const file = videoInput.files[0];
                    if (!file) return;
                    previewVideo.src = URL.createObjectURL(file);
                    document.querySelector('[data-ie-video-name]').textContent = file.name;
                    document.querySelector('[data-ie-preview="video"]')?.removeAttribute('hidden');
                    document.querySelector('[data-ie-video-radio]').checked = true;
                });
                const musicInput = document.querySelector('[data-ie-music-input]');
                musicInput?.addEventListener('change', () => {
                    const file = musicInput.files[0];
                    if (!file) return;
                    stopListening();
                    musics.event = { type: 'file', url: URL.createObjectURL(file), title: file.name };
                    document.querySelector('[data-ie-music-name]').textContent = file.name;
                    document.querySelector('[data-ie-listen="event"]')?.removeAttribute('hidden');
                    document.querySelector('[data-ie-music-radio]').checked = true;
                    const title = document.getElementById('invitation_music_title');
                    if (title && !title.value) title.value = file.name.replace(/\.[^.]+$/, '');
                });
                // Les zones d'import s'affichent avec le choix correspondant.
                const syncPanels = () => {
                    const tpl = document.querySelector('input[name="invitation_experience[template]"]:checked')?.value;
                    const mus = document.querySelector('input[name="invitation_experience[music]"]:checked')?.value;
                    document.querySelector('[data-ie-video-panel]')?.toggleAttribute('hidden', tpl !== 'video');
                    document.querySelector('[data-ie-music-panel]')?.toggleAttribute('hidden', mus !== 'event');
                };
                document.querySelectorAll('input[name="invitation_experience[template]"], input[name="invitation_experience[music]"]').forEach((input) => input.addEventListener('change', syncPanels));

                /* ---- Aperçu des animations ---- */
                const show = (template) => {
                    stopListening();
                    const musicChoice = document.querySelector('input[name="invitation_experience[music]"]:checked')?.value || 'inherit';
                    const music = musics[musicChoice] ?? null;
                    current = null;
                    modalEl.querySelectorAll('[data-ie-preview-slot]').forEach((slot) => {
                        const on = slot.dataset.iePreviewSlot === template;
                        slot.hidden = !on;
                        const ie = slot.querySelector('[data-ie]');
                        if (!ie) return;
                        if (on) { ie.dataset.ieMusic = JSON.stringify(music); current = ie; }
                        ie.reset?.();
                    });
                    if (template === 'video') { previewVideo.currentTime = 0; previewVideo.play().catch(() => {}); } else previewVideo.pause();
                    modalEl.querySelector('[data-ie-preview-caption]').textContent = (names[template] || '') + (template === 'video' ? '' : (music ? ' · ' + (music.title || 'avec musique') : ' · sans musique'));
                    modal.show();
                };

                document.querySelectorAll('[data-ie-preview]').forEach((button) => button.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    show(button.dataset.iePreview);
                }));
                modalEl.querySelector('[data-ie-preview-replay]').addEventListener('click', () => {
                    if (current) current.reset?.(); else { previewVideo.currentTime = 0; previewVideo.play().catch(() => {}); }
                });
                modalEl.addEventListener('hidden.bs.modal', () => {
                    previewVideo.pause();
                    modalEl.querySelectorAll('[data-ie]').forEach((ie) => ie.reset?.());
                });
            })();
        </script>
        @endpush
    @endonce
@endif
