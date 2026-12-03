@extends('scan.layout')

@section('title', 'Votre mot de passe')

@section('content')
<main class="wrap" style="display:flex; flex-direction:column; justify-content:center;">
    <h1>Choisissez votre mot de passe</h1>
    <p class="muted" style="margin:0 0 24px">Le mot de passe reçu était provisoire. Choisissez-en un personnel, d’au moins 8 caractères.</p>

    @if($errors->any())<div class="error">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('scan.password.update') }}" novalidate>
        @csrf
        @method('PUT')
        <div class="field">
            <label for="password">Nouveau mot de passe</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required autofocus>
        </div>
        <div class="field">
            <label for="password_confirmation">Confirmer</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn" style="margin-top:8px">Enregistrer</button>
    </form>
    <form method="POST" action="{{ route('scan.logout') }}" style="margin-top:14px; text-align:center">@csrf<button class="link-btn" type="submit">Se déconnecter</button></form>
</main>
@endsection
