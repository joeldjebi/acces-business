@extends('layouts.app')

@section('title', 'Détails organisation')

@php
    $pillTones = [
        'active' => 'success', 'trialing' => 'info', 'publie' => 'success', 'present' => 'success', 'paid' => 'success',
        'suspended' => 'warning', 'cancelled' => 'danger', 'annule' => 'danger', 'absent' => 'danger',
        'brouillon' => '', 'draft' => '', 'en_attente' => 'warning', 'pending' => 'warning',
    ];
    $pillLabels = [
        'active' => 'Active', 'trialing' => 'Essai', 'suspended' => 'Suspendue', 'cancelled' => 'Résiliée',
        'publie' => 'Publié', 'brouillon' => 'Brouillon', 'annule' => 'Annulé', 'paid' => 'Payée', 'pending' => 'En attente',
    ];
    $pill = fn ($status) => '<span class="ui-pill dot ' . ($pillTones[$status] ?? '') . '">' . e($pillLabels[$status] ?? ucfirst((string) $status)) . '</span>';
@endphp

@push('styles')
<style>
    .platform { margin: 0 auto; max-width: 1240px; }
    .org-grid { align-items: start; display: grid; gap: 20px; grid-template-columns: minmax(0, 1.55fr) minmax(320px, 1fr); }
    .org-col { display: grid; gap: 20px; min-width: 0; }
    .org-nav { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 22px; }
    .org-nav a { scroll-margin-top: 80px; }
    .org-grid section { scroll-margin-top: 80px; }
    .link-field { background: var(--app-soft); border-radius: 12px; color: var(--app-ink); font-size: .82rem; padding: 10px 13px; word-break: break-all; }
    .module-grid { display: grid; gap: 1px; background: var(--app-line); grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .module-grid > div { background: var(--app-panel); padding: 18px 24px; }
    .module-grid span { color: var(--app-muted); display: block; font-size: .8rem; }
    .module-grid strong { color: var(--app-ink); display: block; font-size: 1.35rem; font-weight: 600; letter-spacing: -.02em; margin-top: 4px; }
    .list-row { align-items: center; display: flex; gap: 12px; justify-content: space-between; padding: 13px 24px; }
    .list-row + .list-row { border-top: 1px solid var(--app-line); }
    .role-row { display: grid; gap: 10px; grid-template-columns: minmax(0, 1fr) 150px auto; align-items: center; padding: 12px 24px; }
    .role-row + .role-row { border-top: 1px solid var(--app-line); }
    .ref-item + .ref-item { margin-top: 14px; }
    .ref-item strong { color: var(--app-ink); display: block; font-size: .86rem; font-weight: 500; }
    .ref-item div { color: var(--app-muted); font-size: .84rem; margin-top: 2px; }
    .kv { display: flex; justify-content: space-between; gap: 12px; font-size: .88rem; padding: 9px 0; }
    .kv + .kv { border-top: 1px solid var(--app-line); }
    .kv span { color: var(--app-muted); }
    .kv strong { color: var(--app-ink); font-weight: 500; }
    .swatch { border: 1px solid var(--app-line); border-radius: 50%; display: inline-block; height: 14px; margin-right: 6px; vertical-align: -2px; width: 14px; }
    .logo-preview { align-items: center; background: var(--app-soft); border-radius: 14px; color: var(--app-muted); display: flex; flex: 0 0 52px; height: 52px; justify-content: center; overflow: hidden; width: 52px; }
    .logo-preview img { height: 100%; object-fit: cover; width: 100%; }
    .soft-box { background: var(--app-soft); border-radius: 14px; padding: 14px 16px; }
    @media (max-width: 1100px) { .org-grid { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .module-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .role-row { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="platform">
    <x-app.page-header :title="$organization->name" :subtitle="$organization->slug . ' · ' . ($organization->domain ?: 'Aucun domaine')">
        <x-slot:actions>
            <a href="{{ route('platform.organizations') }}" class="ui-btn ui-btn-ghost"><i class="bi bi-chevron-left"></i>Organisations</a>
        </x-slot:actions>
    </x-app.page-header>

    <section class="ui-stats">
        <article class="ui-stat"><div class="ui-stat-top"><span>Événements</span><i class="bi bi-calendar-event"></i></div><strong>{{ $eventsCount }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Utilisateurs</span><i class="bi bi-people"></i></div><strong>{{ $organization->users_count }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Inscriptions</span><i class="bi bi-person-check"></i></div><strong>{{ $registrationsCount }}</strong></article>
        <article class="ui-stat"><div class="ui-stat-top"><span>Liens envoyés</span><i class="bi bi-send"></i></div><strong>{{ $accessLinksCount }}</strong></article>
    </section>

    <nav class="org-nav" aria-label="Sections organisation">
        <a href="#detail" class="ui-btn ui-btn-ghost ui-btn-sm">Détail</a>
        <a href="#events" class="ui-btn ui-btn-ghost ui-btn-sm">Événements</a>
        <a href="#categories" class="ui-btn ui-btn-ghost ui-btn-sm">Catégories</a>
        <a href="#devises" class="ui-btn ui-btn-ghost ui-btn-sm">Devises</a>
        <a href="#localisations" class="ui-btn ui-btn-ghost ui-btn-sm">Pays & villes</a>
        <a href="#users" class="ui-btn ui-btn-ghost ui-btn-sm">Utilisateurs</a>
        <a href="#plan" class="ui-btn ui-btn-ghost ui-btn-sm">Abonnement</a>
        <a href="#billing" class="ui-btn ui-btn-ghost ui-btn-sm">Facturation</a>
        <a href="#branding" class="ui-btn ui-btn-ghost ui-btn-sm">Branding</a>
        <a href="#invitation-card" class="ui-btn ui-btn-ghost ui-btn-sm">Carte d’invitation</a>
    </nav>

    <div class="org-grid">
        <main class="org-col">
            <section class="ui-card" id="detail">
                <div class="ui-card-head has-border">
                    <div><h2>Détail</h2><p>Plan, statut, domaine, échéance et liens d’accès client.</p></div>
                    {!! $pill($organization->status) !!}
                </div>
                <div class="ui-card-body">
                    <form method="POST" action="{{ route('platform.organizations.update', $organization) }}" class="row g-3">
                        @csrf
                        @method('PUT')
                        <div class="col-md-6">
                            <label class="form-label" for="org_name">Nom</label>
                            <input class="form-control" id="org_name" name="name" value="{{ $organization->name }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="org_domain">Domaine</label>
                            <input class="form-control" id="org_domain" name="domain" value="{{ $organization->domain }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="org_plan">Plan</label>
                            <select class="form-select" id="org_plan" name="plan">
                                @foreach(\App\Support\SaasPlans::all(false) as $key => $availablePlan)
                                    <option value="{{ $key }}" {{ $organization->plan === $key ? 'selected' : '' }}>{{ $availablePlan['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="org_status">Statut</label>
                            <select class="form-select" id="org_status" name="status">
                                @foreach(['active', 'trialing', 'suspended', 'cancelled'] as $status)
                                    <option value="{{ $status }}" {{ $organization->status === $status ? 'selected' : '' }}>{{ $pillLabels[$status] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="org_ends">Fin d’abonnement</label>
                            <input type="date" class="form-control" id="org_ends" name="subscription_ends_at" value="{{ optional($organization->subscription_ends_at)->format('Y-m-d') }}">
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="ui-btn ui-btn-primary" type="submit">Enregistrer</button>
                        </div>
                    </form>

                    <hr style="border-color: var(--app-line); margin: 24px 0; opacity: 1">

                    <div class="row g-3 align-items-end">
                        <div class="col-md-6">
                            <span class="form-label d-block">Lien d’inscription client</span>
                            <div class="link-field">
                                @if($organization->onboarding_token)
                                    {{ route('client.register', $organization->onboarding_token) }}
                                @else
                                    <span style="color: var(--app-muted)">Inscription utilisée ou lien non généré.</span>
                                @endif
                            </div>
                        </div>
                        <div class="col-md-6">
                            <span class="form-label d-block">Lien de connexion client</span>
                            <div class="link-field">{{ route('client.login.organization', $organization->slug) }}</div>
                        </div>
                        <div class="col-12">
                            <form method="POST" action="{{ route('platform.organizations.onboarding-link', $organization) }}">
                                @csrf
                                <button class="ui-btn ui-btn-soft ui-btn-sm" type="submit"><i class="bi bi-arrow-clockwise"></i>Regénérer le lien d’inscription</button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            <section class="ui-card" id="plan" style="overflow: hidden">
                <div class="ui-card-head has-border"><div><h2>Modules client</h2><p>Référentiels, utilisateurs, abonnement et facturation de cette organisation.</p></div></div>
                <div class="module-grid">
                    <div id="categories"><span>Catégories</span><strong>{{ $categories->count() }}</strong></div>
                    <div id="devises"><span>Devises</span><strong>{{ $devises->count() }}</strong></div>
                    <div id="localisations"><span>Pays / villes</span><strong>{{ $countries->count() }} / {{ $citiesCount }}</strong></div>
                    <div><span>Utilisateurs</span><strong>{{ $users->count() }}</strong></div>
                    <div><span>Abonnement</span><strong>{{ $plan['name'] }}</strong></div>
                    <div><span>Factures</span><strong>{{ $invoices->count() }}</strong></div>
                </div>
            </section>

            <section class="ui-card" id="events" style="overflow: hidden">
                <div class="ui-card-head has-border"><div><h2>Événements récents</h2><p>{{ $publishedEvents }} publié(s) · {{ $draftEvents }} brouillon(s)</p></div></div>
                <div class="table-responsive">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th>Événement</th>
                                <th>Catégorie</th>
                                <th>Date</th>
                                <th>Statut</th>
                                <th>Prix</th>
                                <th class="text-end"><span class="visually-hidden">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($events as $event)
                                <tr>
                                    <td>
                                        <div class="ui-person"><div><strong>{{ $event->titre }}</strong><small>{{ $event->ville ?: $event->lieu ?: 'Lieu non défini' }}</small></div></div>
                                    </td>
                                    <td>{{ optional($event->category)->libelle ?: '—' }}</td>
                                    <td class="text-nowrap">{{ optional($event->date_debut)->format('d/m/Y') ?: '—' }}</td>
                                    <td>{!! $pill($event->statut) !!}</td>
                                    <td class="text-nowrap">{{ $event->prix ? number_format((float) $event->prix, 0, ',', ' ') . ' ' . optional($event->devise)->libelle : 'Gratuit' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('platform.organizations.events.show', [$organization, $event]) }}" class="ui-icon-btn" title="Détail" aria-label="Détail"><i class="bi bi-chevron-right"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6"><div class="ui-empty"><i class="bi bi-calendar-x"></i><strong>Aucun événement</strong>Cette organisation n’a encore rien créé.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </main>

        <aside class="org-col">
            <section class="ui-card" id="users">
                <div class="ui-card-head has-border"><div><h2>Utilisateurs et rôles</h2><p>Permissions des comptes de la console.</p></div></div>
                @forelse($users as $clientUser)
                    <form method="POST" action="{{ route('platform.organizations.users.role', [$organization, $clientUser]) }}" class="role-row">
                        @csrf
                        @method('PUT')
                        <div class="ui-person"><div><strong>{{ $clientUser->name }}</strong><small>{{ $clientUser->email }}</small></div></div>
                        <select class="form-select form-select-sm" name="role" aria-label="Rôle de {{ $clientUser->name }}">
                            @foreach(['super_admin' => 'Admin principal', 'admin' => 'Admin', 'manager' => 'Manager', 'moderateur' => 'Modérateur'] as $role => $label)
                                <option value="{{ $role }}" {{ $clientUser->role === $role ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button class="ui-btn ui-btn-ghost ui-btn-sm" type="submit">OK</button>
                    </form>
                @empty
                    <div class="ui-empty"><i class="bi bi-people"></i>Aucun utilisateur client.</div>
                @endforelse
            </section>

            <section class="ui-card">
                <div class="ui-card-head"><div><h2>Référentiels</h2><p>Données globales gérées par la plateforme.</p></div></div>
                <div class="ui-card-body pt-0">
                    <div class="ref-item"><strong>Catégories</strong><div>{{ $categories->pluck('libelle')->take(8)->implode(', ') ?: 'Aucune catégorie' }}</div></div>
                    <div class="ref-item"><strong>Devises</strong><div>{{ $devises->pluck('libelle')->take(8)->implode(', ') ?: 'Aucune devise' }}</div></div>
                    <div class="ref-item">
                        <strong>Pays & villes</strong>
                        <div>
                            @forelse($countries->take(6) as $country)
                                {{ $country->flag }} {{ $country->nom }} ({{ $country->cities_count }}){{ !$loop->last ? ',' : '' }}
                            @empty
                                Aucun pays
                            @endforelse
                        </div>
                    </div>
                </div>
            </section>

            <section class="ui-card" id="billing">
                <div class="ui-card-head has-border"><div><h2>Facturation</h2><p>{{ $plan['name'] }} · {{ $organization->subscription_ends_at ? 'échéance le ' . $organization->subscription_ends_at->format('d/m/Y') : 'sans échéance' }}</p></div></div>
                @forelse($invoices as $invoice)
                    <div class="list-row">
                        <div class="ui-person"><div><strong>{{ $invoice->reference }}</strong><small>{{ $invoice->description }}</small></div></div>
                        {!! $pill($invoice->status) !!}
                    </div>
                @empty
                    <div class="ui-empty"><i class="bi bi-receipt"></i>Aucune facture.</div>
                @endforelse
            </section>

            <section class="ui-card" id="branding">
                @php($branding = ($organization->settings ?? [])['branding'] ?? [])
                <div class="ui-card-head"><div><h2>Branding</h2></div></div>
                <div class="ui-card-body pt-0">
                    <div class="kv"><span>Nom affiché</span><strong>{{ $branding['brand_name'] ?? $organization->name }}</strong></div>
                    <div class="kv"><span>Couleur principale</span><strong><i class="swatch" style="background: {{ $branding['primary_color'] ?? '#171713' }}"></i>{{ $branding['primary_color'] ?? '#171713' }}</strong></div>
                    <div class="kv"><span>Couleur d’accent</span><strong><i class="swatch" style="background: {{ $branding['accent_color'] ?? '#b98943' }}"></i>{{ $branding['accent_color'] ?? '#b98943' }}</strong></div>
                </div>
            </section>

            <section class="ui-card" id="invitation-card">
                @php($invitationCard = ($organization->settings ?? [])['invitation_card'] ?? [])
                @php($signatureLogo = !empty($invitationCard['signature_logo']) ? \App\Support\EventMedia::storageUrl($invitationCard['signature_logo']) : null)
                @php($organizationLogo = \App\Support\EventMedia::storageUrl($organization->logo))
                <div class="ui-card-head has-border"><div><h2>Carte d’invitation</h2><p>Signature plateforme et affichage du logo organisateur.</p></div></div>
                <div class="ui-card-body">
                    <form method="POST" action="{{ route('platform.organizations.invitation-card.update', $organization) }}" enctype="multipart/form-data" class="d-grid gap-3">
                        @csrf
                        @method('PUT')

                        <div class="soft-box">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="allow_organization_logo" name="allow_organization_logo" value="1" {{ !empty($invitationCard['allow_organization_logo']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="allow_organization_logo">Logo organisateur sur la carte</label>
                            </div>
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch" id="allow_organization_branding" name="allow_organization_branding" value="1" {{ !empty($invitationCard['allow_organization_branding']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="allow_organization_branding">Couleurs de l’organisation sur la carte</label>
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <div class="logo-preview">
                                    @if($organizationLogo)
                                        <img src="{{ $organizationLogo }}" alt="{{ $organization->name }}">
                                    @else
                                        <i class="bi bi-building"></i>
                                    @endif
                                </div>
                                <small style="color: var(--app-muted)">{{ $organizationLogo ? 'Logo disponible dans le branding client.' : 'Aucun logo enregistré par l’organisation.' }}</small>
                            </div>
                        </div>

                        <div>
                            <label class="form-label" for="signature_text">Texte de signature</label>
                            <textarea class="form-control" id="signature_text" name="signature_text" rows="3" placeholder="Ex : Validé par Accès Business">{{ old('signature_text', $invitationCard['signature_text'] ?? '') }}</textarea>
                        </div>

                        <div>
                            <label class="form-label" for="signature_logo">Logo de signature</label>
                            <input type="file" class="form-control" id="signature_logo" name="signature_logo" accept="image/png,image/jpeg,image/jpg,image/webp">
                            @if($signatureLogo)
                                <div class="d-flex align-items-center gap-3 mt-3">
                                    <div class="logo-preview"><img src="{{ $signatureLogo }}" alt="Signature plateforme"></div>
                                    <small style="color: var(--app-muted)">Logo de signature actuel.</small>
                                </div>
                            @endif
                        </div>

                        <div class="d-flex justify-content-end">
                            <button class="ui-btn ui-btn-primary" type="submit">Enregistrer la carte</button>
                        </div>
                    </form>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection
