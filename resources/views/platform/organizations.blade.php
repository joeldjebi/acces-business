@extends('layouts.app')

@section('title', 'Organisations')

@php
    $statusPills = ['active' => ['success', 'Active'], 'trialing' => ['info', 'Essai'], 'suspended' => ['warning', 'Suspendue'], 'cancelled' => ['danger', 'Résiliée']];
@endphp

@push('styles')
<style>
    .platform { margin: 0 auto; max-width: 1180px; }
    .platform-filters { border-bottom: 1px solid var(--app-line); padding: 16px 24px; }
</style>
@endpush

@section('content')
<div class="platform">
    <x-app.page-header title="Organisations" subtitle="Tous les clients de la plateforme. Ouvrez une fiche pour ses événements, utilisateurs et sa facturation.">
        <x-slot:actions>
            <button type="button" class="ui-btn ui-btn-danger" data-bs-toggle="modal" data-bs-target="#purgeOrganizationsModal"><i class="bi bi-trash3"></i>Vider</button>
            <button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#createOrganizationModal"><i class="bi bi-plus-lg"></i>Nouveau client</button>
        </x-slot:actions>
    </x-app.page-header>

    <section class="ui-card" style="overflow: hidden">
        <form class="ui-toolbar platform-filters">
            <div class="ui-search">
                <i class="bi bi-search"></i>
                <input class="form-control" name="search" value="{{ request('search') }}" placeholder="Nom, slug ou domaine" aria-label="Recherche">
            </div>
            <select class="form-select" name="status" aria-label="Statut">
                <option value="">Tous les statuts</option>
                @foreach(['active', 'trialing', 'suspended', 'cancelled'] as $status)
                    <option value="{{ $status }}" {{ request('status') === $status ? 'selected' : '' }}>{{ $statusPills[$status][1] }}</option>
                @endforeach
            </select>
            <button class="ui-btn ui-btn-ghost ui-btn-sm" type="submit">Filtrer</button>
        </form>

        <div class="table-responsive">
            <table class="ui-table">
                <thead>
                    <tr>
                        <th>Organisation</th>
                        <th>Plan</th>
                        <th>Statut</th>
                        <th>Utilisateurs</th>
                        <th>Événements</th>
                        <th>Création</th>
                        <th class="text-end"><span class="visually-hidden">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($organizations as $organization)
                        @php [$tone, $label] = $statusPills[$organization->status] ?? ['', ucfirst($organization->status)]; @endphp
                        <tr>
                            <td>
                                <div class="ui-person">
                                    <span class="ui-avatar">{{ strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
                                    <div><strong>{{ $organization->name }}</strong><small>{{ $organization->slug }}{{ $organization->domain ? ' · ' . $organization->domain : '' }}</small></div>
                                </div>
                            </td>
                            <td>{{ ucfirst($organization->plan) }}</td>
                            <td><span class="ui-pill dot {{ $tone }}">{{ $label }}</span></td>
                            <td>{{ $organization->users_count }}</td>
                            <td>{{ $organization->events_count }}</td>
                            <td class="text-nowrap" style="color: var(--app-muted)">{{ optional($organization->created_at)->format('d/m/Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('platform.organizations.show', $organization) }}" class="ui-btn ui-btn-soft ui-btn-sm">Détails<i class="bi bi-chevron-right"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="ui-empty"><i class="bi bi-buildings"></i><strong>Aucune organisation</strong>Modifiez la recherche ou créez un nouveau client.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($organizations->hasPages())
            <div class="ui-pager" style="border-top: 1px solid var(--app-line)">{{ $organizations->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
</div>

<div class="modal fade" id="purgeOrganizationsModal" tabindex="-1" aria-labelledby="purgeOrganizationsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('platform.organizations.purge') }}">
                @csrf
                @method('DELETE')
                <div class="ui-card-head has-border">
                    <div><h2 id="purgeOrganizationsModalLabel">Vider les organisations</h2><p>Action définitive</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="ui-card-body">
                    <p style="color: var(--app-muted); font-size: .9rem">
                        Toutes les organisations clientes et leurs données liées seront supprimées : événements, invitations, inscriptions, OTP, catégories, devises, pays, villes, utilisateurs, factures et branding.
                    </p>
                    <p style="color: var(--app-red); font-size: .9rem; font-weight: 500">Les comptes super-admin plateforme ne seront pas supprimés.</p>
                    <label class="form-label" for="purge_confirmation">Tapez VIDER pour confirmer</label>
                    <input class="form-control" id="purge_confirmation" name="confirmation" autocomplete="off" required placeholder="VIDER">
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                        <button class="ui-btn ui-btn-danger" type="submit"><i class="bi bi-trash3"></i>Supprimer définitivement</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="createOrganizationModal" tabindex="-1" aria-labelledby="createOrganizationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('platform.organizations.store') }}">
                @csrf
                <div class="ui-card-head has-border">
                    <div><h2 id="createOrganizationModalLabel">Nouveau client</h2><p>Organisation, entreprise ou agence.</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="ui-card-body">
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <label class="form-label" for="org_name">Nom</label>
                            <input class="form-control" id="org_name" name="name" value="{{ old('name') }}" required placeholder="Nom du client">
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label" for="org_slug">Slug</label>
                            <input class="form-control" id="org_slug" name="slug" value="{{ old('slug') }}" placeholder="Automatique si vide">
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label" for="org_plan">Plan</label>
                            <select class="form-select" id="org_plan" name="plan">
                                @foreach($plans as $key => $plan)
                                    <option value="{{ $key }}">{{ $plan['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label" for="org_domain">Domaine <span class="fw-normal" style="color: var(--app-muted)">(facultatif)</span></label>
                            <input class="form-control" id="org_domain" name="domain" value="{{ old('domain') }}">
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                        <button class="ui-btn ui-btn-primary" type="submit"><i class="bi bi-plus-lg"></i>Créer</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
