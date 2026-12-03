@extends('layouts.app')

@section('title', 'Invitations · ' . $event->titre)

@php
    $quota = $quota ?? \App\Support\SaasUsage::forOrganization($event->organization);
    $invitationLimit = $quota['limits']['invitations'] ?? null;
    $invitationsUsed = $quota['usage']['invitations'] ?? 0;
    $remainingInvitations = $invitationLimit === null ? null : max(0, (int) $invitationLimit - (int) $invitationsUsed);
    $canSendInvitations = $remainingInvitations === null || $remainingInvitations > 0;
    $quotaPct = $invitationLimit ? min(100, round($invitationsUsed / $invitationLimit * 100)) : 0;
    $places = \App\Support\EventCapacity::summary($event);
    $placesPct = $places['capacity'] ? min(100, round($places['occupied'] / $places['capacity'] * 100)) : 0;
    $isFull = $places['remaining'] === 0;
    // Nouvelles invitations possibles : le plus petit des deux plafonds (places de l'événement, quota du forfait)
    $canInviteNew = collect([$places['remaining'], $remainingInvitations])->filter(fn ($v) => $v !== null)->min();
    $statusFilters = ['' => 'Tous', 'envoye' => 'Envoyés', 'utilise' => 'Utilisés'];
    $hasFilters = collect(request()->only(['search', 'statut', 'date_from', 'date_to', 'sms']))->filter()->isNotEmpty();
    $smsLabels = ['sent' => ['SMS envoyé', 'success'], 'failed' => ['SMS en échec', 'danger'], 'no_credit' => ['SMS en attente de crédits', 'warning'], 'no_phone' => ['Sans numéro', '']];
    $oldChannel = old('channel', 'email');
    $approvals = collect([
        !empty($cardDesign['allow_organization_logo'])
            ? ['ok' => true, 'icon' => 'bi-check2-circle', 'text' => 'Logo de l’organisation autorisé']
            : (!empty($cardDesign['organization_logo_blocked'])
                ? ['ok' => false, 'icon' => 'bi-shield-lock', 'text' => 'Logo en attente d’autorisation plateforme']
                : ['ok' => false, 'icon' => 'bi-info-circle', 'text' => 'Aucun logo d’organisation disponible']),
        !empty($cardDesign['allow_organization_branding'])
            ? ['ok' => true, 'icon' => 'bi-palette', 'text' => 'Couleurs de l’organisation autorisées']
            : (!empty($cardDesign['organization_branding_blocked'])
                ? ['ok' => false, 'icon' => 'bi-shield-lock', 'text' => 'Couleurs en attente d’autorisation plateforme']
                : null),
    ])->filter();
@endphp

