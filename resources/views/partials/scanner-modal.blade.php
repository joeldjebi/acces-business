{{--
    Fenêtre « Nouveau scanner » (Utilisateurs et onglet Accueil d'un événement).
    Variables : $smsCredits, et soit $fixedEvent (événement imposé), soit $events (choix multiple).
--}}
<div class="modal fade" id="scannerModal" tabindex="-1" aria-labelledby="scannerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('scanners.store') }}" novalidate>
                @csrf
                <div class="ui-card-head has-border">
                    <div><h2 id="scannerModalLabel">Nouveau scanner</h2><p>Il pourra scanner les invitations depuis son téléphone, sans accès à la console.</p></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="ui-card-body">
                    @if($errors->hasAny(['name', 'phone', 'email', 'channel']))<div class="alert alert-danger small py-2">{{ $errors->first() }}</div>@endif
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="sc_name">Nom</label>
                            <input class="form-control" id="sc_name" name="name" value="{{ old('name') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="sc_phone">Téléphone (identifiant)</label>
                            <input class="form-control" id="sc_phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" placeholder="07 00 00 00 00" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="sc_email">Email <span class="text-muted fw-normal">(facultatif en SMS)</span></label>
                            <input class="form-control" id="sc_email" name="email" type="email" value="{{ old('email') }}">
                        </div>
                        <div class="col-12">
                            <span class="form-label d-block">Envoyer ses accès par</span>
                            <div class="ui-segmented" role="radiogroup" style="display:grid; grid-template-columns:repeat(3,1fr)">
                                @foreach(['email' => 'Email', 'sms' => 'SMS', 'both' => 'Email + SMS'] as $value => $label)
                                    @php $needsSms = $value !== 'email'; @endphp
                                    <label @class(['m-0 text-center', 'is-active' => old('channel', 'email') === $value]) style="cursor:pointer; {{ $needsSms && $smsCredits < 1 ? 'opacity:.4; cursor:not-allowed' : '' }}">
                                        <input type="radio" name="channel" value="{{ $value }}" class="d-none" @checked(old('channel', 'email') === $value) @disabled($needsSms && $smsCredits < 1)>{{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            <div class="form-text">Un mot de passe provisoire est généré ; il devra être changé à la première connexion. {{ $smsCredits }} crédit(s) SMS · 1 SMS = 1 crédit.</div>
                        </div>
                        @isset($fixedEvent)
                            <input type="hidden" name="event_ids[]" value="{{ $fixedEvent->id }}">
                        @else
                            <div class="col-12">
                                <span class="form-label d-block">Événements autorisés</span>
                                @forelse($events as $ev)
                                    <label class="form-check d-flex gap-2 align-items-center mb-1"><input class="form-check-input mt-0" type="checkbox" name="event_ids[]" value="{{ $ev->id }}" @checked(in_array($ev->id, (array) old('event_ids', []))) > {{ $ev->titre }} <span class="text-muted small">· {{ $ev->date_debut?->format('d/m/Y') }}</span></label>
                                @empty
                                    <div class="text-muted small">Aucun événement à venir. Vous pourrez l’autoriser plus tard depuis l’onglet « Accueil » d’un événement.</div>
                                @endforelse
                            </div>
                        @endisset
                    </div>
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="ui-btn ui-btn-ghost" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="ui-btn ui-btn-primary">Créer et envoyer les accès</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@push('scripts')
<script>
    document.querySelectorAll('#scannerModal input[name="channel"]').forEach((input) => input.addEventListener('change', () => {
        document.querySelectorAll('#scannerModal input[name="channel"]').forEach((i) => i.closest('label').classList.toggle('is-active', i.checked));
    }));
    @if($errors->hasAny(['name', 'phone', 'email', 'channel']))
        bootstrap.Modal.getOrCreateInstance(document.getElementById('scannerModal')).show();
    @endif
</script>
@endpush
