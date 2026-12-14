@extends('layouts.app')

@section('title', 'Administrateurs')

@push('styles')
<style>
    .admins-page { display: grid; gap: 22px; margin: 0 auto; max-width: 880px; }
    .admin-row { align-items: center; display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr) auto; padding: 14px 24px; }
    .admin-row + .admin-row { border-top: 1px solid var(--app-line); }
    .credentials { background: rgba(52, 199, 89, .1); border-radius: 14px; display: flex; gap: 12px; padding: 14px 16px; }
    .credentials > i { color: var(--app-green); font-size: 1.2rem; }
    .credentials strong { color: var(--app-ink); display: block; font-size: .9rem; }
    .credentials span { display: block; font-size: .85rem; margin-top: 3px; }
    .credentials code { background: #fff; border-radius: 8px; color: var(--app-ink); font-size: .95rem; padding: 2px 8px; user-select: all; }
</style>
@endpush

@section('content')
<div class="admins-page">
    <x-app.page-header title="Administrateurs" subtitle="Comptes ayant accès à l’administration de la plateforme. Seul le super administrateur peut en ajouter ou en retirer.">
        @if($isOwner)
            <x-slot:actions>
                <button type="button" class="ui-btn ui-btn-primary" data-bs-toggle="modal" data-bs-target="#adminModal"><i class="bi bi-person-plus"></i>Nouvel administrateur</button>
            </x-slot:actions>
        @endif
    </x-app.page-header>

    @if($created = session('admin_password'))
        <div class="credentials" role="status">
            <i class="bi bi-key-fill"></i>
            <div>
                <strong>Accès de {{ $created['name'] }}</strong>
                <span>Email : {{ $created['email'] }} · Mot de passe : <code>{{ $created['password'] }}</code></span>
                <span class="text-muted">{{ $created['sent'] ? 'Envoyé aussi par email.' : 'L’email n’a pas pu partir : transmettez ce mot de passe vous-même.' }} Il ne sera plus affiché.</span>
            </div>
        </div>
    @endif

    <section class="ui-card" style="overflow:hidden">
        <div class="ui-card-head has-border"><div><h2>Équipe plateforme</h2><p>{{ $admins->count() }} administrateur(s)</p></div></div>
        @foreach($admins as $admin)
            <div class="admin-row">
                <div class="ui-person">
                    <span @class(['ui-avatar', 'gold' => $admin->is_platform_owner])>{{ strtoupper(mb_substr($admin->name, 0, 1)) }}</span>
                    <div>
                        <strong>
                            {{ $admin->name }}
                            @if($admin->is_platform_owner)<span class="ui-pill gold ms-1"><i class="bi bi-shield-lock"></i>Super administrateur</span>@endif
                            @if($admin->id === auth()->id())<span class="ui-pill ms-1">Vous</span>@endif
                        </strong>
                        <small>{{ $admin->email }} · depuis le {{ $admin->created_at?->format('d/m/Y') }}</small>
                    </div>
                </div>
                <div class="ui-actions">
                    @if($admin->is_platform_owner)
                        <span class="text-muted small" title="Ce compte ne peut être ni modifié ni supprimé"><i class="bi bi-lock"></i> Protégé</span>
                    @elseif($isOwner)
                        <form method="POST" action="{{ route('platform.admins.password', $admin) }}" data-confirm-title="Nouveau mot de passe ?" data-confirm="Un nouveau mot de passe sera généré pour {{ $admin->name }} ; l’ancien ne fonctionnera plus." data-confirm-button="Générer" data-confirm-tone="primary">
                            @csrf
                            <button type="submit" class="ui-icon-btn" title="Nouveau mot de passe" aria-label="Nouveau mot de passe pour {{ $admin->name }}"><i class="bi bi-key"></i></button>
                        </form>
                        <form method="POST" action="{{ route('platform.admins.destroy', $admin) }}" data-confirm-title="Retirer {{ $admin->name }} ?" data-confirm="Il n’aura plus accès à l’administration de la plateforme." data-confirm-button="Retirer">
                            @csrf @method('DELETE')
                            <button type="submit" class="ui-icon-btn danger" title="Retirer" aria-label="Retirer {{ $admin->name }}"><i class="bi bi-person-dash"></i></button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </section>
</div>

@if($isOwner)
<div class="modal fade" id="adminModal" tabindex="-1" aria-labelledby="adminModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('platform.admins.store') }}" novalidate>
                @csrf
                <div class="ui-card-head has-border">
                    <div><h2 id="adminModalLabel">Nouvel administrateur</h2><p>Un mot de passe est généré et envoyé par email.</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="ui-card-body">
                    @if($errors->hasAny(['name', 'email']))<div class="alert alert-danger small py-2">{{ $errors->first() }}</div>@endif
                    <label class="form-label" for="admin_name">Nom</label>
                    <input class="form-control mb-3" id="admin_name" name="name" value="{{ old('name') }}" required maxlength="120">
                    <label class="form-label" for="admin_email">Email</label>
                    <input class="form-control" id="admin_email" name="email" type="email" value="{{ old('email') }}" required>
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="ui-btn ui-btn-primary">Créer l’administrateur</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
@if($isOwner && $errors->hasAny(['name', 'email']))
<script>bootstrap.Modal.getOrCreateInstance(document.getElementById('adminModal')).show();</script>
@endif
@endpush
