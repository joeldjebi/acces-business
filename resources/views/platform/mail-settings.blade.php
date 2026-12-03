@extends('layouts.app')

@section('title', 'Emails et SMS')

@php
    // Deux formulaires sur la page : on ne reprend les anciennes valeurs que pour celui qui a été soumis.
    $emailOld = old('_form') === 'email';
    $smsOld = old('_form') === 'sms';
    $field = fn (string $key) => $emailOld ? old($key, $settings[$key]) : $settings[$key];

    $mailProvider = $emailOld ? old('provider', $settings['provider']) : $settings['provider'];
    $mailEnabled = fn (string $p) => $emailOld ? (bool) old("enabled.$p") || $mailProvider === $p : $settings['enabled'][$p];
    $mailFallback = $emailOld ? (bool) old('fallback') : $settings['fallback'];
    $mailReady = ['mailjet' => $mailjetConfigured, 'smtp' => (bool) ($settings['host'] ?: $envSmtp['host'])];
    $mailMeta = [
        'mailjet' => ['icon' => 'bi-cloud-arrow-up', 'text' => 'API Mailjet : bonne délivrabilité, suivi des envois.'],
        'smtp' => ['icon' => 'bi-hdd-network', 'text' => 'Votre serveur de messagerie (LWS, Gmail, Office 365…).'],
    ];
    $mailErrors = ['mailjet' => $errors->hasAny(['mailjet_public', 'mailjet_private', 'mailjet_from_email', 'mailjet_from_name']), 'smtp' => $errors->hasAny(['host', 'port', 'username', 'password', 'from_email'])];

    $smsProvider = $smsOld ? old('provider', $sms['provider']) : $sms['provider'];
    $smsActive = $smsOld ? (bool) old('active') : $sms['active'];
    $smsFallback = $smsOld ? (bool) old('fallback') : $sms['fallback'];
    $smsEnabled = fn (string $p) => $smsOld ? (bool) old("providers.$p.enabled") || $smsProvider === $p : $sms['providers'][$p]['enabled'];
    $smsValue = fn (string $p, string $f) => $smsOld ? old("providers.$p.$f", $sms['providers'][$p][$f]) : $sms['providers'][$p][$f];
    $smsMeta = ['mtarget' => ['icon' => 'bi-broadcast', 'text' => 'Agrégateur SMS prépayé, envoi international.']];
@endphp

