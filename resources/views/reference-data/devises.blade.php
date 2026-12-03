@extends('layouts.app')

@section('title', 'Devises')

@push('styles')
<style>
    .ref-page { margin: 0 auto; max-width: 1100px; }
    .ref-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(280px, .55fr) minmax(0, 1fr); }
    .ref-stack { display: grid; gap: 20px; }
    .ref-card { overflow: hidden; }
    .ref-form { display: grid; gap: 16px; padding: 20px 24px 24px; }
    .ref-form .ui-btn { justify-self: start; }
    .ref-list-row { align-items: center; border-bottom: 1px solid var(--app-line); display: grid; gap: 12px; grid-template-columns: minmax(0, 1fr) 118px 96px 80px; padding: 10px 24px; }
    .ref-list-row:last-child { border-bottom: 0; }
    .ref-list-head { color: var(--app-muted); font-size: .78rem; font-weight: 500; padding-bottom: 8px; padding-top: 14px; }
    .ref-list-row .form-control, .ref-list-row .form-select { background-color: var(--app-fill); border-color: transparent; border-radius: 10px; font-size: .86rem; min-height: 36px; padding-bottom: 6px; padding-top: 6px; }
    .ref-list-row .form-control:focus, .ref-list-row .form-select:focus { background-color: #fff; border-color: var(--app-gold); }
    .ref-count { color: var(--app-muted); font-size: .88rem; font-variant-numeric: tabular-nums; }
    .ref-sub { color: var(--app-muted); display: block; font-size: .74rem; margin: 4px 0 0 2px; }
    .ref-toggle { cursor: pointer; margin: 0; }
    .ref-toggle input { accent-color: currentColor; margin: 0; }
    @media (max-width: 920px) {
        .ref-grid, .ref-list-row { grid-template-columns: 1fr; }
        .ref-list-head { display: none; }
        .ref-list-row { padding: 14px 20px; }
        .ref-list-row .ui-actions { justify-content: flex-start; }
    }
</style>
@endpush

@section('content')
<div class="ref-page">
    <x-app.page-header title="Devises" subtitle="Gérez les devises proposées dans la tarification des événements." />

    <div class="ref-grid">
        <section class="ui-card ref-card">
            <div class="ui-card-head has-border"><div><h2>Nouvelle devise</h2><p>Ajoutez une devise visible dans le formulaire événement.</p></div>
            </div>
            <form action="{{ route('devises.store') }}" method="POST" class="ref-form">
                @csrf
                <div>
                    <label for="libelle" class="form-label">Code ou libellé</label>
                    <input id="libelle" name="libelle" class="form-control @error('libelle') is-invalid @enderror" value="{{ old('libelle') }}" maxlength="100" placeholder="Ex: XOF, EUR, USD" required>
                    @error('libelle')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="ui-btn ui-btn-primary">
                    <i class="bi bi-plus-lg"></i>
                    Créer la devise
                </button>
            </form>
        </section>

        <section class="ui-card ref-card">
            <div class="ui-card-head has-border"><div><h2>Liste des devises</h2><p>{{ $devises->count() }} devise(s) enregistrée(s).</p></div>
            </div>

            <div class="ref-list-row ref-list-head">
                <div>Libellé</div>
                <div>Statut</div>
                <div>Événements</div>
                <div class="text-end">Actions</div>
            </div>

            @forelse($devises as $devise)
                <form id="update-devise-{{ $devise->id }}" action="{{ route('devises.update', $devise) }}" method="POST">
                    @csrf
                    @method('PUT')
                </form>
                <div class="ref-list-row">
                    <div>
                        <input form="update-devise-{{ $devise->id }}" name="libelle" class="form-control" value="{{ old('libelle', $devise->libelle) }}" maxlength="100" required>
                    </div>
                    <div>
                        <label class="ui-pill ref-toggle {{ $devise->statut ? 'success' : '' }}">
                            <input form="update-devise-{{ $devise->id }}" type="checkbox" name="statut" value="1" {{ $devise->statut ? 'checked' : '' }}>
                            {{ $devise->statut ? 'Actif' : 'Inactif' }}
                        </label>
                    </div>
                    <div class="ref-count">{{ $devise->events_count }}</div>
                    <div class="ui-actions">
                        <button form="update-devise-{{ $devise->id }}" type="submit" class="ui-icon-btn" title="Enregistrer" aria-label="Enregistrer">
                            <i class="bi bi-check2"></i>
                        </button>
                        <form action="{{ route('devises.destroy', $devise) }}" method="POST" data-confirm-title="Supprimer cette devise ?" data-confirm="Cette action est définitive.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ui-icon-btn danger" title="Supprimer" aria-label="Supprimer" {{ $devise->events_count > 0 ? 'disabled' : '' }}>
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="ui-empty">Aucune devise enregistrée.</div>
            @endforelse
        </section>
    </div>
</div>
@endsection
