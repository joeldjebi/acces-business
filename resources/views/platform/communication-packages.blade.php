@extends('layouts.app')

@section('title', 'Packages messages')

@push('styles')
<style>
    .pf-page { margin: 0 auto; max-width: 1180px; }
    .pf-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: 340px minmax(0, 1fr); }
    .pf-edit td { background: var(--app-soft); padding: 18px 24px !important; }
    .pf-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    @media (max-width: 991.98px) { .pf-grid { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="pf-page">
    <x-app.page-header title="Packages messages" subtitle="Prix unitaire d’un SMS, email ou message WhatsApp, et quantité minimale achetable." />

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="pf-grid">
        <section class="ui-card">
            <div class="ui-card-head has-border"><div><h2>Nouveau package</h2><p>Disponible à l’achat dès sa création.</p></div></div>
            <div class="ui-card-body">
                <form method="POST" action="{{ route('platform.communication-packages.store') }}" class="row g-3">
                    @csrf
                    @include('platform.partials.communication-package-fields', ['package' => null, 'channels' => $channels])
                    <div class="col-12">
                        <button class="ui-btn ui-btn-primary w-100" type="submit"><i class="bi bi-plus-lg"></i>Créer</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="ui-card" style="overflow: hidden">
            <div class="ui-card-head has-border"><div><h2>Packages</h2><p>{{ $packages->count() }} package(s) configuré(s)</p></div></div>
            <div class="table-responsive">
                <table class="ui-table">
                    <thead>
                        <tr>
                            <th>Package</th>
                            <th>Canal</th>
                            <th>Prix unité</th>
                            <th>Minimum</th>
                            <th>Statut</th>
                            <th class="text-end">Modifier</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr>
                                <td><strong class="fw-medium">{{ $package->name }}</strong></td>
                                <td>{{ $channels[$package->channel] ?? strtoupper($package->channel) }}</td>
                                <td class="pf-num">{{ number_format($package->unit_price, 0, ',', ' ') }} {{ $package->currency }}</td>
                                <td class="pf-num">{{ number_format($package->minimum_quantity, 0, ',', ' ') }}</td>
                                <td><span class="ui-pill dot {{ $package->is_active ? 'success' : '' }}">{{ $package->is_active ? 'Actif' : 'Inactif' }}</span></td>
                                <td>
                                    <div class="ui-actions">
                                        <button type="button" class="ui-icon-btn" data-bs-toggle="collapse" data-bs-target="#package-edit-{{ $package->id }}" aria-expanded="false" aria-controls="package-edit-{{ $package->id }}" title="Modifier"><i class="bi bi-pencil"></i></button>
                                    </div>
                                </td>
                            </tr>
                            <tr class="collapse pf-edit" id="package-edit-{{ $package->id }}">
                                <td colspan="6">
                                    <form method="POST" action="{{ route('platform.communication-packages.update', $package) }}" class="row g-3">
                                        @csrf
                                        @method('PUT')
                                        @include('platform.partials.communication-package-fields', ['package' => $package, 'channels' => $channels])
                                        <div class="col-12 d-flex justify-content-end gap-2">
                                            <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" data-bs-toggle="collapse" data-bs-target="#package-edit-{{ $package->id }}">Annuler</button>
                                            <button class="ui-btn ui-btn-primary ui-btn-sm" type="submit"><i class="bi bi-check-lg"></i>Enregistrer</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="ui-empty"><i class="bi bi-chat-square-text"></i><strong>Aucun package</strong>Créez un premier package à gauche.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
