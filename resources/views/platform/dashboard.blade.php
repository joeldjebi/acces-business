@extends('layouts.app')

@section('title', 'Plateforme')

@php
    $statusPills = ['active' => ['success', 'Active'], 'trialing' => ['info', 'Essai'], 'suspended' => ['warning', 'Suspendue'], 'cancelled' => ['danger', 'Résiliée']];
@endphp

@push('styles')
<style>
    .platform { margin: 0 auto; max-width: 1180px; }
    .platform-links { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 26px; }
</style>
@endpush

@section('content')
<div class="platform">
    <x-app.page-header title="Supervision" subtitle="Vue globale des organisations, des volumes et de l’activité de la plateforme.">
        <x-slot:actions>
            <a href="{{ route('platform.organizations') }}" class="ui-btn ui-btn-primary"><i class="bi bi-buildings"></i>Organisations</a>
        </x-slot:actions>
    </x-app.page-header>

    <nav class="platform-links" aria-label="Référentiels plateforme">
        <a href="{{ route('categories.index') }}" class="ui-btn ui-btn-ghost ui-btn-sm"><i class="bi bi-tags"></i>Catégories d'événement</a>
        <a href="{{ route('devises.index') }}" class="ui-btn ui-btn-ghost ui-btn-sm"><i class="bi bi-currency-exchange"></i>Devises</a>
        <a href="{{ route('localisations.index') }}" class="ui-btn ui-btn-ghost ui-btn-sm"><i class="bi bi-globe2"></i>Pays & villes</a>
        <a href="{{ route('platform.landing.edit') }}" class="ui-btn ui-btn-ghost ui-btn-sm"><i class="bi bi-window-stack"></i>Landing page</a>
    </nav>

    <section class="ui-stats" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr))">
        <article class="ui-stat"><div class="ui-stat-top"><span>Organisations</span><i class="bi bi-buildings"></i></div><strong>{{ $organizationsCount }}</strong><small>{{ $activeOrganizations }} active(s) · {{ $trialOrganizations }} en essai</small></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Utilisateurs</span><i class="bi bi-people"></i></div><strong>{{ $usersCount }}</strong><small>Comptes de la console</small></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Événements</span><i class="bi bi-calendar-event"></i></div><strong>{{ $eventsCount }}</strong><small>{{ $registrationsCount }} inscription(s)</small></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Revenu en attente</span><i class="bi bi-hourglass-split"></i></div><strong>{{ number_format($pendingRevenue, 0, ',', ' ') }}</strong><small>XOF · factures non réglées</small></article>
    </section>

    <section class="ui-card" style="overflow: hidden">
        <div class="ui-card-head has-border">
            <div><h2>Derniers clients</h2><p>Les 10 organisations créées le plus récemment.</p></div>
            <a href="{{ route('platform.organizations') }}" class="ui-btn ui-btn-soft ui-btn-sm">Tout voir<i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="table-responsive">
            <table class="ui-table">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Plan</th>
                        <th>Utilisateurs</th>
                        <th>Événements</th>
                        <th>Statut</th>
                        <th>Créé le</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($organizations as $organization)
                        @php [$tone, $label] = $statusPills[$organization->status] ?? ['', ucfirst($organization->status)]; @endphp
                        <tr>
                            <td>
                                <div class="ui-person">
                                    <span class="ui-avatar">{{ strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
                                    <div><strong>{{ $organization->name }}</strong><small>{{ $organization->slug }}</small></div>
                                </div>
                            </td>
                            <td>{{ ucfirst($organization->plan) }}</td>
                            <td>{{ $organization->users_count }}</td>
                            <td>{{ $organization->events_count }}</td>
                            <td><span class="ui-pill dot {{ $tone }}">{{ $label }}</span></td>
                            <td class="text-nowrap" style="color: var(--app-muted)">{{ optional($organization->created_at)->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="ui-empty"><i class="bi bi-buildings"></i><strong>Aucun client</strong>Les organisations apparaîtront ici dès leur création.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
