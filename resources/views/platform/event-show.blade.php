@extends('layouts.app')

@section('title', 'Détail événement')

@php
    $pillTones = ['active' => 'success', 'publie' => 'success', 'present' => 'success', 'paid' => 'success', 'verified' => 'success',
        'annule' => 'danger', 'absent' => 'danger', 'expired' => 'danger', 'en_attente' => 'warning', 'pending' => 'warning', 'brouillon' => ''];
    $pillLabels = ['publie' => 'Publié', 'brouillon' => 'Brouillon', 'annule' => 'Annulé'];
@endphp

@push('styles')
<style>
    .platform { margin: 0 auto; max-width: 1240px; }
    .ev-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(0, 1.45fr) minmax(320px, 1fr); }
    .ev-col { display: grid; gap: 20px; min-width: 0; }
    .facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 28px; }
    .fact { border-top: 1px solid var(--app-line); padding: 11px 0; min-width: 0; }
    .fact:nth-child(-n+2) { border-top: 0; }
    .fact span { color: var(--app-muted); display: block; font-size: .78rem; }
    .fact strong { color: var(--app-ink); display: block; font-size: .9rem; font-weight: 500; margin-top: 2px; overflow-wrap: anywhere; }
    .ev-desc { background: var(--app-soft); border-radius: 14px; color: var(--app-text); font-size: .88rem; line-height: 1.55; margin-top: 16px; padding: 14px 16px; }
    .list-row { align-items: center; display: flex; gap: 12px; justify-content: space-between; padding: 12px 24px; }
    .list-row + .list-row { border-top: 1px solid var(--app-line); }
    @media (max-width: 1100px) { .ev-grid { grid-template-columns: 1fr; } }
    @media (max-width: 575.98px) { .facts { grid-template-columns: 1fr; } .fact:nth-child(2) { border-top: 1px solid var(--app-line); } }
</style>
@endpush