@push('styles')
<style>
    .delivery-page { display: grid; gap: 22px; margin: 0 auto; max-width: 860px; }
    .svc + .svc { border-top: 1px solid var(--app-line); }
    .svc-row { align-items: center; display: grid; gap: 14px; grid-template-columns: auto minmax(0, 1fr) auto; padding: 16px 24px; }
    .svc-icon { align-items: center; background: var(--app-soft); border-radius: 12px; color: var(--app-gold); display: flex; font-size: 1.15rem; height: 42px; justify-content: center; width: 42px; }
    .svc-name { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; }
    .svc-name strong { color: var(--app-ink); font-size: .95rem; font-weight: 600; }
    .svc-text { color: var(--app-muted); font-size: .8rem; margin-top: 2px; }
    .svc-controls { align-items: center; display: flex; gap: 6px; }
    .svc-primary { cursor: pointer; margin: 0; }
    .svc-primary input { opacity: 0; pointer-events: none; position: absolute; }
    .svc-primary span { border-radius: 980px; color: var(--app-muted); display: inline-block; font-size: .78rem; font-weight: 500; padding: 5px 11px; transition: background .15s, color .15s; }
    .svc-primary span::before { content: "Définir principal"; }
    .svc-primary:hover span { background: var(--app-fill); color: var(--app-ink); }
    .svc-primary input:checked + span { background: var(--app-gold-soft); color: var(--app-blue); }
    .svc-primary input:checked + span::before { content: "Principal"; }
    .svc-primary input:focus-visible + span { box-shadow: 0 0 0 3px var(--app-gold-soft); }
    .svc-switch { align-items: center; display: flex; gap: 6px; margin: 0 4px 0 8px; padding: 0; }
    .svc-switch .form-check-input { float: none; margin: 0; }
    .svc-switch small { color: var(--app-muted); font-size: .76rem; }
    .svc-config { background: var(--app-soft); border-top: 1px solid var(--app-line); padding: 20px 24px 22px; }
    .svc-config .form-control, .svc-config .form-select { background-color: #fff; }
    .config-note { color: var(--app-muted); font-size: .8rem; margin: 0 0 14px; }
    .option-row { align-items: center; border-top: 1px solid var(--app-line); display: flex; gap: 14px; justify-content: space-between; padding: 16px 24px; }
    .option-row strong { color: var(--app-ink); display: block; font-size: .9rem; font-weight: 500; }
    .option-row small { color: var(--app-muted); display: block; font-size: .8rem; margin-top: 2px; }
    .option-row .form-check-input { float: none; margin: 0; }
    .card-foot { align-items: center; border-top: 1px solid var(--app-line); display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; padding: 16px 24px; }
    .test-form { align-items: flex-end; display: grid; gap: 10px; grid-template-columns: 180px minmax(0, 1fr) auto; }
    .sms-off .svc, .sms-off [data-sms-fallback] { opacity: .45; }
    @media (max-width: 767.98px) {
        .svc-row { grid-template-columns: auto minmax(0, 1fr); }
        .svc-controls { flex-wrap: wrap; grid-column: 1 / -1; justify-content: flex-end; }
        .test-form { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')
<div class="delivery-page">
    <x-app.page-header title="Emails et SMS" subtitle="Configurez les services d’envoi de la plateforme, choisissez ceux qui sont actifs et celui qui envoie en priorité." />

    {{-- ============ EMAILS ============ --}}
    <form method="POST" action="{{ route('platform.mail-settings.update') }}" class="ui-card" novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="_form" value="email">
        <div class="ui-card-head has-border">
            <div><h2>Emails</h2><p>Invitations, codes de vérification, cartes, relances et campagnes.</p></div>
        </div>

        @foreach(\App\Support\MailSettings::PROVIDERS as $p)
            <div class="svc" data-svc>
                <div class="svc-row">
                    <span class="svc-icon"><i class="bi {{ $mailMeta[$p]['icon'] }}"></i></span>
                    <div>
                        <div class="svc-name">
                            <strong>{{ \App\Support\MailSettings::LABELS[$p] }}</strong>
                            @if($mailReady[$p])<span class="ui-pill success dot">Configuré</span>@else<span class="ui-pill warning dot">À configurer</span>@endif
                        </div>
                        <div class="svc-text">{{ $mailMeta[$p]['text'] }}</div>
                    </div>
                    <div class="svc-controls">
                        <label class="svc-primary" title="Service qui envoie en priorité"><input type="radio" name="provider" value="{{ $p }}" data-primary @checked($mailProvider === $p)><span></span></label>
                        <label class="form-check form-switch svc-switch" title="Service actif">
                            <input type="hidden" name="enabled[{{ $p }}]" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="enabled[{{ $p }}]" value="1" data-enabled @checked($mailEnabled($p))>
                            <small>Actif</small>
                        </label>
                        <button type="button" class="ui-icon-btn" data-toggle-config aria-expanded="{{ $mailErrors[$p] ? 'true' : 'false' }}" title="Configurer" aria-label="Configurer {{ \App\Support\MailSettings::LABELS[$p] }}"><i class="bi bi-sliders"></i></button>
                    </div>
                </div>

                <div class="svc-config" data-config @unless($mailErrors[$p]) hidden @endunless>
                    @if($p === 'mailjet')
                        <p class="config-note">Un champ vide reprend la valeur du fichier .env du serveur{{ $envMailjet['api_key_public'] ? ' (clés présentes)' : ' (aucune clé)' }}.</p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="mailjet_public">Clé API publique</label>
                                <input class="form-control @error('mailjet_public') is-invalid @enderror" id="mailjet_public" name="mailjet_public" value="{{ $field('mailjet_public') }}" placeholder="{{ $envMailjet['api_key_public'] ? 'Clé du .env' : '' }}" autocomplete="off">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="mailjet_private">Clé API secrète</label>
                                <input type="password" class="form-control @error('mailjet_private') is-invalid @enderror" id="mailjet_private" name="mailjet_private" placeholder="{{ $settings['mailjet_has_private'] ? '•••••••• (enregistrée)' : ($envMailjet['has_private'] ? 'Clé du .env' : '') }}" autocomplete="new-password">
                                @if($settings['mailjet_has_private'])
                                    <label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="remove_mailjet_private" value="1"> Supprimer la clé enregistrée</label>
                                @endif
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="mailjet_from_email">Adresse d’expédition</label>
                                <input type="email" class="form-control @error('mailjet_from_email') is-invalid @enderror" id="mailjet_from_email" name="mailjet_from_email" value="{{ $field('mailjet_from_email') }}" placeholder="{{ $envMailjet['from_email'] }}">
                                @error('mailjet_from_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="mailjet_from_name">Nom d’expéditeur</label>
                                <input class="form-control" id="mailjet_from_name" name="mailjet_from_name" value="{{ $field('mailjet_from_name') }}" placeholder="{{ $envMailjet['from_name'] }}">
                            </div>
                        </div>
                    @else
                        <p class="config-note">Un champ vide reprend la valeur du fichier .env du serveur, si elle existe.</p>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="host">Serveur</label>
                                <input class="form-control @error('host') is-invalid @enderror" id="host" name="host" value="{{ $field('host') }}" placeholder="{{ $envSmtp['host'] ?: 'mail.exemple.com' }}">
                                @error('host')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="port">Port</label>
                                <input type="number" class="form-control @error('port') is-invalid @enderror" id="port" name="port" value="{{ $field('port') }}" placeholder="{{ $envSmtp['port'] ?: '465' }}">
                                @error('port')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="username">Identifiant</label>
                                <input class="form-control @error('username') is-invalid @enderror" id="username" name="username" value="{{ $field('username') }}" placeholder="{{ $envSmtp['username'] ?: 'no-reply@exemple.com' }}" autocomplete="off">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="password">Mot de passe</label>
                                <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" placeholder="{{ $settings['has_password'] ? '•••••••• (enregistré)' : '' }}" autocomplete="new-password">
                                @if($settings['has_password'])
                                    <label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="remove_password" value="1"> Supprimer le mot de passe enregistré</label>
                                @else
                                    <div class="form-text">Enregistré chiffré.</div>
                                @endif
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="encryption">Sécurité</label>
                                <select class="form-select" id="encryption" name="encryption">
                                    <option value="" @selected(!$field('encryption'))>Automatique (STARTTLS, port 587)</option>
                                    <option value="ssl" @selected($field('encryption') === 'ssl')>SSL (port 465)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="from_email">Adresse d’expédition</label>
                                <input type="email" class="form-control @error('from_email') is-invalid @enderror" id="from_email" name="from_email" value="{{ $field('from_email') }}" placeholder="{{ $envSmtp['from_email'] ?: 'no-reply@exemple.com' }}">
                                @error('from_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="from_name">Nom d’expéditeur</label>
                                <input class="form-control" id="from_name" name="from_name" value="{{ $field('from_name') }}" placeholder="{{ $envSmtp['from_name'] }}">
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        <label class="option-row m-0" for="mail_fallback">
            <span><strong>Basculer automatiquement en cas d’échec</strong><small>Si le service principal échoue, l’email part par l’autre service actif.</small></span>
            <span class="form-check form-switch m-0"><input type="hidden" name="fallback" value="0"><input class="form-check-input" type="checkbox" role="switch" id="mail_fallback" name="fallback" value="1" @checked($mailFallback)></span>
        </label>

        <div class="card-foot">
            <span class="text-muted small">Le service principal est toujours actif.</span>
            <button type="submit" class="ui-btn ui-btn-primary">Enregistrer</button>
        </div>
    </form>

    <section class="ui-card">
        <div class="ui-card-head"><div><h2>Tester l’envoi d’un email</h2><p>Teste un service précis avec les réglages enregistrés, sans bascule.</p></div></div>
        <form method="POST" action="{{ route('platform.mail-settings.test') }}" class="ui-card-body pt-0 test-form" novalidate>
            @csrf
            <div>
                <label class="form-label" for="test_provider">Service</label>
                <select class="form-select" id="test_provider" name="test_provider">
                    @foreach(\App\Support\MailSettings::LABELS as $p => $label)<option value="{{ $p }}" @selected(old('test_provider', $settings['provider']) === $p)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="test_email">Adresse de réception</label>
                <input type="email" class="form-control @error('test_email') is-invalid @enderror" id="test_email" name="test_email" value="{{ old('test_email', auth()->user()->email) }}" required>
                @error('test_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="ui-btn ui-btn-ghost"><i class="bi bi-send"></i>Envoyer</button>
        </form>
    </section>

    {{-- ============ SMS ============ --}}
    <form method="POST" action="{{ route('platform.mail-settings.sms.update') }}" @class(['ui-card', 'sms-off' => !$smsActive]) data-sms-card novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="_form" value="sms">
        <div class="ui-card-head has-border">
            <div><h2>SMS</h2><p>Invitations, relances, remerciements et accès des scanners. Les crédits sont décomptés par structure.</p></div>
            <label class="form-check form-switch svc-switch m-0" title="SMS activés sur la plateforme">
                <input type="hidden" name="active" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="active" value="1" data-sms-active @checked($smsActive)>
                <small>SMS activés</small>
            </label>
        </div>

        @foreach(\App\Support\SmsSettings::PROVIDERS as $p)
            @php $smsHasError = $errors->has("providers.$p.*"); @endphp
            <div class="svc" data-svc>
                <div class="svc-row">
                    <span class="svc-icon"><i class="bi {{ $smsMeta[$p]['icon'] ?? 'bi-chat-dots' }}"></i></span>
                    <div>
                        <div class="svc-name">
                            <strong>{{ $smsLabels[$p] }}</strong>
                            @if($smsConfigured[$p])<span class="ui-pill success dot">Configuré</span>@else<span class="ui-pill warning dot">À configurer</span>@endif
                        </div>
                        <div class="svc-text">{{ $smsMeta[$p]['text'] ?? '' }}</div>
                    </div>
                    <div class="svc-controls">
                        <label class="svc-primary" title="Agrégateur qui envoie en priorité"><input type="radio" name="provider" value="{{ $p }}" data-primary @checked($smsProvider === $p)><span></span></label>
                        <label class="form-check form-switch svc-switch" title="Agrégateur actif">
                            <input type="hidden" name="providers[{{ $p }}][enabled]" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="providers[{{ $p }}][enabled]" value="1" data-enabled @checked($smsEnabled($p))>
                            <small>Actif</small>
                        </label>
                        <button type="button" class="ui-icon-btn" data-toggle-config aria-expanded="{{ $smsHasError ? 'true' : 'false' }}" title="Configurer" aria-label="Configurer {{ $smsLabels[$p] }}"><i class="bi bi-sliders"></i></button>
                    </div>
                </div>

                <div class="svc-config" data-config @unless($smsHasError) hidden @endunless>
                    <p class="config-note">Un champ vide reprend la valeur du fichier .env du serveur, si elle existe.</p>
                    <div class="row g-3">
                        @foreach($smsFields[$p] as $f => [$label, $type])
                            @php $name = "providers[$p][$f]"; $errKey = "providers.$p.$f"; $envValue = $smsEnv[$p][$f] ?? null; @endphp
                            <div class="{{ $type === 'url' ? 'col-12' : 'col-md-6' }}">
                                <label class="form-label" for="sms_{{ $p }}_{{ $f }}">{{ $label }}</label>
                                @if($type === 'secret')
                                    <input type="password" class="form-control @error($errKey) is-invalid @enderror" id="sms_{{ $p }}_{{ $f }}" name="{{ $name }}" placeholder="{{ !empty($sms['providers'][$p]['has_' . $f]) ? '•••••••• (enregistré)' : ($envValue ? 'Valeur du .env' : '') }}" autocomplete="new-password">
                                    @if(!empty($sms['providers'][$p]['has_' . $f]))
                                        <label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="providers[{{ $p }}][remove_{{ $f }}]" value="1"> Supprimer la valeur enregistrée</label>
                                    @endif
                                @else
                                    <input type="{{ $type === 'url' ? 'url' : 'text' }}" class="form-control @error($errKey) is-invalid @enderror" id="sms_{{ $p }}_{{ $f }}" name="{{ $name }}" value="{{ $smsValue($p, $f) }}" placeholder="{{ $envValue }}" autocomplete="off" @if($f === 'sender') maxlength="11" @endif>
                                @endif
                                @error($errKey)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach

        <label class="option-row m-0" for="sms_fallback" data-sms-fallback>
            <span><strong>Basculer automatiquement en cas d’échec</strong><small>Si l’agrégateur principal échoue, le SMS part par un autre agrégateur actif.</small></span>
            <span class="form-check form-switch m-0"><input type="hidden" name="fallback" value="0"><input class="form-check-input" type="checkbox" role="switch" id="sms_fallback" name="fallback" value="1" @checked($smsFallback)></span>
        </label>

        <div class="card-foot">
            <span class="text-muted small">SMS désactivés : aucun SMS ne part, les crédits des structures ne sont pas consommés.</span>
            <button type="submit" class="ui-btn ui-btn-primary">Enregistrer</button>
        </div>
    </form>

    <section class="ui-card">
        <div class="ui-card-head"><div><h2>Tester l’envoi d’un SMS</h2><p>Envoie un vrai SMS (facturé par l’agrégateur) avec les réglages enregistrés.</p></div></div>
        <form method="POST" action="{{ route('platform.mail-settings.sms.test') }}" class="ui-card-body pt-0 test-form" novalidate>
            @csrf
            <div>
                <label class="form-label" for="test_sms_provider">Agrégateur</label>
                <select class="form-select" id="test_sms_provider" name="test_provider">
                    @foreach($smsLabels as $p => $label)<option value="{{ $p }}" @selected(old('test_provider', $sms['provider']) === $p)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="test_phone">Numéro de réception</label>
                <input type="tel" inputmode="tel" class="form-control @error('test_phone') is-invalid @enderror" id="test_phone" name="test_phone" value="{{ old('test_phone') }}" placeholder="07 00 00 00 00" required>
                @error('test_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="ui-btn ui-btn-ghost"><i class="bi bi-chat-dots"></i>Envoyer</button>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>
    // Ouvrir / fermer la configuration d'un service.
    document.querySelectorAll('[data-toggle-config]').forEach((button) => button.addEventListener('click', () => {
        const panel = button.closest('[data-svc]').querySelector('[data-config]');
        panel.hidden = !panel.hidden;
        button.setAttribute('aria-expanded', String(!panel.hidden));
    }));

    // Le service principal est forcément actif.
    document.querySelectorAll('form').forEach((form) => {
        const sync = () => form.querySelectorAll('[data-svc]').forEach((svc) => {
            const primary = svc.querySelector('[data-primary]');
            const enabled = svc.querySelector('[data-enabled]');
            if (!primary || !enabled) return;
            if (primary.checked) enabled.checked = true;
            enabled.disabled = primary.checked;
        });
        form.querySelectorAll('[data-primary]').forEach((input) => input.addEventListener('change', sync));
        // Un interrupteur désactivé n'est pas envoyé : on le réactive juste avant l'envoi.
        form.addEventListener('submit', () => form.querySelectorAll('[data-enabled]').forEach((input) => { input.disabled = false; }));
        sync();
    });

    // Interrupteur général des SMS.
    const smsActive = document.querySelector('[data-sms-active]');
    smsActive?.addEventListener('change', () => document.querySelector('[data-sms-card]').classList.toggle('sms-off', !smsActive.checked));
</script>
@endpush
