@extends('scan.layout')

@section('title', 'Connexion')

@section('content')
<main class="wrap" style="display:flex; flex-direction:column; justify-content:center;">
    <div class="brand" style="margin-bottom:28px"><span class="brand-mark"><i class="bi bi-qr-code-scan"></i></span>Accueil des invités</div>
    <h1>Scanner les invitations</h1>
    <p class="muted" style="margin:0 0 26px">Connectez-vous avec le numéro et le mot de passe reçus de l’organisateur.</p>

    @if($errors->any())<div class="error">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('scan.login.store') }}" novalidate>
        @csrf
        <div class="field">
            <label for="phone">Numéro de téléphone</label>
            <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="username" value="{{ old('phone') }}" placeholder="07 00 00 00 00" required autofocus>
        </div>
        <div class="field">
            <label for="password">Mot de passe</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn" style="margin-top:8px">Se connecter</button>
    </form>
</main>
@endsection
