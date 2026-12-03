@extends('layouts.app')

@section('title', 'Emails et SMS')

@php
    $meta = [
        'mail' => ['title' => 'Emails', 'text' => 'Invitations, codes de vérification, cartes, relances et campagnes.', 'noun' => 'service', 'add' => 'Ajouter un service email', 'test' => 'Tester un email', 'testText' => 'Envoie un email par le compte choisi, sans bascule.', 'toLabel' => 'Adresse de réception', 'toType' => 'email', 'toDefault' => auth()->user()->email, 'icon' => 'bi-send'],
        'sms' => ['title' => 'SMS', 'text' => 'Invitations, relances, remerciements et accès des scanners. Les crédits sont décomptés par structure.', 'noun' => 'agrégateur', 'add' => 'Ajouter un agrégateur SMS', 'test' => 'Tester un SMS', 'testText' => 'Envoie un vrai SMS (facturé par l’agrégateur) par le compte choisi.', 'toLabel' => 'Numéro de réception', 'toType' => 'tel', 'toDefault' => '', 'icon' => 'bi-chat-dots'],
    ];
    $openAccount = request('ouvrir');
@endphp

@push('styles')
<style>
    .delivery-page { display: grid; gap: 22px; margin: 0 auto; max-width: 880px; }
    .svc + .svc { border-top: 1px solid var(--app-line); }
    .svc-row { align-items: center; display: grid; gap: 14px; grid-template-columns: auto minmax(0, 1fr) auto; padding: 16px 24px; }
    .svc-icon { align-items: center; background: var(--app-soft); border-radius: 12px; color: var(--app-gold); display: flex; font-size: 1.15rem; height: 42px; justify-content: center; width: 42px; }
    .svc-name { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; }
    .svc-name strong { color: var(--app-ink); font-size: .95rem; font-weight: 600; }
    .svc-text { color: var(--app-muted); font-size: .8rem; margin-top: 2px; }
    .svc-controls { align-items: center; display: flex; gap: 4px; }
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
    .option-row { align-items: center; border-top: 1px solid var(--app-line); cursor: pointer; display: flex; gap: 14px; justify-content: space-between; margin: 0; padding: 16px 24px; }
    .option-row strong { color: var(--app-ink); display: block; font-size: .9rem; font-weight: 500; }
    .option-row small { color: var(--app-muted); display: block; font-size: .8rem; margin-top: 2px; }
    .option-row .form-check-input { float: none; margin: 0; }
    .card-foot { align-items: center; border-top: 1px solid var(--app-line); display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; padding: 16px 24px; }
    .test-form { align-items: flex-end; display: grid; gap: 10px; grid-template-columns: 220px minmax(0, 1fr) auto; }
    .channel-off .svc, .channel-off [data-fallback] { opacity: .45; }
    .test-report { border-radius: 14px; display: flex; gap: 12px; margin: 0 24px 22px; padding: 14px 16px; }
    .test-report > i { font-size: 1.2rem; line-height: 1.3; }
    .test-report strong { color: var(--app-ink); display: block; font-size: .9rem; font-weight: 600; }
    .test-report span { color: var(--app-text); display: block; font-size: .85rem; margin-top: 3px; }
    .test-report code { background: rgba(0, 0, 0, .05); border-radius: 8px; color: var(--app-muted); display: block; font-size: .76rem; margin-top: 8px; padding: 8px 10px; white-space: pre-wrap; word-break: break-word; }
    .test-report.is-ok { background: rgba(52, 199, 89, .12); }
    .test-report.is-ok > i { color: var(--app-green); }
    .test-report.is-error { background: rgba(255, 59, 48, .08); }
    .test-report.is-error > i { color: var(--app-red); }
    .driver-list { display: grid; gap: 8px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .driver { cursor: pointer; margin: 0; position: relative; }
    .driver input { opacity: 0; pointer-events: none; position: absolute; }
    .driver-body { align-items: flex-start; background: var(--app-soft); border: 1px solid transparent; border-radius: 14px; display: flex; gap: 10px; height: 100%; padding: 12px 14px; transition: border-color .15s, background .15s; }
    .driver-body i { color: var(--app-gold); font-size: 1.1rem; margin-top: 1px; }
    .driver-body strong { color: var(--app-ink); display: block; font-size: .88rem; font-weight: 600; }
    .driver-body small { color: var(--app-muted); display: block; font-size: .76rem; line-height: 1.4; }
    .driver input:checked + .driver-body { background: #fff; border-color: var(--app-gold); box-shadow: 0 0 0 1px var(--app-gold); }
    @media (max-width: 767.98px) {
        .svc-row { grid-template-columns: auto minmax(0, 1fr); }
        .svc-controls { flex-wrap: wrap; grid-column: 1 / -1; justify-content: flex-end; }
        .test-form, .driver-list { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')
<div class="delivery-page">
    <x-app.page-header title="Emails et SMS" subtitle="Ajoutez vos fournisseurs d’envoi, choisissez ceux qui sont actifs et celui qui envoie en priorité." />

    @foreach($channels as $channel => $data)
        @php
            $m = $meta[$channel];
            $s = $data['settings'];
            $isOld = old('_form') === $channel;
            $primary = $isOld ? old('primary', $s['primary']) : $s['primary'];
            $active = $channel === 'mail' ? true : ($isOld ? (bool) old('active') : $s['active']);
            $fallback = $isOld ? (bool) old('fallback') : $s['fallback'];
        @endphp

        <form method="POST" action="{{ route('platform.mail-settings.update', $channel) }}" @class(['ui-card', 'channel-off' => !$active]) data-channel-card novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="{{ $channel }}">
            <div class="ui-card-head has-border">
                <div><h2>{{ $m['title'] }}</h2><p>{{ $m['text'] }}</p></div>
                <div class="d-flex align-items-center gap-2">
                    @if($channel === 'sms')
                        <label class="form-check form-switch svc-switch m-0" title="SMS activés sur la plateforme">
                            <input type="hidden" name="active" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="active" value="1" data-channel-active @checked($active)>
                            <small>SMS activés</small>
                        </label>
                    @endif
                    <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" data-bs-toggle="modal" data-bs-target="#add-{{ $channel }}"><i class="bi bi-plus-lg"></i>Ajouter</button>
                </div>
            </div>

            @forelse($s['accounts'] as $account)
                @php
                    $id = $account['id'];
                    $provider = $data['providers'][$account['driver']];
                    $prefix = "accounts.$id";
                    $hasError = $errors->has("$prefix.*");
                    $value = fn (string $f) => $isOld ? old("$prefix.config.$f", $account['config'][$f] ?? null) : ($account['config'][$f] ?? null);
                    $enabled = $isOld ? ((bool) old("$prefix.enabled") || $primary === $id) : $account['enabled'];
                    $open = $hasError || $openAccount === $id;
                @endphp
                <div class="svc" id="compte-{{ $id }}" data-svc>
                    <div class="svc-row">
                        <span class="svc-icon"><i class="bi {{ $provider['icon'] }}"></i></span>
                        <div style="min-width: 0">
                            <div class="svc-name">
                                <strong>{{ $account['name'] }}</strong>
                                @if($data['configured'][$id])<span class="ui-pill success dot">Configuré</span>@else<span class="ui-pill warning dot">À configurer</span>@endif
                            </div>
                            <div class="svc-text">{{ $account['name'] === $provider['label'] ? $provider['text'] : $provider['label'] }}</div>
                        </div>
                        <div class="svc-controls">
                            <label class="svc-primary" title="Compte qui envoie en priorité"><input type="radio" name="primary" value="{{ $id }}" data-primary @checked($primary === $id)><span></span></label>
                            <label class="form-check form-switch svc-switch" title="Compte actif">
                                <input type="hidden" name="accounts[{{ $id }}][enabled]" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" name="accounts[{{ $id }}][enabled]" value="1" data-enabled @checked($enabled)>
                                <small>Actif</small>
                            </label>
                            <button type="button" class="ui-icon-btn" data-toggle-config aria-expanded="{{ $open ? 'true' : 'false' }}" title="Configurer" aria-label="Configurer {{ $account['name'] }}"><i class="bi bi-sliders"></i></button>
                            <button type="submit" form="delete-{{ $channel }}-{{ $id }}" class="ui-icon-btn danger" title="Supprimer" aria-label="Supprimer {{ $account['name'] }}" @disabled($s['primary'] === $id)><i class="bi bi-trash3"></i></button>
                        </div>
                    </div>

                    <div class="svc-config" data-config @unless($open) hidden @endunless>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="{{ $id }}_name">Nom du compte</label>
                                <input class="form-control @error("$prefix.name") is-invalid @enderror" id="{{ $id }}_name" name="accounts[{{ $id }}][name]" value="{{ $isOld ? old("$prefix.name", $account['name']) : $account['name'] }}" maxlength="60">
                            </div>
                            @foreach($provider['fields'] as $f => [$label, $type, $options])
                                @php
                                    $name = "accounts[$id][config][$f]";
                                    $errKey = "$prefix.config.$f";
                                    $inputId = $id . '_' . $f;
                                    $hint = \App\Support\DeliverySettings::envHint($account, $options, $type);
                                    $placeholder = $hint ?? ($options['placeholder'] ?? ($options['default'] ?? ''));
                                    $wide = in_array($type, ['url', 'textarea'], true);
                                @endphp
                                <div class="{{ $wide ? 'col-12' : 'col-md-6' }}">
                                    <label class="form-label" for="{{ $inputId }}">{{ $label }}@if(!empty($options['required']))<span class="text-muted fw-normal"> *</span>@endif</label>
                                    @if($type === 'secret')
                                        @php $saved = !empty($account['config'][$f]); @endphp
                                        <input type="password" class="form-control @error($errKey) is-invalid @enderror" id="{{ $inputId }}" name="{{ $name }}" placeholder="{{ $saved ? '•••••••• (enregistré)' : $placeholder }}" autocomplete="new-password">
                                        @if($saved)
                                            <label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="accounts[{{ $id }}][config][remove_{{ $f }}]" value="1"> Supprimer la valeur enregistrée</label>
                                        @endif
                                    @elseif($type === 'select')
                                        @php $current = (string) ($value($f) ?? ($options['default'] ?? '')); @endphp
                                        <select class="form-select @error($errKey) is-invalid @enderror" id="{{ $inputId }}" name="{{ $name }}">
                                            @foreach($options['choices'] as $choice => $choiceLabel)<option value="{{ $choice }}" @selected($current === (string) $choice)>{{ $choiceLabel }}</option>@endforeach
                                        </select>
                                    @elseif($type === 'textarea')
                                        <textarea class="form-control font-monospace small @error($errKey) is-invalid @enderror" id="{{ $inputId }}" name="{{ $name }}" rows="3" placeholder="{{ $placeholder }}">{{ $value($f) ?? ($options['default'] ?? '') }}</textarea>
                                    @else
                                        <input type="{{ ['email' => 'email', 'url' => 'url', 'number' => 'number'][$type] ?? 'text' }}" class="form-control @error($errKey) is-invalid @enderror" id="{{ $inputId }}" name="{{ $name }}" value="{{ $value($f) }}" placeholder="{{ $placeholder }}" autocomplete="off" @isset($options['max']) maxlength="{{ $options['max'] }}" @endisset>
                                    @endif
                                    @error($errKey)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @isset($options['help'])<div class="form-text">{{ $options['help'] }}</div>@endisset
                                </div>
                            @endforeach
                        </div>
                        @if(!empty($account['env']))<p class="form-text mb-0 mt-3">Un champ vide reprend la valeur du fichier .env du serveur.</p>@endif
                    </div>
                </div>
            @empty
                <div class="ui-empty"><i class="bi {{ $m['icon'] }}"></i><strong>Aucun {{ $m['noun'] }}</strong>Ajoutez un fournisseur pour activer les envois.</div>
            @endforelse

            @if(count($s['accounts']) > 1)
                <label class="option-row" data-fallback>
                    <span><strong>Basculer automatiquement en cas d’échec</strong><small>Si le compte principal échoue, l’envoi repart par les autres comptes actifs, dans l’ordre de la liste.</small></span>
                    <span class="form-check form-switch m-0"><input type="hidden" name="fallback" value="0"><input class="form-check-input" type="checkbox" role="switch" name="fallback" value="1" @checked($fallback)></span>
                </label>
            @endif

            @if($s['accounts'])
                <div class="card-foot">
                    <span class="text-muted small">{{ $channel === 'sms' ? 'SMS désactivés : aucun SMS ne part et les crédits des structures ne sont pas consommés.' : 'Le compte principal est toujours actif.' }}</span>
                    <button type="submit" class="ui-btn ui-btn-primary">Enregistrer</button>
                </div>
            @endif
        </form>

        @foreach($s['accounts'] as $account)
            <form method="POST" action="{{ route('platform.mail-settings.accounts.destroy', [$channel, $account['id']]) }}" id="delete-{{ $channel }}-{{ $account['id'] }}" class="d-none" data-confirm-title="Supprimer « {{ $account['name'] }} » ?" data-confirm="Sa configuration sera effacée." data-confirm-button="Supprimer">@csrf @method('DELETE')</form>
        @endforeach

        @if($s['accounts'])
            @php $testOld = old('test_channel') === $channel; @endphp
            <section class="ui-card">
                <div class="ui-card-head"><div><h2>{{ $m['test'] }}</h2><p>{{ $m['testText'] }}</p></div></div>
                <form method="POST" action="{{ route('platform.mail-settings.test', $channel) }}" class="ui-card-body pt-0 test-form" novalidate>
                    @csrf
                    <input type="hidden" name="test_channel" value="{{ $channel }}">
                    <div>
                        <label class="form-label" for="test_account_{{ $channel }}">Compte</label>
                        <select class="form-select" id="test_account_{{ $channel }}" name="test_account">
                            @foreach($s['accounts'] as $account)<option value="{{ $account['id'] }}" @selected(($testOld ? old('test_account') : $s['primary']) === $account['id'])>{{ $account['name'] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="test_to_{{ $channel }}">{{ $m['toLabel'] }}</label>
                        <input type="{{ $m['toType'] }}" class="form-control @if($testOld) @error('test_to') is-invalid @enderror @endif" id="test_to_{{ $channel }}" name="test_to" value="{{ $testOld ? old('test_to') : $m['toDefault'] }}" @if($channel === 'sms') inputmode="tel" placeholder="07 00 00 00 00" @endif required>
                        @if($testOld) @error('test_to')<div class="invalid-feedback">{{ $message }}</div>@enderror @endif
                    </div>
                    <button type="submit" class="ui-btn ui-btn-ghost"><i class="bi {{ $m['icon'] }}"></i>Envoyer</button>
                </form>
                @php $report = session('delivery_test'); @endphp
                @if($report && $report['channel'] === $channel)
                    <div class="test-report {{ $report['success'] ? 'is-ok' : 'is-error' }}" role="status">
                        <i class="bi {{ $report['success'] ? 'bi-check-circle-fill' : 'bi-exclamation-octagon-fill' }}"></i>
                        <div>
                            @if($report['success'])
                                <strong>{{ $channel === 'mail' ? 'Email' : 'SMS' }} de test envoyé via {{ $report['account'] }}</strong>
                                <span>Destinataire : {{ $report['to'] }}. {{ $channel === 'mail' ? 'Vérifiez qu’il est bien arrivé en boîte de réception (et pas en spam).' : 'Vérifiez sa réception sur le téléphone.' }}</span>
                            @else
                                <strong>Échec via {{ $report['account'] }} : {{ $report['cause'] }}</strong>
                                @if($report['hint'])<span>{{ $report['hint'] }}</span>@endif
                                @if($report['detail'])<code>{{ $report['detail'] }}</code>@endif
                            @endif
                        </div>
                    </div>
                @endif
            </section>
        @endif

        <div class="modal fade" id="add-{{ $channel }}" tabindex="-1" aria-labelledby="add-{{ $channel }}-label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <form method="POST" action="{{ route('platform.mail-settings.accounts.store', $channel) }}">
                        @csrf
                        <div class="ui-card-head has-border">
                            <div><h2 id="add-{{ $channel }}-label">{{ $m['add'] }}</h2><p>Vous pourrez ajouter plusieurs comptes du même fournisseur.</p></div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="ui-card-body">
                            <div class="driver-list" role="radiogroup">
                                @foreach($data['providers'] as $driver => $provider)
                                    <label class="driver">
                                        <input type="radio" name="driver" value="{{ $driver }}" @checked($loop->first) required>
                                        <span class="driver-body"><i class="bi {{ $provider['icon'] }}"></i><span><strong>{{ $provider['label'] }}</strong><small>{{ $provider['text'] }}</small></span></span>
                                    </label>
                                @endforeach
                            </div>
                            <label class="form-label mt-3" for="add-{{ $channel }}-name">Nom du compte <span class="text-muted fw-normal">(facultatif)</span></label>
                            <input class="form-control" id="add-{{ $channel }}-name" name="name" maxlength="60" placeholder="Ex. : {{ $channel === 'sms' ? 'Orange principal' : 'Brevo marketing' }}">
                            <div class="d-flex justify-content-end gap-2 mt-4">
                                <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                                <button type="submit" class="ui-btn ui-btn-primary">Ajouter</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
    // Ouvrir / fermer la configuration d'un compte.
    document.querySelectorAll('[data-toggle-config]').forEach((button) => button.addEventListener('click', () => {
        const panel = button.closest('[data-svc]').querySelector('[data-config]');
        panel.hidden = !panel.hidden;
        button.setAttribute('aria-expanded', String(!panel.hidden));
    }));

    document.querySelectorAll('[data-channel-card]').forEach((form) => {
        // Le compte principal est forcément actif.
        const sync = () => form.querySelectorAll('[data-svc]').forEach((svc) => {
            const primary = svc.querySelector('[data-primary]');
            const enabled = svc.querySelector('[data-enabled]');
            if (primary.checked) enabled.checked = true;
            enabled.disabled = primary.checked;
        });
        form.querySelectorAll('[data-primary]').forEach((input) => input.addEventListener('change', sync));
        // Un interrupteur désactivé n'est pas envoyé : on le réactive juste avant l'envoi.
        form.addEventListener('submit', () => form.querySelectorAll('[data-enabled]').forEach((input) => { input.disabled = false; }));
        sync();

        // Interrupteur général (SMS).
        const active = form.querySelector('[data-channel-active]');
        active?.addEventListener('change', () => form.classList.toggle('channel-off', !active.checked));
    });
</script>
@endpush