@section('content')
<div class="platform">
    <x-app.page-header :title="$event->titre" :subtitle="$organization->name . ' · ' . (optional($event->date_debut)->format('d/m/Y') ?: 'date non définie')">
        <x-slot:actions>
            <a href="{{ route('platform.organizations.show', $organization) }}#events" class="ui-btn ui-btn-ghost"><i class="bi bi-chevron-left"></i>{{ $organization->name }}</a>
        </x-slot:actions>
    </x-app.page-header>

    <section class="ui-stats">
        <article class="ui-stat"><div class="ui-stat-top"><span>Inscriptions</span><i class="bi bi-person-check"></i></div><strong>{{ $registrationsCount }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Liens envoyés</span><i class="bi bi-send"></i></div><strong>{{ $accessLinksCount }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Codes de vérification</span><i class="bi bi-shield-check"></i></div><strong>{{ $otpCount }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Vues</span><i class="bi bi-eye"></i></div><strong>{{ $event->vues ?? 0 }}</strong></article>
    </section>

    <div class="ev-grid">
        <main class="ev-col">
            <section class="ui-card">
                <div class="ui-card-head has-border">
                    <div><h2>Informations</h2><p>{{ $event->slug }}</p></div>
                    <span class="ui-pill dot {{ $pillTones[$event->statut] ?? '' }}">{{ $pillLabels[$event->statut] ?? ucfirst($event->statut) }}</span>
                </div>
                <div class="ui-card-body">
                    <div class="facts">
                        <div class="fact"><span>Catégorie</span><strong>{{ optional($event->category)->libelle ?: '—' }}</strong></div>
                        <div class="fact"><span>Visibilité</span><strong>{{ optional($event->visibilite)->libelle ?: '—' }}</strong></div>
                        <div class="fact"><span>Créateur</span><strong>{{ optional($event->user)->name ?: '—' }}</strong></div>
                        <div class="fact"><span>Publication</span><strong>{{ optional($event->date_publication)->format('d/m/Y H:i') ?: '—' }}</strong></div>
                        <div class="fact"><span>Début</span><strong>{{ optional($event->date_debut)->format('d/m/Y') ?: '—' }} {{ $event->heure_debut ?: '' }}</strong></div>
                        <div class="fact"><span>Fin</span><strong>{{ optional($event->date_fin)->format('d/m/Y') ?: '—' }} {{ $event->heure_fin ?: '' }}</strong></div>
                        <div class="fact"><span>Tarification</span><strong>{{ optional($event->typeTarification)->libelle ?: '—' }}</strong></div>
                        <div class="fact"><span>Prix</span><strong>{{ $event->prix ? number_format((float) $event->prix, 0, ',', ' ') . ' ' . optional($event->devise)->libelle : 'Gratuit' }}</strong></div>
                    </div>
                    @if($event->description)
                        <div class="ev-desc">{!! nl2br(e($event->description)) !!}</div>
                    @endif
                </div>
            </section>

            <section class="ui-card" style="overflow: hidden">
                <div class="ui-card-head has-border"><div><h2>Inscriptions récentes</h2><p>Participants et réponses de cet événement.</p></div></div>
                <div class="table-responsive">
                    <table class="ui-table">
                        <thead><tr><th>Participant</th><th>Contact</th><th>Fonction</th><th>Réponse</th><th>Inscription</th></tr></thead>
                        <tbody>
                            @forelse($registrations as $registration)
                                <tr>
                                    <td><div class="ui-person"><div><strong>{{ trim(($registration->prenom ?? '') . ' ' . ($registration->nom ?? '')) ?: 'Invité' }}</strong><small>{{ $registration->entreprise ?: '—' }}</small></div></div></td>
                                    <td><div class="ui-person"><div><strong style="font-weight: 400">{{ $registration->email }}</strong><small>{{ $registration->telephone ?: '—' }}</small></div></div></td>
                                    <td>{{ $registration->fonction ?: '—' }}</td>
                                    <td><span class="ui-pill dot {{ $pillTones[$registration->statut_reponse] ?? '' }}">{{ str_replace('_', ' ', ucfirst($registration->statut_reponse)) }}</span></td>
                                    <td class="text-nowrap" style="color: var(--app-muted)">{{ optional($registration->date_inscription)->format('d/m/Y H:i') ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><div class="ui-empty"><i class="bi bi-person-x"></i><strong>Aucune inscription</strong>Les réponses des invités apparaîtront ici.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </main>

        <aside class="ev-col">
            <section class="ui-card">
                <div class="ui-card-head"><div><h2>Lieu et contact</h2></div></div>
                <div class="ui-card-body pt-0">
                    <div class="facts">
                        <div class="fact"><span>Lieu</span><strong>{{ $event->lieu ?: '—' }}</strong></div>
                        <div class="fact"><span>Ville</span><strong>{{ $event->ville ?: '—' }}</strong></div>
                        <div class="fact"><span>Pays</span><strong>{{ $event->pays ?: '—' }}</strong></div>
                        <div class="fact"><span>Code postal</span><strong>{{ $event->code_postal ?: '—' }}</strong></div>
                        <div class="fact"><span>Organisateur</span><strong>{{ $event->organisateur ?: '—' }}</strong></div>
                        <div class="fact"><span>Téléphone</span><strong>{{ $event->telephone ?: '—' }}</strong></div>
                        <div class="fact"><span>Email</span><strong>{{ $event->email_contact ?: '—' }}</strong></div>
                        <div class="fact"><span>Site web</span><strong>{{ $event->site_web ?: '—' }}</strong></div>
                    </div>
                </div>
            </section>

            <section class="ui-card">
                <div class="ui-card-head has-border"><div><h2>Liens d’invitation</h2></div></div>
                @forelse($accessLinks as $link)
                    <div class="list-row">
                        <div class="ui-person"><div><strong>{{ $link->email_destinataire }}</strong><small>{{ optional($link->envoye_le)->format('d/m/Y H:i') ?: '—' }}</small></div></div>
                        <span class="ui-pill dot {{ $link->est_utilise ? 'success' : 'info' }}">{{ $link->est_utilise ? 'Utilisé' : 'Envoyé' }}</span>
                    </div>
                @empty
                    <div class="ui-empty"><i class="bi bi-send"></i>Aucun lien envoyé.</div>
                @endforelse
            </section>

            <section class="ui-card">
                <div class="ui-card-head has-border"><div><h2>Codes de vérification</h2></div></div>
                @forelse($otpVerifications as $otp)
                    <div class="list-row">
                        <div class="ui-person"><div><strong>{{ $otp->email }}</strong><small>Expire le {{ optional($otp->expires_at)->format('d/m/Y H:i') ?: '—' }}</small></div></div>
                        <span class="ui-pill dot {{ $otp->is_verified ? 'success' : 'warning' }}">{{ $otp->is_verified ? 'Vérifié' : 'En attente' }}</span>
                    </div>
                @empty
                    <div class="ui-empty"><i class="bi bi-shield-check"></i>Aucun code de vérification.</div>
                @endforelse
            </section>
        </aside>
    </div>
</div>
@endsection
