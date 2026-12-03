@extends('scan.layout')

@section('title', 'Mes événements')

@push('styles')
<style>
    .event { align-items: center; border: 1px solid var(--line); border-radius: 18px; color: var(--ink); display: grid; gap: 14px; grid-template-columns: 56px minmax(0, 1fr) auto; margin-bottom: 12px; padding: 14px; }
    .event:hover { background: var(--soft); color: var(--ink); }
    .cal { background: #fff; border-radius: 12px; box-shadow: 0 0 0 1px var(--line), 0 2px 6px rgba(0, 0, 0, .05); display: flex; flex-direction: column-reverse; padding: 5px 0 6px; text-align: center; }
    .cal strong { font-size: 1.35rem; font-weight: 400; line-height: 1; }
    .cal span { color: #ff3b30; font-size: .62rem; font-weight: 600; text-transform: capitalize; }
    .event-title { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .event-meta { color: var(--muted); display: block; font-size: .84rem; margin-top: 2px; }
    .today { background: rgba(52, 199, 89, .14); border-radius: 980px; color: var(--green); font-size: .72rem; font-weight: 600; margin-left: 6px; padding: 2px 8px; }
    .empty { color: var(--muted); padding: 48px 10px; text-align: center; }
    .empty i { color: #c7c7cc; display: block; font-size: 2.4rem; margin-bottom: 8px; }
</style>
@endpush

@section('content')
<main class="wrap">
    <div class="top">
        <div class="brand"><span class="brand-mark"><i class="bi bi-qr-code-scan"></i></span>{{ auth()->user()->organization?->name }}</div>
        <form method="POST" action="{{ route('scan.logout') }}">@csrf<button class="link-btn" type="submit">Déconnexion</button></form>
    </div>
    <h1>Bonjour {{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->first() }}</h1>
    <p class="muted" style="margin:0 0 22px">Choisissez l’événement à scanner.</p>

    @if(session('success'))<div class="notice">{{ session('success') }}</div>@endif

    @forelse($events as $row)
        @php $event = $row['event']; $start = $event->date_debut?->locale('fr'); @endphp
        <a href="{{ route('scan.show', $event) }}" class="event">
            <div class="cal"><strong>{{ $start?->format('d') ?? '--' }}</strong><span>{{ $start?->translatedFormat('M') }}</span></div>
            <div>
                <span class="event-title">{{ $event->titre }}@if($start?->isToday())<span class="today">Aujourd’hui</span>@endif</span>
                <span class="event-meta">{{ $event->heure_debut ? substr($event->heure_debut, 0, 5) . ' · ' : '' }}{{ $event->lieu ?: $event->ville }}</span>
                <span class="event-meta">{{ $row['stats']['arrived'] }} / {{ $row['stats']['expected'] }} arrivés</span>
            </div>
            <i class="bi bi-chevron-right muted"></i>
        </a>
    @empty
        <div class="empty"><i class="bi bi-calendar-x"></i>Aucun événement à venir ne vous est attribué.<br>Contactez l’organisateur.</div>
    @endforelse
</main>
@endsection
