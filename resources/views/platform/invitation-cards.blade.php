@extends('layouts.app')

@section('title', 'Cartes invitation')

@push('styles')
<style>
    .pf-page { margin: 0 auto; max-width: 1180px; }
    .pf-search { border-bottom: 1px solid var(--app-line); padding: 16px 24px; }
    .org-card { display: grid; gap: 24px; grid-template-columns: minmax(220px, .8fr) minmax(0, 1.5fr); padding: 24px; }
    .org-card + .org-card { border-top: 1px solid var(--app-line); }
    .org-logo { align-items: center; background: var(--app-soft); border-radius: 12px; color: var(--app-muted); display: flex; flex: 0 0 48px; height: 48px; justify-content: center; overflow: hidden; width: 48px; }
    .org-logo img { height: 100%; object-fit: cover; width: 100%; }
    .org-colors { align-items: center; color: var(--app-muted); display: flex; font-size: .78rem; gap: 6px; margin-top: 14px; }
    .org-swatch { border: 1px solid var(--app-line); border-radius: 50%; display: inline-block; height: 14px; width: 14px; }
    .settings-grid { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .permission-box { background: var(--app-soft); border-radius: 14px; padding: 14px 16px; }
    .permission-box .form-check { margin: 0; }
    .permission-box p { color: var(--app-muted); font-size: .78rem; line-height: 1.45; margin: 6px 0 0; }
    .signature-row { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr) minmax(220px, .6fr); margin-top: 18px; }
    .signature-logo { align-items: center; background: var(--app-soft); border-radius: 12px; display: flex; min-height: 54px; justify-content: center; overflow: hidden; padding: 8px; }
    .signature-logo img { max-height: 44px; max-width: 150px; object-fit: contain; }
    .org-actions { display: flex; justify-content: flex-end; margin-top: 18px; }
    @media (max-width: 991.98px) { .org-card, .settings-grid, .signature-row { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="pf-page">
    <x-app.page-header title="Cartes invitation" subtitle="Autorisez les logos et couleurs des organisations, puis ajoutez la signature plateforme affichée sur les cartes.">
        <x-slot:actions>
            <a href="{{ route('platform.organizations') }}" class="ui-btn ui-btn-ghost"><i class="bi bi-buildings"></i>Organisations</a>
        </x-slot:actions>
    </x-app.page-header>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <section class="ui-card" style="overflow: hidden">
        <form method="GET" action="{{ route('platform.invitation-cards') }}" class="ui-toolbar pf-search">
            <div class="ui-search">
                <i class="bi bi-search"></i>
                <input class="form-control" name="search" value="{{ request('search') }}" placeholder="Rechercher une organisation" aria-label="Rechercher une organisation">
            </div>
            <button class="ui-btn ui-btn-ghost ui-btn-sm" type="submit">Filtrer</button>
        </form>

        @forelse($organizations as $organization)
            @php
                $settings = $organization->settings ?? [];
                $branding = $settings['branding'] ?? [];
                $card = $settings['invitation_card'] ?? [];
                $organizationLogo = \App\Support\EventMedia::storageUrl($organization->logo);
                $signatureLogo = !empty($card['signature_logo']) ? \App\Support\EventMedia::storageUrl($card['signature_logo']) : null;
                $logoAllowed = !empty($card['allow_organization_logo']);
                $brandingAllowed = !empty($card['allow_organization_branding']);
            @endphp

            <article class="org-card">
                <div>
                    <div class="ui-person mb-3">
                        <div class="org-logo">
                            @if($organizationLogo)
                                <img src="{{ $organizationLogo }}" alt="{{ $organization->name }}">
                            @else
                                <i class="bi bi-building"></i>
                            @endif
                        </div>
                        <div>
                            <strong>{{ $organization->name }}</strong>
                            <small>{{ $organization->slug }} · {{ $organization->plan }}</small>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="ui-pill dot {{ $logoAllowed ? 'success' : '' }}">{{ $logoAllowed ? 'Logo autorisé' : 'Logo bloqué' }}</span>
                        <span class="ui-pill dot {{ $brandingAllowed ? 'success' : '' }}">{{ $brandingAllowed ? 'Couleurs autorisées' : 'Couleurs bloquées' }}</span>
                    </div>
                    <div class="org-colors">
                        <span class="org-swatch" style="background: {{ $branding['primary_color'] ?? '#171713' }}"></span>
                        <span class="org-swatch" style="background: {{ $branding['accent_color'] ?? '#b98943' }}"></span>
                        Couleurs client : {{ $branding['primary_color'] ?? '#171713' }} · {{ $branding['accent_color'] ?? '#b98943' }}
                    </div>
                </div>

                <form method="POST" action="{{ route('platform.organizations.invitation-card.update', $organization) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="settings-grid">
                        <div class="permission-box">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="allow_logo_{{ $organization->id }}" name="allow_organization_logo" value="1" {{ $logoAllowed ? 'checked' : '' }}>
                                <label class="form-check-label" for="allow_logo_{{ $organization->id }}">Autoriser le logo organisateur</label>
                            </div>
                            <p>Le logo client apparaîtra sur la carte uniquement si cette option est activée.</p>
                        </div>

                        <div class="permission-box">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="allow_branding_{{ $organization->id }}" name="allow_organization_branding" value="1" {{ $brandingAllowed ? 'checked' : '' }}>
                                <label class="form-check-label" for="allow_branding_{{ $organization->id }}">Autoriser les couleurs organisation</label>
                            </div>
                            <p>Si désactivé, la carte utilise les couleurs premium par défaut.</p>
                        </div>
                    </div>

                    <div class="signature-row">
                        <div>
                            <label class="form-label" for="signature_text_{{ $organization->id }}">Texte de signature plateforme</label>
                            <textarea class="form-control" id="signature_text_{{ $organization->id }}" name="signature_text" rows="3" placeholder="Ex : Validé par Accès Business">{{ old('signature_text', $card['signature_text'] ?? '') }}</textarea>
                        </div>
                        <div>
                            <label class="form-label" for="signature_logo_{{ $organization->id }}">Logo de signature</label>
                            <input class="form-control" type="file" id="signature_logo_{{ $organization->id }}" name="signature_logo" accept="image/png,image/jpeg,image/jpg,image/webp">
                            <div class="signature-logo mt-2">
                                @if($signatureLogo)
                                    <img src="{{ $signatureLogo }}" alt="Signature plateforme">
                                @else
                                    <span class="text-muted small">Aucun logo de signature</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="org-actions">
                        <button class="ui-btn ui-btn-primary ui-btn-sm" type="submit"><i class="bi bi-check-lg"></i>Enregistrer</button>
                    </div>
                </form>
            </article>
        @empty
            <div class="ui-empty"><i class="bi bi-buildings"></i><strong>Aucune organisation</strong>Aucune organisation ne correspond à la recherche.</div>
        @endforelse

        @if($organizations->hasPages())
            <div class="ui-pager" style="border-top: 1px solid var(--app-line)">
                {{ $organizations->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </section>
</div>
@endsection
