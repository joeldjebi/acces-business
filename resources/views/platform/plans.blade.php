@extends('layouts.app')

@section('title', 'Plans abonnement')

@push('styles')
<style>
    .pf-page { margin: 0 auto; max-width: 1180px; }
    .pf-list { display: grid; gap: 20px; }
    .pf-group + .pf-group { border-top: 1px solid var(--app-line); margin-top: 22px; padding-top: 22px; }
    .pf-group-title { color: var(--app-muted); font-size: .8rem; font-weight: 500; margin: 0 0 12px; }
    .pf-options { display: flex; flex-wrap: wrap; gap: 10px 28px; }
    .pf-options .form-check { margin: 0; }
    .pf-head-meta { align-items: center; display: flex; flex-wrap: wrap; gap: 8px; }
    .pf-price { color: var(--app-muted); font-size: .82rem; font-variant-numeric: tabular-nums; }
    .modal-header, .modal-footer { border-color: var(--app-line); padding: 18px 24px; }
    .modal-body { padding: 22px 24px; }
    .modal-header h2 { color: var(--app-ink); font-size: 1.1rem; font-weight: 600; letter-spacing: -.02em; margin: 0; }
    .modal-header p { color: var(--app-muted); font-size: .82rem; margin: 2px 0 0; }
</style>
@endpush

@section('content')
<div class="pf-page">
    <x-app.page-header title="Plans d’abonnement" subtitle="Prix, limites et fonctionnalités proposés aux structures.">
        <x-slot:actions>
            <a href="{{ route('platform.organizations') }}" class="ui-btn ui-btn-ghost">Organisations</a>
            <button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#createPlanModal">
                <i class="bi bi-plus-lg"></i>Créer un plan
            </button>
        </x-slot:actions>
    </x-app.page-header>

    <div class="pf-list">
        @forelse($plans as $plan)
            <section class="ui-card">
                <form id="plan-update-{{ $plan->id }}" method="POST" action="{{ route('platform.plans.update', $plan) }}">
                    @csrf
                    @method('PUT')
                </form>

                <div class="ui-card-head has-border">
                    <div>
                        <div class="pf-head-meta">
                            <h2>{{ $plan->name }}</h2>
                            <span class="ui-pill dot {{ $plan->is_active ? 'success' : '' }}">{{ $plan->is_active ? 'Disponible' : 'Masqué' }}</span>
                        </div>
                        <p class="pf-price">{{ number_format($plan->monthly_price, 0, ',', ' ') }} {{ $plan->currency }} / mois · {{ number_format($plan->yearly_price, 0, ',', ' ') }} {{ $plan->currency }} / an</p>
                    </div>
                    <button form="plan-update-{{ $plan->id }}" class="ui-btn ui-btn-primary ui-btn-sm" type="submit" title="Enregistrer">
                        <i class="bi bi-check-lg"></i>Enregistrer
                    </button>
                </div>

                <div class="ui-card-body">
                    <div class="pf-group">
                        <p class="pf-group-title">Identité</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="plan-name-{{ $plan->id }}">Nom</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-name-{{ $plan->id }}" class="form-control" name="name" value="{{ $plan->name }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="plan-slug-{{ $plan->id }}">Slug</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-slug-{{ $plan->id }}" class="form-control" name="slug" value="{{ $plan->slug }}" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="plan-tagline-{{ $plan->id }}">Promesse</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-tagline-{{ $plan->id }}" class="form-control" name="tagline" value="{{ $plan->tagline }}" placeholder="Promesse">
                            </div>
                        </div>
                    </div>

                    <div class="pf-group">
                        <p class="pf-group-title">Tarifs et limites</p>
                        <div class="row g-3">
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-monthly-{{ $plan->id }}">Mensuel</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-monthly-{{ $plan->id }}" type="number" class="form-control" name="monthly_price" value="{{ $plan->monthly_price }}" min="0" required>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-yearly-{{ $plan->id }}">Annuel</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-yearly-{{ $plan->id }}" type="number" class="form-control" name="yearly_price" value="{{ $plan->yearly_price }}" min="0" required>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-currency-{{ $plan->id }}">Devise</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-currency-{{ $plan->id }}" class="form-control" name="currency" value="{{ $plan->currency }}" required>
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-events-{{ $plan->id }}">Événements</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-events-{{ $plan->id }}" type="number" class="form-control" name="events_limit" value="{{ $plan->events_limit }}" min="1" placeholder="Illimité">
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-users-{{ $plan->id }}">Utilisateurs</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-users-{{ $plan->id }}" type="number" class="form-control" name="users_limit" value="{{ $plan->users_limit }}" min="1" placeholder="Illimité">
                            </div>
                            <div class="col-6 col-md-4 col-lg-2">
                                <label class="form-label" for="plan-invitations-{{ $plan->id }}">Invitations</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-invitations-{{ $plan->id }}" type="number" class="form-control" name="invitations_limit" value="{{ $plan->invitations_limit }}" min="1" placeholder="Illimité">
                            </div>
                        </div>
                    </div>

                    <div class="pf-group">
                        <p class="pf-group-title">Fonctionnalités et options</p>
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <label class="form-label" for="plan-features-{{ $plan->id }}">Fonctionnalités <span class="text-muted fw-normal">(une par ligne)</span></label>
                                <textarea form="plan-update-{{ $plan->id }}" id="plan-features-{{ $plan->id }}" class="form-control" name="features_text" rows="4">{{ implode("\n", $plan->features ?? []) }}</textarea>
                            </div>
                            <div class="col-lg-4">
                                <label class="form-label" for="plan-sort-{{ $plan->id }}">Ordre d’affichage</label>
                                <input form="plan-update-{{ $plan->id }}" id="plan-sort-{{ $plan->id }}" type="number" class="form-control mb-3" name="sort_order" value="{{ $plan->sort_order }}" min="0">
                                <div class="pf-options">
                                    <input form="plan-update-{{ $plan->id }}" type="hidden" name="is_active" value="0">
                                    <div class="form-check form-switch">
                                        <input form="plan-update-{{ $plan->id }}" class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="plan-active-{{ $plan->id }}" {{ $plan->is_active ? 'checked' : '' }}>
                                        <label class="form-check-label" for="plan-active-{{ $plan->id }}">Actif</label>
                                    </div>
                                    <input form="plan-update-{{ $plan->id }}" type="hidden" name="allows_custom_music" value="0">
                                    <div class="form-check form-switch">
                                        <input form="plan-update-{{ $plan->id }}" class="form-check-input" type="checkbox" role="switch" name="allows_custom_music" value="1" id="plan-music-{{ $plan->id }}" {{ $plan->allows_custom_music ? 'checked' : '' }}>
                                        <label class="form-check-label" for="plan-music-{{ $plan->id }}">Musique perso.</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        @empty
            <section class="ui-card">
                <div class="ui-empty"><i class="bi bi-stack"></i><strong>Aucun plan configuré</strong>Créez votre première offre d’abonnement.</div>
            </section>
        @endforelse
    </div>
</div>

<div class="modal fade" id="createPlanModal" tabindex="-1" aria-labelledby="createPlanModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h2 class="modal-title" id="createPlanModalLabel">Créer un plan d’abonnement</h2>
                    <p>Nouvelle offre proposée aux structures.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <form method="POST" action="{{ route('platform.plans.store') }}">
                @csrf
                <div class="modal-body">
                    <div class="row g-3">
                        @include('platform.partials.plan-fields', ['plan' => null])
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                    <button class="ui-btn ui-btn-primary" type="submit"><i class="bi bi-plus-lg"></i>Créer</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
