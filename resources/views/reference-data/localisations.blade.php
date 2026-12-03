@extends('layouts.app')

@section('title', 'Pays & villes')

@push('styles')
<style>
    .ref-page { margin: 0 auto; max-width: 1240px; }
    .ref-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(300px, .45fr) minmax(0, 1fr); }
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
    .country-row { grid-template-columns: 64px minmax(140px, 1fr) 92px 92px 118px 80px; }
    .city-row { grid-template-columns: minmax(140px, 1fr) minmax(140px, .8fr) 118px 80px; }
    @media (max-width: 1100px) {
        .ref-grid, .ref-list-row, .country-row, .city-row { grid-template-columns: 1fr; }
        .ref-list-head { display: none; }
        .ref-list-row { padding: 14px 20px; }
        .ref-list-row .ui-actions { justify-content: flex-start; }
    }
</style>
@endpush

@section('content')
<div class="ref-page">
    <x-app.page-header title="Pays & villes" subtitle="Pays proposés dans les événements, avec indicatif téléphonique, devise, drapeau et villes associées." />

    <div class="ref-grid">
        <div class="ref-stack">
            <section class="ui-card ref-card">
                <div class="ui-card-head has-border"><div><h2>Nouveau pays</h2><p>Ajoutez un pays utilisable dans les formulaires événement.</p></div>
                </div>
                <form action="{{ route('countries.store') }}" method="POST" class="ref-form">
                    @csrf
                    <div>
                        <label for="country-nom" class="form-label">Pays</label>
                        <input id="country-nom" name="nom" class="form-control @error('nom') is-invalid @enderror" value="{{ old('nom') }}" maxlength="120" placeholder="Ex: Côte d'Ivoire" required>
                        @error('nom')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label for="indicatif" class="form-label">Indicatif</label>
                            <input id="indicatif" name="indicatif" class="form-control @error('indicatif') is-invalid @enderror" value="{{ old('indicatif') }}" maxlength="12" placeholder="+225">
                            @error('indicatif')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="currency" class="form-label">Currency</label>
                            <input id="currency" name="currency" class="form-control @error('currency') is-invalid @enderror" value="{{ old('currency') }}" maxlength="12" placeholder="XOF">
                            @error('currency')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="flag" class="form-label">Flag</label>
                            <input id="flag" name="flag" class="form-control @error('flag') is-invalid @enderror" value="{{ old('flag') }}" maxlength="16" placeholder="CI">
                            @error('flag')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <button type="submit" class="ui-btn ui-btn-primary">
                        <i class="bi bi-plus-lg"></i>
                        Créer le pays
                    </button>
                </form>
            </section>

            <section class="ui-card ref-card">
                <div class="ui-card-head has-border"><div><h2>Nouvelle ville</h2><p>Associez une ville à un pays existant.</p></div>
                </div>
                <form action="{{ route('cities.store') }}" method="POST" class="ref-form">
                    @csrf
                    <div>
                        <label for="city-country" class="form-label">Pays</label>
                        <select id="city-country" name="country_id" class="form-select @error('country_id') is-invalid @enderror" required>
                            <option value="">Sélectionner</option>
                            @foreach($countries as $country)
                                <option value="{{ $country->id }}" {{ old('country_id') == $country->id ? 'selected' : '' }}>
                                    {{ $country->flag ? $country->flag . ' ' : '' }}{{ $country->nom }}
                                </option>
                            @endforeach
                        </select>
                        @error('country_id')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div>
                        <label for="city-nom" class="form-label">Ville</label>
                        <input id="city-nom" name="nom" class="form-control @error('nom') is-invalid @enderror" value="{{ old('nom') }}" maxlength="120" placeholder="Ex: Abidjan" required>
                    </div>
                    <button type="submit" class="ui-btn ui-btn-primary">
                        <i class="bi bi-plus-lg"></i>
                        Créer la ville
                    </button>
                </form>
            </section>
        </div>

        <div class="ref-stack">
            <section class="ui-card ref-card">
                <div class="ui-card-head has-border"><div><h2>Pays enregistrés</h2><p>{{ $countries->count() }} pays, {{ $cities->count() }} ville(s) associée(s).</p></div>
                </div>

                <div class="ref-list-row ref-list-head country-row">
                    <div>Flag</div>
                    <div>Pays</div>
                    <div>Indicatif</div>
                    <div>Currency</div>
                    <div>Statut</div>
                    <div class="text-end">Actions</div>
                </div>

                @forelse($countries as $country)
                    <form id="update-country-{{ $country->id }}" action="{{ route('countries.update', $country) }}" method="POST">
                        @csrf
                        @method('PUT')
                    </form>
                    <div class="ref-list-row country-row">
                        <div>
                            <input form="update-country-{{ $country->id }}" name="flag" class="form-control" value="{{ old('flag', $country->flag) }}" maxlength="16" aria-label="Drapeau">
                        </div>
                        <div>
                            <input form="update-country-{{ $country->id }}" name="nom" class="form-control" value="{{ old('nom', $country->nom) }}" maxlength="120" required>
                            <small class="ref-sub">{{ $country->cities_count }} ville(s)</small>
                        </div>
                        <div>
                            <input form="update-country-{{ $country->id }}" name="indicatif" class="form-control" value="{{ old('indicatif', $country->indicatif) }}" maxlength="12">
                        </div>
                        <div>
                            <input form="update-country-{{ $country->id }}" name="currency" class="form-control" value="{{ old('currency', $country->currency) }}" maxlength="12">
                        </div>
                        <div>
                            <label class="ui-pill ref-toggle {{ $country->statut ? 'success' : '' }}">
                                <input form="update-country-{{ $country->id }}" type="checkbox" name="statut" value="1" {{ $country->statut ? 'checked' : '' }}>
                                {{ $country->statut ? 'Actif' : 'Inactif' }}
                            </label>
                        </div>
                        <div class="ui-actions">
                            <button form="update-country-{{ $country->id }}" type="submit" class="ui-icon-btn" title="Enregistrer" aria-label="Enregistrer">
                                <i class="bi bi-check2"></i>
                            </button>
                            <form action="{{ route('countries.destroy', $country) }}" method="POST" data-confirm-title="Supprimer ce pays ?" data-confirm="Cette action est définitive.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ui-icon-btn danger" title="Supprimer" aria-label="Supprimer" {{ $country->cities_count > 0 ? 'disabled' : '' }}>
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="ui-empty">Aucun pays enregistré.</div>
                @endforelse
            </section>

            <section class="ui-card ref-card">
                <div class="ui-card-head has-border"><div><h2>Villes enregistrées</h2><p>Les villes actives sont proposées dans le formulaire de création d'événement.</p></div>
                </div>

                <div class="ref-list-row ref-list-head city-row">
                    <div>Ville</div>
                    <div>Pays</div>
                    <div>Statut</div>
                    <div class="text-end">Actions</div>
                </div>

                @forelse($cities as $city)
                    <form id="update-city-{{ $city->id }}" action="{{ route('cities.update', $city) }}" method="POST">
                        @csrf
                        @method('PUT')
                    </form>
                    <div class="ref-list-row city-row">
                        <div>
                            <input form="update-city-{{ $city->id }}" name="nom" class="form-control" value="{{ old('nom', $city->nom) }}" maxlength="120" required>
                        </div>
                        <div>
                            <select form="update-city-{{ $city->id }}" name="country_id" class="form-select" required>
                                @foreach($countries as $country)
                                    <option value="{{ $country->id }}" {{ $city->country_id === $country->id ? 'selected' : '' }}>
                                        {{ $country->flag ? $country->flag . ' ' : '' }}{{ $country->nom }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ui-pill ref-toggle {{ $city->statut ? 'success' : '' }}">
                                <input form="update-city-{{ $city->id }}" type="checkbox" name="statut" value="1" {{ $city->statut ? 'checked' : '' }}>
                                {{ $city->statut ? 'Actif' : 'Inactif' }}
                            </label>
                        </div>
                        <div class="ui-actions">
                            <button form="update-city-{{ $city->id }}" type="submit" class="ui-icon-btn" title="Enregistrer" aria-label="Enregistrer">
                                <i class="bi bi-check2"></i>
                            </button>
                            <form action="{{ route('cities.destroy', $city) }}" method="POST" data-confirm-title="Supprimer cette ville ?" data-confirm="Cette action est définitive.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ui-icon-btn danger" title="Supprimer" aria-label="Supprimer">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="ui-empty">Aucune ville enregistrée.</div>
                @endforelse
            </section>
        </div>
    </div>
</div>
@endsection