@push('styles')
<style>
    .invite-page { margin: 0 auto; max-width: 1320px; }
    .invite-page *, .invite-page *::before, .invite-page *::after { min-width: 0; }
    .invite-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr) 340px; }
    .side { display: grid; gap: 20px; position: sticky; top: 84px; }

    .status-tabs { background: rgba(0, 0, 0, .05); border-radius: 999px; display: inline-flex; gap: 2px; padding: 3px; }
    .status-tabs a { border-radius: 999px; color: var(--app-muted); font-size: .8rem; font-weight: 600; padding: 7px 13px; text-decoration: none; }
    .status-tabs a.is-active { background: var(--app-panel); box-shadow: 0 1px 2px rgba(0, 0, 0, .08), 0 4px 10px -4px rgba(0, 0, 0, .14); color: var(--app-ink); }

    /* Invitation card preview */
    .card-preview { border-radius: 22px; box-shadow: 0 30px 60px -30px rgba(0, 0, 0, .45); overflow: hidden; }
    .cp-cover { background: var(--preview-primary); color: #fff; padding: 20px; }
    .cp-brand { align-items: center; display: flex; font-size: .78rem; gap: 10px; justify-content: space-between; opacity: .92; }
    .cp-logo { align-items: center; background: #fff; border-radius: 10px; display: flex; height: 36px; justify-content: center; overflow: hidden; width: 64px; }
    .cp-logo img { max-height: 100%; max-width: 100%; object-fit: contain; padding: 5px; }
    .cp-kicker { color: var(--preview-accent); font-size: .64rem; font-weight: 700; margin-top: 18px; text-transform: none; }
    .cp-title { font-size: 1.2rem; font-weight: 700; letter-spacing: -.02em; line-height: 1.2; margin: 6px 0 0; }
    .cp-body { background: #fff; padding: 18px 20px; }
    .cp-rows { display: grid; gap: 10px; }
    .cp-rows span { color: var(--app-muted); display: block; font-size: .64rem; font-weight: 600; text-transform: none; }
    .cp-rows div { color: var(--app-ink); font-size: .84rem; font-weight: 500; }
    .cp-qr { align-items: center; border-top: 1px dashed var(--app-line); display: flex; gap: 14px; margin-top: 16px; padding-top: 16px; }
    .cp-qr-box { align-items: center; background: var(--app-soft); border-radius: 12px; color: var(--app-ink); display: flex; flex: 0 0 64px; font-size: 2rem; height: 64px; justify-content: center; }
    .cp-qr small { color: var(--app-muted); display: block; font-size: .7rem; }
    .cp-qr strong { color: var(--app-ink); font-size: .82rem; letter-spacing: .04em; }
    .cp-signature { align-items: center; border-top: 1px solid var(--app-line); color: var(--app-muted); display: flex; font-size: .76rem; gap: 10px; justify-content: space-between; margin-top: 14px; padding-top: 12px; }
    .cp-signature img { max-height: 32px; max-width: 100px; }
    .approval { align-items: center; display: flex; font-size: .82rem; gap: 10px; padding: 10px 0; }
    .approval + .approval { border-top: 1px solid var(--app-line); }
    .approval i { align-items: center; border-radius: 8px; display: flex; flex: 0 0 26px; height: 26px; justify-content: center; }
    .approval.ok i { background: rgba(52, 199, 89, .1); color: var(--app-green); }
    .approval.ko i { background: var(--app-gold-soft); color: var(--app-gold-deep); }
    .quota-big { align-items: baseline; display: flex; gap: 6px; }
    .quota-big strong { color: var(--app-ink); font-size: 1.6rem; font-weight: 700; letter-spacing: -.04em; }
    .quota-big span { color: var(--app-muted); font-size: .84rem; }

    /* Modal */
    .modal-head { align-items: flex-start; display: flex; gap: 16px; justify-content: space-between; padding: 22px 24px 6px; }
    .modal-head h2 { color: var(--app-ink); font-size: 1.2rem; font-weight: 700; letter-spacing: -.02em; margin: 0; }
    .modal-head p { color: var(--app-muted); font-size: .86rem; margin: 4px 0 0; }
    .modal-body-x { padding: 16px 24px 24px; }
    .method-toggle { background: rgba(0, 0, 0, .05); border-radius: 999px; display: grid; gap: 3px; grid-template-columns: 1fr 1fr; margin-bottom: 20px; padding: 4px; }
    .method-toggle .btn { border: 0; border-radius: 999px; color: var(--app-muted); font-size: .86rem; font-weight: 600; height: 38px; }
    .method-toggle .btn.active { background: var(--app-panel); box-shadow: 0 1px 2px rgba(0, 0, 0, .08), 0 4px 10px -4px rgba(0, 0, 0, .14); color: var(--app-ink); }
    .upload-section { background: var(--app-soft); border: 1.5px dashed rgba(0, 0, 0, .18); border-radius: 18px; cursor: pointer; padding: 28px 20px; text-align: center; transition: border-color .2s, background .2s; }
    .upload-section:hover, .upload-section.dragover { background: #fff; border-color: var(--app-gold); }
    .upload-section i { color: var(--app-gold); font-size: 1.8rem; }
    .upload-section strong { color: var(--app-ink); display: block; margin-top: 6px; }

    .links-table td:first-child { max-width: 300px; }
    @media (max-width: 1439.98px) { .links-table .col-fn { display: none; } }
    @media (max-width: 1099.98px) { .invite-grid { grid-template-columns: 1fr; } .side { position: static; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); } }
    @media (max-width: 767.98px) {
        .links-table thead { display: none; }
        .links-table tr { border-bottom: 1px solid var(--app-line); display: grid; gap: 6px; grid-template-columns: 1fr auto; padding: 14px 18px; }
        .links-table td { border: 0 !important; padding: 0 !important; }
        .links-table td.col-meta { grid-column: 1; }
        .links-table td.col-status { grid-column: 2; grid-row: 1; text-align: right; }
        .links-table td.col-hide { display: none; }
    }
    /* Canal d'envoi et éditeur SMS */
    .channel-seg { background: var(--app-fill); border-radius: 10px; display: grid; gap: 2px; grid-template-columns: repeat(3, 1fr); padding: 2px; }
    .channel-seg input { opacity: 0; pointer-events: none; position: absolute; }
    .channel-seg label { border-radius: 8px; color: var(--app-ink); cursor: pointer; font-size: .84rem; font-weight: 500; margin: 0; padding: 7px; text-align: center; }
    .channel-seg input:checked + label { background: #fff; box-shadow: 0 3px 8px rgba(0, 0, 0, .12), 0 3px 1px rgba(0, 0, 0, .04); }
    .channel-seg input:disabled + label { cursor: not-allowed; opacity: .4; }
    .sms-panel { background: var(--app-soft); border-radius: 14px; margin-top: 14px; padding: 14px 16px; }
    .sms-panel[hidden] { display: none; }
    .sms-head { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; margin-bottom: 8px; }
    .sms-vars { display: flex; flex-wrap: wrap; gap: 4px; margin: 8px 0; }
    .sms-vars button { background: #fff; border: 1px solid var(--app-line); border-radius: 980px; color: var(--app-blue); font-size: .72rem; padding: 2px 9px; }
    .sms-preview { background: #fff; border-radius: 18px 18px 18px 4px; box-shadow: 0 1px 2px rgba(0, 0, 0, .06); color: var(--app-ink); font-size: .86rem; line-height: 1.4; margin-top: 10px; padding: 10px 13px; white-space: pre-wrap; word-break: break-word; }
    .sms-count { font-size: .78rem; font-variant-numeric: tabular-nums; }
    .sms-count.is-over { color: var(--app-orange); }
    .bulk-bar { align-items: center; background: var(--app-gold-soft); border-radius: 12px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; margin: 0 24px 12px; padding: 8px 12px; }
    .bulk-bar[hidden] { display: none; }
    .links-table .col-check { width: 36px; }
</style>
@endpush

@section('content')
<div class="invite-page">
    <x-app.event-header :event="$event" active="send-link">
        <x-slot:actions>
            <button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#sendLinkModal">
                <i class="bi bi-send"></i>Nouvelle invitation
            </button>
        </x-slot:actions>
    </x-app.event-header>


    <div class="invite-grid">
        <section class="ui-card" style="overflow: hidden">
            <div class="ui-card-head">
                <div>
                    <h2>Historique des invitations</h2>
                    <p>{{ $links->total() }} lien(s) personnel(s) généré(s) pour cet événement.</p>
                </div>
                <nav class="status-tabs" aria-label="Filtrer par statut">
                    @foreach($statusFilters as $value => $label)
                        <a href="{{ route('events.send-link', array_merge([$event], array_filter(array_merge(request()->except(['statut', 'page', 'sms']), ['statut' => $value])))) }}" @class(['is-active' => !request('sms') && (string) request('statut', '') === (string) $value])>{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('events.send-link', [$event, 'sms' => 'missing']) }}" @class(['is-active' => request('sms') === 'missing'])>SMS non reçus</a>
                </nav>
            </div>
            <form method="GET" action="{{ route('events.send-link', $event) }}" class="ui-toolbar px-4 pb-3">
                @if(request('statut'))<input type="hidden" name="statut" value="{{ request('statut') }}">@endif
                <label class="ui-search mb-0">
                    <i class="bi bi-search"></i>
                    <input type="search" class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Rechercher un email" aria-label="Rechercher un email">
                </label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="{{ request('date_from') }}" aria-label="Envoyé à partir du">
                <input type="date" class="form-control" id="date_to" name="date_to" value="{{ request('date_to') }}" aria-label="Envoyé jusqu’au">
                <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm">Filtrer</button>
                @if($hasFilters)<a href="{{ route('events.send-link', $event) }}" class="ui-btn ui-btn-soft ui-btn-sm" title="Réinitialiser"><i class="bi bi-arrow-counterclockwise"></i></a>@endif
            </form>

            @if($links->count() > 0)
                {{-- Envoi groupé du SMS aux invités sélectionnés (ex. après une recharge de crédits) --}}
                <form method="POST" action="{{ route('events.send-link.sms', $event) }}" id="smsBulkForm" class="bulk-bar" hidden
                      data-confirm-title="Envoyer le SMS d’invitation ?" data-confirm="Chaque SMS envoyé consomme 1 crédit. Crédits disponibles : {{ $smsCredits }}." data-confirm-button="Envoyer" data-confirm-tone="primary">
                    @csrf
                    <span class="small"><strong data-bulk-count>0</strong> invité(s) sélectionné(s) · {{ number_format($smsCredits, 0, ',', ' ') }} crédit(s) SMS</span>
                    <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" @disabled($smsCredits < 1)><i class="bi bi-chat-dots"></i>{{ $smsCredits < 1 ? 'Crédits SMS épuisés' : 'Envoyer le SMS' }}</button>
                </form>
                <div class="table-responsive">
                    <table class="ui-table links-table">
                        <thead><tr><th class="col-check"><input type="checkbox" class="form-check-input" data-check-all aria-label="Tout sélectionner"></th><th>Invité</th><th class="col-fn">Fonction</th><th>Envoyé le</th><th>Statut</th><th class="text-end">Actions</th></tr></thead>
                        <tbody>
                            @foreach($links as $link)
                                @php $name = trim(($link->prenom ?? '') . ' ' . ($link->nom ?? '')); @endphp
                                <tr>
                                    <td class="col-check">@if($link->telephone)<input type="checkbox" class="form-check-input" name="link_ids[]" value="{{ $link->id }}" form="smsBulkForm" data-link-check aria-label="Sélectionner {{ $name ?: $link->email_destinataire }}">@endif</td>
                                    <td class="col-meta">
                                        <div class="ui-person">
                                            <span class="ui-avatar">{{ strtoupper(mb_substr($name ?: $link->email_destinataire, 0, 1)) }}</span>
                                            <div><strong>{{ $name ?: $link->email_destinataire }}</strong><small>{{ $link->email_destinataire }}{{ $link->telephone ? ' · ' . $link->telephone : '' }}</small></div>
                                        </div>
                                    </td>
                                    <td class="col-hide col-fn">{{ $link->fonction ?: '—' }}<span class="ui-sub">{{ $link->entreprise }}</span></td>
                                    <td class="col-hide">{{ optional($link->envoye_le)->format('d/m/Y') }}<span class="ui-sub">{{ optional($link->envoye_le)->format('H:i') }}</span></td>
                                    <td class="col-status">
                                        @if($link->est_utilise)
                                            <span class="ui-pill dot success" title="Utilisé le {{ $link->utilise_le?->format('d/m/Y H:i') }}">Utilisé</span>
                                            <span class="ui-sub mt-1">{{ $link->utilise_le?->format('d/m H:i') }}</span>
                                        @else
                                            <span class="ui-pill dot warning">Envoyé</span>
                                        @endif
                                        @if($link->sms_status)
                                            @php [$smsLabel, $smsTone] = $smsLabels[$link->sms_status] ?? [$link->sms_status, '']; @endphp
                                            <span class="ui-pill {{ $smsTone }} mt-1" @if($link->sms_sent_at) title="Envoyé le {{ $link->sms_sent_at->format('d/m/Y H:i') }}" @endif><i class="bi bi-chat-dots"></i>{{ $smsLabel }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ui-actions">
                                            <button type="button" class="ui-icon-btn" title="Copier le lien" data-copy="{{ $link->access_url }}"><i class="bi bi-copy"></i></button>
                                            <a href="{{ $link->access_url }}" target="_blank" rel="noopener" class="ui-icon-btn" title="Ouvrir le lien"><i class="bi bi-box-arrow-up-right"></i></a>
                                            <form method="POST" action="{{ route('events.send-link.destroy', [$event, $link]) }}" data-confirm-title="Supprimer cette invitation ?" data-confirm="Le lien d’accès envoyé à l’invité ne fonctionnera plus.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="ui-icon-btn danger" title="Supprimer l'invitation"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($links->hasPages())
                    <div class="ui-pager">{{ $links->links('pagination::bootstrap-5') }}</div>
                @endif
            @else
                <div class="ui-empty">
                    <i class="bi bi-envelope-paper"></i>
                    @if($hasFilters)
                        <strong>Aucun résultat</strong>Aucune invitation ne correspond à ces critères.
                    @else
                        <strong>Aucune invitation envoyée</strong>Invitez vos premiers convives par email ou en important un fichier CSV.
                        @if($canInviteNew !== 0)<div class="mt-3"><button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#sendLinkModal"><i class="bi bi-send"></i>Nouvelle invitation</button></div>@endif
                    @endif
                </div>
            @endif
        </section>

        <aside class="side">
            <section class="ui-card">
                <div class="ui-card-head"><div><h2>Places et quota</h2><p>{{ $canInviteNew === null ? 'Aucune limite pour les nouvelles invitations.' : ($canInviteNew > 0 ? number_format($canInviteNew, 0, ',', ' ') . ' nouvelle(s) invitation(s) possible(s).' : 'Plus aucune nouvelle invitation possible.') }}</p></div></div>
                <div class="ui-card-body pt-0 d-grid gap-3">
                    <div>
                        <div class="d-flex justify-content-between small mb-1"><strong>Places de l’événement</strong><span class="text-muted">{{ $places['capacity'] ? $places['occupied'] . ' / ' . $places['capacity'] : $places['occupied'] . ' · illimitées' }}</span></div>
                        @if($places['capacity'])
                            <div class="ui-meter" style="--accent: {{ $placesPct >= 90 ? 'var(--app-red)' : 'var(--app-gold)' }}"><span style="width: {{ $placesPct }}%"></span></div>
                            <div class="form-text">{{ $isFull ? 'Complet. Un invité qui répond « Absent » libère sa place.' : $places['remaining'] . ' place(s) disponible(s). Les absents libèrent leur place.' }}</div>
                        @else
                            <div class="form-text"><a href="{{ route('events.edit', $event) }}">Définir une capacité</a> pour limiter le nombre de places.</div>
                        @endif
                    </div>
                    <div>
                        <div class="d-flex justify-content-between small mb-1"><strong>Invitations du forfait</strong><span class="text-muted">{{ $invitationLimit === null ? 'illimitées' : number_format($invitationsUsed, 0, ',', ' ') . ' / ' . number_format((int) $invitationLimit, 0, ',', ' ') }}</span></div>
                        @if($invitationLimit !== null)
                            <div class="ui-meter" style="--accent: {{ $quotaPct >= 90 ? 'var(--app-red)' : 'var(--app-gold)' }}"><span style="width: {{ $quotaPct }}%"></span></div>
                            <div class="form-text">{{ $canSendInvitations ? number_format((int) $remainingInvitations, 0, ',', ' ') . ' restante(s), tous événements confondus.' : 'Limite atteinte.' }} @unless($canSendInvitations)<a href="{{ route('saas.plans') }}">Changer de forfait</a>@endunless</div>
                        @endif
                    </div>
                </div>
            </section>

            <section class="ui-card">
                <div class="ui-card-head"><div><h2>Carte d’invitation</h2><p>Envoyée après confirmation de présence.</p></div></div>
                <div class="ui-card-body pt-0">
                    <article class="card-preview" style="--preview-primary: {{ $cardDesign['primary_color'] ?? '#171713' }}; --preview-accent: {{ $cardDesign['accent_color'] ?? '#b98943' }};">
                        <div class="cp-cover">
                            <div class="cp-brand">
                                <span>{{ $cardDesign['brand_name'] ?? 'Accès Business' }}</span>
                                @if(!empty($cardDesign['organization_logo']))<span class="cp-logo"><img src="{{ $cardDesign['organization_logo'] }}" alt="{{ $cardDesign['brand_name'] ?? 'Logo organisation' }}"></span>@endif
                            </div>
                            <div class="cp-kicker">Invitation</div>
                            <h3 class="cp-title">{{ $event->titre }}</h3>
                        </div>
                        <div class="cp-body">
                            <div class="cp-rows">
                                <div><span>Invité</span>Exemple Invité · Fonction</div>
                                <div><span>Date & heure</span>{{ optional($event->date_debut)->format('d/m/Y') }} · {{ \Illuminate\Support\Str::substr($event->heure_debut, 0, 5) }}{{ $event->heure_fin ? ' – ' . \Illuminate\Support\Str::substr($event->heure_fin, 0, 5) : '' }}</div>
                                <div><span>Lieu</span>{{ $event->lieu ?: $event->ville ?: 'Lieu à confirmer' }}</div>
                            </div>
                            <div class="cp-qr">
                                <span class="cp-qr-box"><i class="bi bi-qr-code"></i></span>
                                <div><small>Code d’accès</small><strong>INVITATION-EXEMPLE</strong></div>
                            </div>
                            @if(!empty($cardDesign['signature_text']) || !empty($cardDesign['signature_logo']))
                                <div class="cp-signature">
                                    <span>{{ $cardDesign['signature_text'] }}</span>
                                    @if(!empty($cardDesign['signature_logo']))<img src="{{ $cardDesign['signature_logo'] }}" alt="Signature plateforme">@endif
                                </div>
                            @endif
                        </div>
                    </article>
                    <div class="mt-3">
                        @foreach($approvals as $approval)
                            <div @class(['approval', 'ok' => $approval['ok'], 'ko' => !$approval['ok']])><i class="bi {{ $approval['icon'] }}"></i>{{ $approval['text'] }}</div>
                        @endforeach
                    </div>
                    <p class="text-muted small mb-0 mt-2">La signature, le logo et les couleurs sont validés par l’administration de la plateforme.</p>
                </div>
            </section>
        </aside>
    </div>

    <div class="modal fade" id="sendLinkModal" tabindex="-1" aria-labelledby="sendLinkModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-head">
                    <div>
                        <h2 id="sendLinkModalLabel">Nouvelle invitation</h2>
                        <p>Envoyez un lien personnel à une adresse, ou importez une liste au format CSV.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body-x">
                    <form method="POST" action="{{ route('events.send-link.store', $event) }}" enctype="multipart/form-data" id="sendLinkForm">
                        @csrf

                        <div class="method-toggle">
                            <button type="button" class="btn active" id="btnManual" onclick="switchInputMethod('manual')"><i class="bi bi-person-plus me-1"></i>Un invité</button>
                            <button type="button" class="btn" id="btnCSV" onclick="switchInputMethod('csv')"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Import CSV</button>
                        </div>

                        <div id="manualInput" class="input-method">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" placeholder="invite@exemple.com">
                                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label for="nom" class="form-label">Nom</label>
                                    <input class="form-control" id="nom" name="nom" value="{{ old('nom') }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="prenom" class="form-label">Prénoms</label>
                                    <input class="form-control" id="prenom" name="prenom" value="{{ old('prenom') }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="telephone" class="form-label">Téléphone</label>
                                    <input class="form-control" id="telephone" name="telephone" value="{{ old('telephone') }}">
                                </div>
                                <div class="col-md-6">
                                    <label for="entreprise" class="form-label">Entreprise</label>
                                    <input class="form-control" id="entreprise" name="entreprise" value="{{ old('entreprise') }}">
                                </div>
                                <div class="col-12">
                                    <label for="fonction" class="form-label">Fonction</label>
                                    <input class="form-control" id="fonction" name="fonction" value="{{ old('fonction') }}">
                                </div>
                            </div>
                        </div>

                        <div id="csvInput" class="input-method" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label for="csv_file" class="form-label mb-0">Fichier CSV</label>
                                <a href="{{ route('events.download-csv-template') }}" class="small fw-semibold text-decoration-none"><i class="bi bi-download me-1"></i>Télécharger le modèle</a>
                            </div>
                            <div class="upload-section" id="uploadArea" onclick="document.getElementById('csv_file').click()">
                                <i class="bi bi-cloud-arrow-up"></i>
                                <strong>Déposez votre fichier ici ou cliquez pour parcourir</strong>
                                <p class="text-muted small mb-0 mt-1">Colonnes : email, nom, prenom, telephone, entreprise, fonction.</p>
                            </div>
                            <input type="file" class="form-control d-none @error('csv_file') is-invalid @enderror" id="csv_file" name="csv_file" accept=".csv,.txt" onchange="handleFileSelect(this)">
                            @error('csv_file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            <div id="fileInfo" class="mt-2" style="display: none;">
                                <div class="d-flex align-items-center justify-content-between rounded-3 border px-3 py-2">
                                    <span><i class="bi bi-file-earmark-check text-success me-2"></i><span id="fileName"></span></span>
                                    <button type="button" class="ui-icon-btn danger" onclick="clearFile()" aria-label="Retirer le fichier"><i class="bi bi-x-lg"></i></button>
                                </div>
                            </div>
                        </div>

                        <div class="mt-3">
                            <span class="form-label d-block">Envoyer par</span>
                            <div class="channel-seg" role="radiogroup" aria-label="Canal d’envoi">
                                <input type="radio" name="channel" id="ch-email" value="email" @checked($oldChannel === 'email')><label for="ch-email"><i class="bi bi-envelope me-1"></i>Email</label>
                                <input type="radio" name="channel" id="ch-sms" value="sms" @checked($oldChannel === 'sms') @disabled($smsCredits < 1)><label for="ch-sms"><i class="bi bi-chat-dots me-1"></i>SMS</label>
                                <input type="radio" name="channel" id="ch-both" value="both" @checked($oldChannel === 'both') @disabled($smsCredits < 1)><label for="ch-both">Email + SMS</label>
                            </div>
                            <div class="form-text">
                                {{ number_format($smsCredits, 0, ',', ' ') }} crédit(s) SMS disponible(s) · 1 SMS = 1 crédit.
                                @if($smsCredits < 1) <a href="{{ route('saas.communications') }}">Recharger pour envoyer par SMS</a>@endif
                            </div>
                        </div>

                        <div class="sms-panel" data-sms-panel @if(!in_array($oldChannel, ['sms', 'both'], true)) hidden @endif>
                            <div class="sms-head">
                                <label for="sms_template" class="form-label mb-0">Texte du SMS</label>
                                <span class="sms-count" data-sms-count></span>
                            </div>
                            <textarea class="form-control" id="sms_template" name="sms_template" rows="3" maxlength="480" data-sms-template>{{ old('sms_template', $smsTemplate) }}</textarea>
                            <div class="sms-vars" aria-label="Insérer une information">
                                @foreach(['prenom' => 'Prénom', 'evenement' => 'Événement', 'date' => 'Date', 'heure' => 'Heure', 'lieu' => 'Lieu', 'structure' => 'Structure', 'lien' => 'Lien'] as $var => $label)
                                    <button type="button" data-sms-var="{{ $var }}">+ {{ $label }}</button>
                                @endforeach
                            </div>
                            <div class="small text-muted">Aperçu pour un invité :</div>
                            <div class="sms-preview" data-sms-preview></div>
                            <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mt-2">
                                <label class="form-check small m-0"><input class="form-check-input" type="checkbox" name="save_sms_template" value="1"> Enregistrer ce texte pour mes prochains envois</label>
                                <button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-sms-reset>Revenir au modèle proposé</button>
                            </div>
                            <div class="form-text">Le SMS est limité à 159 caractères (1 crédit). Les caractères spéciaux sont adaptés automatiquement et le titre est raccourci si besoin ; le lien n’est jamais coupé.</div>
                        </div>

                        <div class="mt-3">
                            <label for="message" class="form-label">Message personnalisé <span class="text-muted fw-normal">(facultatif)</span></label>
                            <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="3" placeholder="Votre message sera ajouté dans l’email (pas dans le SMS).">{{ old('message') }}</textarea>
                            @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        @if($canInviteNew !== null)
                            <div @class(['alert mt-4 mb-0 small', 'alert-warning' => $canInviteNew === 0, 'alert-light border' => $canInviteNew > 0])>
                                @if($canInviteNew === 0)
                                    {{ $isFull ? 'L’événement est complet' : 'La limite d’invitations du forfait est atteinte' }} : seuls les renvois à des personnes déjà invitées sont possibles.
                                @else
                                    Vous pouvez encore inviter <strong>{{ number_format($canInviteNew, 0, ',', ' ') }}</strong> nouvelle(s) personne(s). Une personne déjà invitée reçoit à nouveau son lien, sans consommer de place.
                                @endif
                            </div>
                        @endif
                        <button type="submit" class="ui-btn ui-btn-primary w-100 mt-3">
                            <i class="bi bi-send"></i>Envoyer l’invitation
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    /* ---- Éditeur SMS : compteur, aperçu, variables, envoi partiel selon les crédits ---- */
    (() => {
        const form = document.getElementById('sendLinkForm');
        if (!form) return;
        const credits = {{ (int) $smsCredits }};
        const vars = @json($smsVars);
        const defaultTemplate = @json($smsDefault);
        const panel = form.querySelector('[data-sms-panel]');
        const area = form.querySelector('[data-sms-template]');
        const preview = form.querySelector('[data-sms-preview]');
        const counter = form.querySelector('[data-sms-count]');
        // Même conversion que le serveur (SmsText) : caractères hors alphabet SMS standard.
        const map = { 'ê':'e','ë':'e','Ê':'E','Ë':'E','È':'E','â':'a','á':'a','ã':'a','Â':'A','À':'A','Á':'A','î':'i','ï':'i','í':'i','Î':'I','Ï':'I','ô':'o','ó':'o','õ':'o','Ô':'O','û':'u','ú':'u','Û':'U','Ù':'U','ç':'c','ÿ':'y','œ':'oe','Œ':'OE','’':"'",'‘':"'",'´':"'",'`':"'",'“':'"','”':'"','«':'"','»':'"','–':'-','—':'-','…':'...','•':'-','·':'-' };
        const gsm = (t) => t.replace(/[^\u0000-\u007F]/g, (c) => map[c] ?? ('éèùìòÇØøÅåÆæßÉÄÖÑÜäöñüà£¥§¿¡€'.includes(c) ? c : '')).replace(/ {2,}/g, ' ').trim();
        const len = (t) => [...t].reduce((n, c) => n + ('^{}\\[~]|€'.includes(c) ? 2 : 1), 0);
        const channel = () => form.querySelector('input[name="channel"]:checked')?.value || 'email';
        const refresh = () => {
            panel.hidden = !['sms', 'both'].includes(channel());
            const text = gsm(area.value.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? vars[k] : m)));
            preview.textContent = text;
            const n = len(text);
            counter.textContent = n + ' / 159' + (n > 159 ? ' · sera raccourci' : '');
            counter.classList.toggle('is-over', n > 159);
        };
        area.addEventListener('input', refresh);
        form.querySelectorAll('input[name="channel"]').forEach((i) => i.addEventListener('change', refresh));
        form.querySelectorAll('[data-sms-var]').forEach((b) => b.addEventListener('click', () => {
            const token = '{' + b.dataset.smsVar + '}', at = area.selectionStart ?? area.value.length;
            area.value = area.value.slice(0, at) + token + area.value.slice(area.selectionEnd ?? at);
            area.focus(); area.selectionStart = area.selectionEnd = at + token.length; refresh();
        }));
        form.querySelector('[data-sms-reset]').addEventListener('click', () => { area.value = defaultTemplate; refresh(); });
        refresh();

        // Nombre d'invités qui recevront un SMS (avec numéro), lu dans le formulaire ou le fichier CSV.
        const smsRecipients = async () => {
            if (currentMethod !== 'csv') return document.getElementById('telephone').value.trim() ? 1 : 0;
            const file = document.getElementById('csv_file').files[0];
            if (!file) return 0;
            const rows = (await file.text()).split(/\r?\n/).filter((r) => r.trim());
            const head = rows[0].toLowerCase().split(',').map((h) => h.trim());
            const col = head.indexOf('telephone');
            if (col < 0) return 0;
            return rows.slice(1).filter((r) => (r.split(',')[col] || '').trim()).length;
        };
        let confirmed = false;
        form.addEventListener('submit', async (event) => {
            if (confirmed || !['sms', 'both'].includes(channel())) return;
            event.preventDefault();
            const wanted = await smsRecipients();
            if (wanted > credits && window.appConfirm) {
                const ok = await window.appConfirm({
                    title: 'Crédits SMS insuffisants',
                    message: `Vous avez ${credits} crédit(s) SMS : seuls ${credits} invité(s) sur ${wanted} recevront le SMS.` + (channel() === 'both' ? ' Tous recevront l’email.' : '') + ' Vous pourrez envoyer le SMS aux autres après une recharge, depuis « SMS non reçus ».',
                    confirmLabel: 'Envoyer quand même', tone: 'primary',
                });
                if (!ok) return;
            }
            confirmed = true;
            form.requestSubmit();
        });
    })();

    /* ---- Sélection des invités pour l'envoi groupé du SMS ---- */
    (() => {
        const bar = document.getElementById('smsBulkForm');
        if (!bar) return;
        const checks = [...document.querySelectorAll('[data-link-check]')];
        const sync = () => { const n = checks.filter((c) => c.checked).length; bar.hidden = n === 0; bar.querySelector('[data-bulk-count]').textContent = n; };
        checks.forEach((c) => c.addEventListener('change', sync));
        document.querySelector('[data-check-all]')?.addEventListener('change', (e) => { checks.forEach((c) => { c.checked = e.target.checked; }); sync(); });
    })();

    let currentMethod = 'manual';

    function switchInputMethod(method) {
        currentMethod = method;
        document.getElementById('btnManual').classList.toggle('active', method === 'manual');
        document.getElementById('btnCSV').classList.toggle('active', method === 'csv');
        document.getElementById('manualInput').style.display = method === 'manual' ? 'block' : 'none';
        document.getElementById('csvInput').style.display = method === 'csv' ? 'block' : 'none';
    }

    function handleFileSelect(input) {
        if (input.files && input.files[0]) {
            document.getElementById('fileName').textContent = input.files[0].name;
            document.getElementById('fileInfo').style.display = 'block';
            document.getElementById('uploadArea').classList.add('dragover');
        }
    }

    function clearFile() {
        document.getElementById('csv_file').value = '';
        document.getElementById('fileInfo').style.display = 'none';
        document.getElementById('uploadArea').classList.remove('dragover');
    }

    const uploadArea = document.getElementById('uploadArea');
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        uploadArea.addEventListener(eventName, e => { e.preventDefault(); e.stopPropagation(); }, false);
    });
    ['dragenter', 'dragover'].forEach(eventName => uploadArea.addEventListener(eventName, () => uploadArea.classList.add('dragover'), false));
    ['dragleave', 'drop'].forEach(eventName => uploadArea.addEventListener(eventName, () => uploadArea.classList.remove('dragover'), false));
    uploadArea.addEventListener('drop', e => {
        const fileInput = document.getElementById('csv_file');
        fileInput.files = e.dataTransfer.files;
        handleFileSelect(fileInput);
    });

    document.getElementById('sendLinkForm').addEventListener('submit', function (e) {
        if (currentMethod === 'manual' && !document.getElementById('email').value.trim()) {
            e.preventDefault();
            alert('Veuillez entrer un email.');
        }
    });

    document.querySelectorAll('[data-copy]').forEach(button => {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                const icon = button.querySelector('i');
                icon.className = 'bi bi-check2';
                setTimeout(() => icon.className = 'bi bi-copy', 1500);
            } catch (e) {
                window.prompt('Copiez le lien :', button.dataset.copy);
            }
        });
    });

    @if($errors->any())
        @if($errors->has('csv_file')) switchInputMethod('csv'); @endif
        new bootstrap.Modal(document.getElementById('sendLinkModal')).show();
    @endif
</script>
@endpush
@endsection
