@extends('layouts.app')

@section('title', 'Accueil · ' . $event->titre)

@push('styles')
<style>
    .team-page { margin: 0 auto; max-width: 1100px; }
    .team-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); }
    .scanner-row { align-items: center; display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr) auto; padding: 13px 24px; }
    .scanner-row + .scanner-row { border-top: 1px solid var(--app-line); }
    .steps { counter-reset: s; list-style: none; margin: 0; padding: 0; }
    .steps li { color: var(--app-text); font-size: .88rem; line-height: 1.5; padding: 0 0 12px 34px; position: relative; }
    .steps li::before { align-items: center; background: var(--app-gold-soft); border-radius: 50%; color: var(--app-blue); content: counter(s); counter-increment: s; display: flex; font-size: .78rem; font-weight: 600; height: 24px; justify-content: center; left: 0; position: absolute; top: 0; width: 24px; }
    @media (max-width: 991.98px) { .team-grid { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="team-page">
    <x-app.event-header :event="$event" active="scanners">
        <x-slot:actions>
            <button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#scannerModal"><i class="bi bi-person-badge"></i>Nouveau scanner</button>
        </x-slot:actions>
    </x-app.event-header>

    <div class="team-grid">
        <section class="ui-card" style="overflow: hidden">
            <div class="ui-card-head has-border"><div><h2>Équipe d’accueil</h2><p>{{ $scanners->count() }} scanner(s) autorisé(s) sur cet événement</p></div></div>
            @forelse($scanners as $scanner)
                <div class="scanner-row">
                    <div class="ui-person">
                        <span class="ui-avatar">{{ strtoupper(mb_substr($scanner->name, 0, 1)) }}</span>
                        <div><strong>{{ $scanner->name }}</strong><small>{{ preg_replace('/^\+225/', '', (string) $scanner->phone) }}{{ $scanner->email ? ' · ' . $scanner->email : '' }}{{ $scanner->must_change_password ? ' · pas encore connecté' : '' }}</small></div>
                    </div>
                    <div class="ui-actions">
                        <div class="dropdown">
                            <button class="ui-icon-btn" type="button" data-bs-toggle="dropdown" title="Renvoyer les accès" aria-label="Renvoyer les accès"><i class="bi bi-key"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                @foreach(['email' => 'Par email', 'sms' => 'Par SMS', 'both' => 'Par email et SMS'] as $value => $label)
                                    <li><form method="POST" action="{{ route('scanners.resend', $scanner) }}" data-confirm-title="Renvoyer les accès ?" data-confirm="Un nouveau mot de passe provisoire sera généré ; l’ancien ne fonctionnera plus." data-confirm-button="Renvoyer" data-confirm-tone="primary">@csrf<input type="hidden" name="channel" value="{{ $value }}"><button class="dropdown-item" type="submit" @disabled($value !== 'email' && $smsCredits < 1)>{{ $label }}</button></form></li>
                                @endforeach
                            </ul>
                        </div>
                        <form method="POST" action="{{ route('events.scanners.detach', [$event, $scanner]) }}" data-confirm-title="Retirer {{ $scanner->name }} ?" data-confirm="Il ne pourra plus scanner les invitations de cet événement." data-confirm-button="Retirer">@csrf @method('DELETE')<button type="submit" class="ui-icon-btn danger" title="Retirer de l’événement"><i class="bi bi-person-dash"></i></button></form>
                    </div>
                </div>
            @empty
                <div class="ui-empty"><i class="bi bi-qr-code-scan"></i><strong>Aucun scanner</strong>Ajoutez les agents qui scanneront les invitations à l’entrée.</div>
            @endforelse

            @if($available->isNotEmpty())
                <form method="POST" action="{{ route('events.scanners.attach', $event) }}" class="ui-toolbar px-4 py-3" style="border-top: 1px solid var(--app-line)">
                    @csrf
                    <select name="user_id" class="form-select" aria-label="Scanner existant" style="flex: 1">
                        @foreach($available as $scanner)<option value="{{ $scanner->id }}">{{ $scanner->name }} · {{ preg_replace('/^\+225/', '', (string) $scanner->phone) }}</option>@endforeach
                    </select>
                    <button type="submit" class="ui-btn ui-btn-ghost ui-btn-sm">Ajouter un scanner existant</button>
                </form>
            @endif
        </section>

        <aside class="d-grid gap-3 align-content-start">
        <form method="POST" action="{{ route('events.scanners.onsite', $event) }}" class="ui-card">
            @csrf
            @method('PUT')
            <label class="ui-card-body d-flex align-items-start justify-content-between gap-3 m-0" style="cursor:pointer">
                <span>
                    <strong class="d-block" style="color:var(--app-ink); font-size:.95rem; font-weight:600">Invités sur place</strong>
                    <span class="d-block text-muted small mt-1">Les agents peuvent ajouter un invité non prévu depuis l’écran de scan ; son entrée est validée aussitôt.{{ $event->requiresPayment() ? ' Billet payé sur place (espèces, Mobile Money) ou offert.' : '' }}</span>
                </span>
                <span class="form-check form-switch m-0 flex-shrink-0">
                    <input type="hidden" name="allow_onsite_registration" value="0">
                    <input class="form-check-input m-0" style="float:none" type="checkbox" role="switch" name="allow_onsite_registration" value="1" @checked($event->allow_onsite_registration) onchange="this.form.submit()" aria-label="Autoriser les invités sur place">
                </span>
            </label>
            @if($event->allow_onsite_registration && ($onsiteCount ?? 0) > 0)
                <div class="ui-card-body pt-0 small text-muted">{{ $onsiteCount }} invité(s) ajouté(s) sur place.</div>
            @endif
        </form>
        <section class="ui-card">
            <div class="ui-card-head"><div><h2>Comment ça marche</h2></div></div>
            <div class="ui-card-body pt-0">
                <ol class="steps">
                    <li>Créez le scanner : il reçoit ses accès par email, SMS ou les deux.</li>
                    <li>Il se connecte sur <a href="{{ route('scan.login') }}" target="_blank" rel="noopener">{{ route('scan.login') }}</a> avec son téléphone, puis choisit son mot de passe.</li>
                    <li>Il ouvre l’événement et scanne les QR codes : l’entrée est validée automatiquement.</li>
                    <li>Il ne voit que les événements que vous lui attribuez, sans accès à la console.</li>
                </ol>
            </div>
        </section>
        </aside>
    </div>
</div>

@include('partials.scanner-modal', ['fixedEvent' => $event])
@endsection
