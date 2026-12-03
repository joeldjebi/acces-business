@extends('layouts.app')

@section('title', 'Landing page')

@push('styles')
<style>
    .landing-admin { margin: 0 auto; max-width: 1100px; }
    .landing-admin .lp-section { margin-bottom: 14px; overflow: hidden; }
    .landing-admin .lp-section > summary { align-items: center; cursor: pointer; display: flex; gap: 14px; justify-content: space-between; list-style: none; padding: 18px 24px; transition: background .15s; }
    .landing-admin .lp-section > summary:hover { background: rgba(0, 0, 0, .02); }
    .landing-admin .lp-section > summary::-webkit-details-marker { display: none; }
    .landing-admin .lp-section > summary > .bi-chevron-down { color: #86868b; transition: transform .25s var(--app-ease); }
    .landing-admin .lp-section[open] > summary > .bi-chevron-down { transform: rotate(180deg); }
    .landing-admin .panel-title { align-items: center; display: flex; gap: 14px; min-width: 0; }
    .landing-admin .panel-title > i { align-items: center; background: var(--app-gold-soft); border-radius: 10px; color: var(--app-gold); display: flex; flex: 0 0 36px; font-size: 1rem; height: 36px; justify-content: center; }
    .landing-admin .panel-title strong { color: var(--app-ink); display: block; font-size: 1rem; font-weight: 600; letter-spacing: -.01em; }
    .landing-admin .panel-title span { color: var(--app-muted); display: block; font-size: .82rem; margin-top: 1px; }
    .landing-admin .panel-body { border-top: 1px solid var(--app-line); padding: 22px 24px 24px; }
    .landing-admin .lp-subtitle { color: var(--app-ink); font-size: .92rem; font-weight: 600; letter-spacing: -.01em; margin: 26px 0 12px; }
    .landing-admin .grid { display: grid; gap: 16px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .landing-admin .grid-3 { display: grid; gap: 16px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .landing-admin label { color: var(--app-ink); display: block; font-size: .82rem; font-weight: 500; margin-bottom: 6px; }
    .landing-admin input[type="text"], .landing-admin input[type="url"], .landing-admin textarea, .landing-admin input[type="file"] { background: #fff; border: 1px solid var(--app-field-line); border-radius: 12px; color: var(--app-ink); font-size: .9rem; min-height: 42px; padding: 9px 13px; transition: border-color .15s, box-shadow .15s; width: 100%; }
    .landing-admin input[type="text"]:focus, .landing-admin input[type="url"]:focus, .landing-admin textarea:focus { border-color: var(--app-gold); box-shadow: 0 0 0 4px rgba(0, 113, 227, .18); outline: 0; }
    .landing-admin textarea { min-height: 92px; resize: vertical; }
    .landing-admin input[type="file"] { font-size: .85rem; padding: 7px 10px; }
    .landing-admin input[type="file"]::file-selector-button { background: var(--app-fill); border: 0; border-radius: 8px; color: var(--app-ink); font-weight: 500; margin-right: 10px; padding: 5px 11px; }
    .landing-admin input[type="color"] { background: #fff; border: 1px solid var(--app-field-line); border-radius: 12px; cursor: pointer; height: 42px; padding: 4px; width: 72px; }
    .landing-admin input[type="checkbox"] { accent-color: var(--app-gold); height: 16px; width: 16px; }
    .landing-admin .help { color: var(--app-muted); font-size: .78rem; margin-top: 6px; }
    .landing-admin .preview-img { background: var(--app-soft); border-radius: 12px; display: block; height: 96px; margin-bottom: 8px; object-fit: cover; width: 168px; }
    .landing-admin .rows { display: grid; gap: 10px; margin-bottom: 12px; }
    .landing-admin .row-card { background: var(--app-soft); border-radius: 14px; padding: 16px 18px; }
    .landing-admin .row-head { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; margin-bottom: 12px; }
    .landing-admin .row-head > strong { color: var(--app-ink); font-size: .86rem; font-weight: 600; }
    .landing-admin .checks { align-items: center; display: flex; flex-wrap: wrap; gap: 14px; }
    .landing-admin .checks label { align-items: center; color: var(--app-text); display: inline-flex; font-weight: 400; gap: 7px; margin: 0; }
    .landing-admin hr { border-color: var(--app-line); margin: 26px 0; opacity: 1; }
    .landing-admin .submit-bar { -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px); align-items: center; background: rgba(255, 255, 255, .85); border: 1px solid var(--app-line); border-radius: 16px; bottom: 18px; display: flex; gap: 12px; justify-content: space-between; margin-top: 22px; padding: 12px 14px 12px 20px; position: sticky; z-index: 10; }
    .landing-admin .submit-bar span { color: var(--app-muted); font-size: .84rem; }
    @media (max-width: 900px) { .landing-admin .grid, .landing-admin .grid-3 { grid-template-columns: 1fr; } .landing-admin .submit-bar { align-items: stretch; flex-direction: column; } .landing-admin .panel-body, .landing-admin .lp-section > summary { padding-left: 18px; padding-right: 18px; } }
</style>
@endpush

@section('content')
@php
    $image = fn (?string $filename) => $landing->imageUrl($filename);
    $lines = fn ($items) => implode("\n", $items ?? []);
@endphp
<div class="landing-admin">
    <x-app.page-header title="Landing page" subtitle="Textes, images, menus, sections, tarifs, FAQ et couleurs de la page publique.">
        <x-slot:actions>
            <a href="{{ route('landing') }}" target="_blank" rel="noopener" class="ui-btn ui-btn-ghost"><i class="bi bi-box-arrow-up-right"></i>Voir la landing</a>
        </x-slot:actions>
    </x-app.page-header>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('platform.landing.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <details class="ui-card lp-section" open>
            <summary><div class="panel-title"><i class="bi bi-stars"></i><div><strong>Identité & SEO</strong><span>Logo, nom de marque, titre navigateur et description Google.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body grid">
                <div><label>Nom affiché</label><input type="text" name="settings[brand][name]" value="{{ old('settings.brand.name', $settings['brand']['name'] ?? '') }}"></div>
                <div><label>Icône fallback Bootstrap</label><input type="text" name="settings[brand][logo_icon]" value="{{ old('settings.brand.logo_icon', $settings['brand']['logo_icon'] ?? 'bi-shield-check') }}"><div class="help">Exemple: bi-shield-check, bi-gem, bi-stars.</div></div>
                <div><label>Logo actuel</label>@if($image($settings['brand']['logo'] ?? null))<img class="preview-img" src="{{ $image($settings['brand']['logo']) }}" alt="Logo landing">@else<div class="help">Aucun logo uploadé.</div>@endif<input type="hidden" name="settings[brand][logo]" value="{{ $settings['brand']['logo'] ?? '' }}"></div>
                <div><label>Uploader un nouveau logo</label><input type="file" name="logo_file" accept="image/*"></div>
                <div><label>Titre navigateur</label><input type="text" name="settings[brand][meta_title]" value="{{ old('settings.brand.meta_title', $settings['brand']['meta_title'] ?? '') }}"></div>
                <div><label>Description SEO</label><textarea name="settings[brand][meta_description]">{{ old('settings.brand.meta_description', $settings['brand']['meta_description'] ?? '') }}</textarea></div>
                <div><label>Couleur principale</label><input type="color" name="settings[theme][ink]" value="{{ old('settings.theme.ink', $settings['theme']['ink'] ?? '#171713') }}"></div>
                <div><label>Couleur accent</label><input type="color" name="settings[theme][gold]" value="{{ old('settings.theme.gold', $settings['theme']['gold'] ?? '#b98943') }}"></div>
                <div><label>Fond global</label><input type="color" name="settings[theme][background]" value="{{ old('settings.theme.background', $settings['theme']['background'] ?? '#fbf8f1') }}"></div>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-menu-button-wide"></i><div><strong>Menu de navigation</strong><span>Libellés, ancres et visibilité des liens du menu.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body"><div class="rows" data-repeater="navigation">
                @foreach($settings['navigation'] ?? [] as $i => $item)
                    @include('platform.partials.landing-row-navigation', ['i' => $i, 'item' => $item])
                @endforeach
            </div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="navigation"><i class="bi bi-plus-lg"></i>Ajouter un lien</button></div>
        </details>

        <details class="ui-card lp-section" open>
            <summary><div class="panel-title"><i class="bi bi-layout-text-window"></i><div><strong>Hero</strong><span>Premier écran, CTA, image, badges et métriques.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                <div class="checks mb-3"><label><input type="checkbox" name="settings[hero][enabled]" value="1" @checked($settings['hero']['enabled'] ?? true)> Afficher le hero</label></div>
                <div class="grid">
                    <div><label>Eyebrow</label><input type="text" name="settings[hero][eyebrow]" value="{{ $settings['hero']['eyebrow'] ?? '' }}"></div>
                    <div><label>Titre</label><input type="text" name="settings[hero][title]" value="{{ $settings['hero']['title'] ?? '' }}"></div>
                    <div style="grid-column:1/-1"><label>Texte</label><textarea name="settings[hero][body]">{{ $settings['hero']['body'] ?? '' }}</textarea></div>
                    <div><label>Bouton principal</label><input type="text" name="settings[hero][primary_label]" value="{{ $settings['hero']['primary_label'] ?? '' }}"></div>
                    <div><label>Bouton secondaire</label><input type="text" name="settings[hero][secondary_label]" value="{{ $settings['hero']['secondary_label'] ?? '' }}"></div>
                    <div><label>Image actuelle</label>@if($image($settings['hero']['image'] ?? null))<img class="preview-img" src="{{ $image($settings['hero']['image']) }}" alt="Hero">@endif<input type="hidden" name="settings[hero][image]" value="{{ $settings['hero']['image'] ?? '' }}"></div>
                    <div><label>Nouvelle image hero</label><input type="file" name="hero_image_file" accept="image/*"></div>
                    <div><label>Alt image</label><input type="text" name="settings[hero][image_alt]" value="{{ $settings['hero']['image_alt'] ?? '' }}"></div>
                    <div><label>Carte flottante - titre</label><input type="text" name="settings[hero][floating_title]" value="{{ $settings['hero']['floating_title'] ?? '' }}"></div>
                    <div><label>Carte flottante - texte</label><input type="text" name="settings[hero][floating_text]" value="{{ $settings['hero']['floating_text'] ?? '' }}"></div>
                </div>
                <h2 class="lp-subtitle">Badges de confiance</h2><div class="rows" data-repeater="trust_items">@foreach($settings['trust_items'] ?? [] as $i => $item)@include('platform.partials.landing-row-icon-label', ['group' => 'trust_items', 'i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="trust_items"><i class="bi bi-plus-lg"></i>Ajouter un badge</button>
                <h2 class="lp-subtitle">Métriques hero</h2><div class="rows" data-repeater="hero_metrics">@foreach($settings['hero_metrics'] ?? [] as $i => $item)@include('platform.partials.landing-row-metric', ['i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="hero_metrics"><i class="bi bi-plus-lg"></i>Ajouter une métrique</button>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-phone"></i><div><strong>Parcours invité</strong><span>Étapes animées dans le téléphone et données de démonstration des cartes.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                @include('platform.partials.landing-section-fields', ['key' => 'journey', 'section' => $settings['journey'], 'label' => 'Afficher le parcours invité'])
                <div class="help mb-3">Ancre de la section : <code>parcours</code> (utilisable dans le menu).</div>
                <div class="rows" data-repeater="journey_steps">@foreach($settings['journey_steps'] ?? [] as $i => $item)@include('platform.partials.landing-row-journey-step', ['i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="journey_steps"><i class="bi bi-plus-lg"></i>Ajouter une étape</button>
                <h2 class="lp-subtitle">Données de démonstration (téléphone et cartes Wallet)</h2>
                <div class="grid">
                    <div><label>Nom de l’événement</label><input type="text" name="settings[demo][event_name]" value="{{ $settings['demo']['event_name'] ?? '' }}"></div>
                    <div><label>Date affichée</label><input type="text" name="settings[demo][event_date]" value="{{ $settings['demo']['event_date'] ?? '' }}"></div>
                    <div><label>Lieu affiché</label><input type="text" name="settings[demo][event_place]" value="{{ $settings['demo']['event_place'] ?? '' }}"></div>
                    <div><label>Nom de l’invité</label><input type="text" name="settings[demo][guest_name]" value="{{ $settings['demo']['guest_name'] ?? '' }}"></div>
                    <div><label>Catégorie de l’invité</label><input type="text" name="settings[demo][guest_tier]" value="{{ $settings['demo']['guest_tier'] ?? '' }}"></div>
                </div>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-grid-3x3-gap"></i><div><strong>Fonctionnalités</strong><span>Titre de section et cartes fonctionnelles.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                @include('platform.partials.landing-section-fields', ['key' => 'features_section', 'section' => $settings['features_section'], 'label' => 'Afficher les fonctionnalités'])
                <div class="rows" data-repeater="features">@foreach($settings['features'] ?? [] as $i => $item)@include('platform.partials.landing-row-feature', ['i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="features"><i class="bi bi-plus-lg"></i>Ajouter une fonctionnalité</button>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-person-vcard"></i><div><strong>Représentation, check-in & wallet</strong><span>Les trois sections produit clés.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                @foreach(['representation' => 'Représentation', 'checkin' => 'Check-in'] as $key => $title)
                    <h2 class="lp-subtitle">{{ $title }}</h2>
                    @include('platform.partials.landing-section-fields', ['key' => $key, 'section' => $settings[$key], 'label' => 'Afficher cette section'])
                    @if($key === 'representation')<div><label>Points clés, un par ligne</label><textarea name="settings[representation][items]">{{ $lines($settings['representation']['items'] ?? []) }}</textarea></div>@endif
                @endforeach
                <h2 class="lp-subtitle">Wallet</h2>
                @include('platform.partials.landing-section-fields', ['key' => 'wallet', 'section' => $settings['wallet'], 'label' => 'Afficher la section wallet'])
                <div class="grid">
                    <div><label>Image actuelle</label>@if($image($settings['wallet']['image'] ?? null))<img class="preview-img" src="{{ $image($settings['wallet']['image']) }}" alt="Wallet">@endif<input type="hidden" name="settings[wallet][image]" value="{{ $settings['wallet']['image'] ?? '' }}"></div>
                    <div><label>Nouvelle image wallet</label><input type="file" name="wallet_image_file" accept="image/*"></div>
                    <div><label>Alt image</label><input type="text" name="settings[wallet][image_alt]" value="{{ $settings['wallet']['image_alt'] ?? '' }}"></div>
                    <div><label>Titre caption</label><input type="text" name="settings[wallet][caption_title]" value="{{ $settings['wallet']['caption_title'] ?? '' }}"></div>
                    <div><label>Texte caption</label><input type="text" name="settings[wallet][caption_text]" value="{{ $settings['wallet']['caption_text'] ?? '' }}"></div>
                    <div><label>Apple - libellé</label><input type="text" name="settings[wallet][apple_label]" value="{{ $settings['wallet']['apple_label'] ?? '' }}"></div>
                    <div><label>Apple - texte</label><input type="text" name="settings[wallet][apple_text]" value="{{ $settings['wallet']['apple_text'] ?? '' }}"></div>
                    <div><label>Google - libellé</label><input type="text" name="settings[wallet][google_label]" value="{{ $settings['wallet']['google_label'] ?? '' }}"></div>
                    <div><label>Google - texte</label><input type="text" name="settings[wallet][google_text]" value="{{ $settings['wallet']['google_text'] ?? '' }}"></div>
                    <div style="grid-column:1/-1"><label>Points clés wallet, un par ligne</label><textarea name="settings[wallet][items]">{{ $lines($settings['wallet']['items'] ?? []) }}</textarea></div>
                </div>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-gem"></i><div><strong>Tarifs & sécurité</strong><span>Plans affichés, bloc sécurité et preuves de confiance.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                @include('platform.partials.landing-section-fields', ['key' => 'pricing_section', 'section' => $settings['pricing_section'], 'label' => 'Afficher les plans'])
                <div class="rows" data-repeater="plans">@foreach($settings['plans'] ?? [] as $i => $item)@include('platform.partials.landing-row-plan', ['i' => $i, 'item' => $item, 'lines' => $lines])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="plans"><i class="bi bi-plus-lg"></i>Ajouter un plan</button>
                <hr>
                @include('platform.partials.landing-section-fields', ['key' => 'security', 'section' => $settings['security'], 'label' => 'Afficher la sécurité'])
                <div class="rows" data-repeater="security_items">@foreach($settings['security']['items'] ?? [] as $i => $item)@include('platform.partials.landing-row-icon-label', ['group' => 'security][items', 'i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="security_items"><i class="bi bi-plus-lg"></i>Ajouter une preuve sécurité</button>
            </div>
        </details>

        <details class="ui-card lp-section">
            <summary><div class="panel-title"><i class="bi bi-question-circle"></i><div><strong>FAQ, CTA final & footer</strong><span>Questions, appel à l’action et bas de page.</span></div></div><i class="bi bi-chevron-down"></i></summary>
            <div class="panel-body">
                <div class="checks mb-3"><label><input type="checkbox" name="settings[faq_section][enabled]" value="1" @checked($settings['faq_section']['enabled'] ?? true)> Afficher la FAQ</label></div>
                <div class="grid"><div><label>Eyebrow FAQ</label><input type="text" name="settings[faq_section][eyebrow]" value="{{ $settings['faq_section']['eyebrow'] ?? '' }}"></div><div><label>Titre FAQ</label><input type="text" name="settings[faq_section][title]" value="{{ $settings['faq_section']['title'] ?? '' }}"></div></div>
                <div class="rows" data-repeater="faqs">@foreach($settings['faqs'] ?? [] as $i => $item)@include('platform.partials.landing-row-faq', ['i' => $i, 'item' => $item])@endforeach</div><button type="button" class="ui-btn ui-btn-soft ui-btn-sm" data-add="faqs"><i class="bi bi-plus-lg"></i>Ajouter une question</button>
                <hr>
                @include('platform.partials.landing-section-fields', ['key' => 'cta', 'section' => $settings['cta'], 'label' => 'Afficher le CTA final'])
                <div class="grid"><div><label>Bouton principal CTA</label><input type="text" name="settings[cta][primary_label]" value="{{ $settings['cta']['primary_label'] ?? '' }}"></div><div><label>Bouton secondaire CTA</label><input type="text" name="settings[cta][secondary_label]" value="{{ $settings['cta']['secondary_label'] ?? '' }}"></div><div><label>Marque footer</label><input type="text" name="settings[footer][brand]" value="{{ $settings['footer']['brand'] ?? '' }}"></div><div><label>Texte footer</label><input type="text" name="settings[footer][text]" value="{{ $settings['footer']['text'] ?? '' }}"></div></div>
            </div>
        </details>

        <div class="submit-bar">
            <span>Toutes les modifications s’appliquent à la page publique après sauvegarde.</span>
            <button type="submit" class="ui-btn ui-btn-primary"><i class="bi bi-check2"></i>Enregistrer la landing</button>
        </div>
    </form>
</div>

<template id="tpl-navigation">@include('platform.partials.landing-row-navigation', ['i' => '__INDEX__', 'item' => ['label' => '', 'anchor' => '', 'enabled' => true]])</template>
<template id="tpl-trust_items">@include('platform.partials.landing-row-icon-label', ['group' => 'trust_items', 'i' => '__INDEX__', 'item' => ['icon' => 'bi-check2', 'label' => '', 'enabled' => true]])</template>
<template id="tpl-hero_metrics">@include('platform.partials.landing-row-metric', ['i' => '__INDEX__', 'item' => ['label' => '', 'value' => '', 'enabled' => true]])</template>
<template id="tpl-journey_steps">@include('platform.partials.landing-row-journey-step', ['i' => '__INDEX__', 'item' => ['icon' => 'bi-check2', 'title' => '', 'body' => '', 'screen' => 'invitation', 'enabled' => true]])</template>
<template id="tpl-features">@include('platform.partials.landing-row-feature', ['i' => '__INDEX__', 'item' => ['icon' => 'bi-check2', 'title' => '', 'body' => '', 'enabled' => true]])</template>
<template id="tpl-plans">@include('platform.partials.landing-row-plan', ['i' => '__INDEX__', 'item' => ['name' => '', 'subtitle' => '', 'price' => '', 'items' => [], 'featured' => false, 'enabled' => true], 'lines' => $lines])</template>
<template id="tpl-security_items">@include('platform.partials.landing-row-icon-label', ['group' => 'security][items', 'i' => '__INDEX__', 'item' => ['icon' => 'bi-shield-check', 'label' => '', 'enabled' => true]])</template>
<template id="tpl-faqs">@include('platform.partials.landing-row-faq', ['i' => '__INDEX__', 'item' => ['question' => '', 'answer' => '', 'enabled' => true]])</template>

<script>
    document.querySelectorAll('[data-add]').forEach((button) => {
        button.addEventListener('click', () => {
            const key = button.dataset.add;
            const container = document.querySelector(`[data-repeater="${key}"]`);
            const template = document.getElementById(`tpl-${key}`);
            if (!container || !template) return;
            const index = Date.now();
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', index));
        });
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-row]');
        if (button) button.closest('.row-card')?.remove();
    });
</script>
@endsection
