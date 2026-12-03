<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Devise;
use App\Models\EventRegistration;
use App\Models\TypeTarification;
use App\Models\User;
use App\Models\Visibilite;
use App\Support\EventCapacity;
use App\Support\SaasUsage;
use App\Support\InvitationExperience;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    public function geocodeLocation(Request $request)
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $location = trim($validated['q']);
        try {
            $result = Cache::remember('event-geocode:v2:' . sha1(mb_strtolower($location)), now()->addDays(30), function () use ($location) {
                $response = Http::acceptJson()
                    ->withHeaders([
                        'User-Agent' => config('app.name', 'Acces Business') . ' (' . config('app.url') . ')',
                    ])
                    ->timeout(8)
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'q' => $location,
                        'format' => 'jsonv2',
                        'limit' => 5,
                        'addressdetails' => 1,
                    ]);

                if (!$response->successful() || empty($response->json())) {
                    return null;
                }

                return collect($response->json())
                    ->map(fn ($place) => [
                        'latitude' => (float) $place['lat'],
                        'longitude' => (float) $place['lon'],
                        'display_name' => $place['display_name'] ?? $location,
                        'name' => $place['name'] ?? strtok($place['display_name'] ?? $location, ','),
                    ])
                    ->values()
                    ->all();
            });
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Le service de localisation est momentanément indisponible.',
            ], 503);
        }

        if (empty($result)) {
            return response()->json(['message' => 'Lieu introuvable. Précisez davantage le nom du lieu.'], 404);
        }

        return response()->json(['results' => $result]);
    }

    /**
     * Affiche la liste des événements
     */
    public function index(Request $request)
    {
        $query = Event::with(['category', 'user', 'visibilite', 'typeTarification', 'devise'])
            ->withCount('registrations')
            ->forOrganization();

        // Filtre par recherche (titre)
        if ($request->filled('search')) {
            $query->where('titre', 'like', '%' . $request->search . '%');
        }

        // Filtre par statut
        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }

        // Filtre par catégorie
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Filtre par visibilité
        if ($request->filled('visibilite_id')) {
            $query->where('visibilite_id', $request->visibilite_id);
        }

        // Filtre par date de début
        if ($request->filled('date_from')) {
            $query->whereDate('date_debut', '>=', $request->date_from);
        }

        // Filtre par date de fin
        if ($request->filled('date_to')) {
            $query->whereDate('date_fin', '<=', $request->date_to);
        }

        // Filtre par créateur (si admin)
        if ($request->filled('user_id') && (auth()->user()->isSuperAdmin() || auth()->user()->isAdmin())) {
            $query->where('user_id', $request->user_id);
        }

        $events = $query->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        // Récupérer les données pour les filtres
        $categories = Category::whereNull('organization_id')->active()->orderBy('libelle')->get();
        $visibilites = Visibilite::active()->get();
        $users = User::where('organization_id', auth()->user()->organization_id)->get();
        $quota = SaasUsage::forOrganization(auth()->user()->organization);
        $statusCounts = Event::forOrganization()
            ->selectRaw('statut, count(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        return view('events.index', compact('events', 'categories', 'visibilites', 'users', 'quota', 'statusCounts'));
    }

    /**
     * Affiche le formulaire de création
     */
    public function create()
    {
        if (!SaasUsage::canAdd(auth()->user()->organization, 'events')) {
            return redirect()->route('events.index')
                ->with('error', SaasUsage::limitMessage(auth()->user()->organization, 'events'));
        }

        $categories = Category::whereNull('organization_id')->active()->orderBy('libelle')->get();
        $devises = Devise::whereNull('organization_id')->active()->orderBy('libelle')->get();
        $typeTarifications = TypeTarification::active()->get();
        $visibilites = Visibilite::active()->get();
        $countries = Country::whereNull('organization_id')->active()->orderBy('nom')->get();
        $cities = City::whereNull('organization_id')->active()->with('country')->orderBy('nom')->get();

        return view('events.create', compact('categories', 'devises', 'typeTarifications', 'visibilites', 'countries', 'cities'));
    }

    /**
     * Stocke un nouvel événement
     */
    public function store(Request $request)
    {
        $this->normalizeEventDateTimes($request);

        $validated = $request->validate([
            'draft_event_id' => ['nullable', Rule::exists('events', 'id')->where(fn ($query) => $query->where('organization_id', auth()->user()->organization_id))],
            'titre' => 'required|string|max:255',
            'description' => 'nullable|string',
            'video_url' => 'nullable|url|max:500',
            'programme_pdf' => 'nullable|file|mimes:pdf|max:10240',
            'social_links' => 'nullable|array',
            'social_links.*.label' => 'nullable|required_with:social_links.*.url|string|max:100',
            'social_links.*.url' => 'nullable|required_with:social_links.*.label|url|max:1000',
            'category_id' => ['required', Rule::exists('categories', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'date_debut' => 'required|date',
            'heure_debut' => 'required',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'heure_fin' => 'required',
            'fuseau_horaire' => 'nullable|string',
            'lieu' => 'nullable|string|max:255',
            'adresse_complete' => 'nullable|string',
            'ville' => 'nullable|string|max:255',
            'code_postal' => 'nullable|string|max:20',
            'pays' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'lien_google_map' => 'nullable|url',
            'organisateur' => 'nullable|string|max:255',
            'email_contact' => 'nullable|email',
            'telephone' => 'nullable|string|max:20',
            'site_web' => 'nullable|url',
            'statut' => ['required', Rule::in(['brouillon', 'publie'])],
            'visibilite_id' => 'required|exists:visibilites,id',
            'date_publication' => 'nullable|date',
            'capacite_maximale' => 'nullable|integer|min:1',
            'inscription_requise' => 'boolean',
            'date_limite_inscription' => 'nullable|date',
            'type_tarification_id' => 'required|exists:type_de_tarifications,id',
            'prix' => ['nullable', 'numeric', 'min:0', Rule::requiredIf(fn () => $this->isPaidTarification($request->input('type_tarification_id')))],
            'devise_id' => ['nullable', Rule::requiredIf(fn () => $this->isPaidTarification($request->input('type_tarification_id'))), Rule::exists('devises', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'tags' => 'nullable|string|max:255',
            'notes_internes' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'invitation_experience' => 'nullable|array',
            'invitation_experience.template' => ['nullable', Rule::in(InvitationExperience::eventTemplateOptions())],
            'invitation_experience.music' => ['nullable', Rule::in(InvitationExperience::eventMusicOptions())],
            'invitation_experience.music_title' => 'nullable|string|max:120',
        ]);

        $this->validateEventChronology($validated);
        $validated = $this->normalizeEventLinks($this->normalizePricing($validated));

        $draft = null;
        if ($request->filled('draft_event_id')) {
            $draft = Event::where('id', $request->draft_event_id)
                ->forOrganization()
                ->where('user_id', auth()->id())
                ->where('statut', 'brouillon')
                ->first();
        }

        $validated['invitation_experience'] = InvitationExperience::sanitizeEventChoice($validated['invitation_experience'] ?? null, auth()->user()->organization, $draft, $request);

        unset($validated['draft_event_id']);

        if (!$draft && !SaasUsage::canAdd(auth()->user()->organization, 'events')) {
            throw ValidationException::withMessages([
                'titre' => SaasUsage::limitMessage(auth()->user()->organization, 'events'),
            ]);
        }

        // Génération du slug
        $validated['slug'] = Str::slug($validated['titre'] . '-' . time());

        // Gestion de l'image
        if ($request->hasFile('image')) {
            if ($draft && $draft->image) {
                $this->deleteEventImage($draft->image);
            }

            $validated['image'] = $this->storeEventImage($request->file('image'));
        }

        if ($request->hasFile('programme_pdf')) {
            if ($draft && $draft->programme_pdf) {
                $this->deleteEventProgramme($draft->programme_pdf);
            }

            $validated['programme_pdf'] = $this->storeEventProgramme($request->file('programme_pdf'));
        }

        // Ajout de l'utilisateur créateur
        $validated['organization_id'] = auth()->user()->organization_id;
        $validated['user_id'] = auth()->id();

        if ($draft) {
            $draft->update($validated);
        } else {
            Event::create($validated);
        }

        return redirect()->route('events.index')
            ->with('success', 'Événement créé avec succès.');
    }

    public function saveDraft(Request $request)
    {
        $this->normalizeEventDateTimes($request);

        $validated = $request->validate([
            'draft_event_id' => ['nullable', Rule::exists('events', 'id')->where(fn ($query) => $query->where('organization_id', auth()->user()->organization_id))],
            'titre' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'video_url' => 'nullable|url|max:500',
            'programme_pdf' => 'nullable|file|mimes:pdf|max:10240',
            'social_links' => 'nullable|array',
            'social_links.*.label' => 'nullable|required_with:social_links.*.url|string|max:100',
            'social_links.*.url' => 'nullable|required_with:social_links.*.label|url|max:1000',
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'date_debut' => 'nullable|date',
            'heure_debut' => 'nullable',
            'date_fin' => 'nullable|date',
            'heure_fin' => 'nullable',
            'fuseau_horaire' => 'nullable|string',
            'lieu' => 'nullable|string|max:255',
            'adresse_complete' => 'nullable|string',
            'ville' => 'nullable|string|max:255',
            'code_postal' => 'nullable|string|max:20',
            'pays' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'lien_google_map' => 'nullable|url',
            'organisateur' => 'nullable|string|max:255',
            'email_contact' => 'nullable|email',
            'telephone' => 'nullable|string|max:20',
            'site_web' => 'nullable|url',
            'statut' => ['nullable', Rule::in(['brouillon', 'publie', 'annule', 'termine', 'reporte'])],
            'visibilite_id' => 'nullable|exists:visibilites,id',
            'date_publication' => 'nullable|date',
            'capacite_maximale' => 'nullable|integer|min:1',
            'inscription_requise' => 'nullable|boolean',
            'date_limite_inscription' => 'nullable|date',
            'type_tarification_id' => 'nullable|exists:type_de_tarifications,id',
            'prix' => 'nullable|numeric|min:0',
            'devise_id' => ['nullable', Rule::exists('devises', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'tags' => 'nullable|string|max:255',
            'notes_internes' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'invitation_experience' => 'nullable|array',
            'invitation_experience.template' => ['nullable', Rule::in(InvitationExperience::eventTemplateOptions())],
            'invitation_experience.music' => ['nullable', Rule::in(InvitationExperience::eventMusicOptions())],
            'invitation_experience.music_title' => 'nullable|string|max:120',
        ]);

        $validated = $this->normalizeEventLinks($this->normalizePricing($validated));

        $draft = null;
        if ($request->filled('draft_event_id')) {
            $draft = Event::where('id', $request->draft_event_id)
                ->forOrganization()
                ->where('user_id', auth()->id())
                ->where('statut', 'brouillon')
                ->first();
        }

        if (!$draft && !SaasUsage::canAdd(auth()->user()->organization, 'events')) {
            throw ValidationException::withMessages([
                'draft' => SaasUsage::limitMessage(auth()->user()->organization, 'events'),
            ]);
        }

        $data = $this->draftPayload($validated, $draft);
        if (array_key_exists('invitation_experience', $validated)) {
            $data['invitation_experience'] = InvitationExperience::sanitizeEventChoice($validated['invitation_experience'], auth()->user()->organization, $draft, $request);
        }

        if ($request->hasFile('image')) {
            if ($draft && $draft->image) {
                $this->deleteEventImage($draft->image);
            }

            $data['image'] = $this->storeEventImage($request->file('image'));
        }

        if ($request->hasFile('programme_pdf')) {
            if ($draft && $draft->programme_pdf) {
                $this->deleteEventProgramme($draft->programme_pdf);
            }

            $data['programme_pdf'] = $this->storeEventProgramme($request->file('programme_pdf'));
        }

        if ($draft) {
            $draft->update($data);
        } else {
            $draft = Event::create($data);
        }

        return response()->json([
            'id' => $draft->id,
            'saved_at' => now()->format('H:i'),
        ]);
    }

    private function storeEventImage(UploadedFile $image): string
    {
        $directory = public_path('uploads/events');

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw ValidationException::withMessages([
                'image' => 'Le dossier public/uploads/events n’a pas pu être créé.',
            ]);
        }

        $extension = strtolower($image->getClientOriginalExtension() ?: $image->extension() ?: 'jpg');
        $filename = Str::random(40) . '.' . $extension;
        $path = 'uploads/events/' . $filename;

        $image->move($directory, $filename);
        @chmod(public_path($path), 0664);

        if (!is_file(public_path($path))) {
            throw ValidationException::withMessages([
                'image' => 'L’image n’a pas pu être enregistrée dans public/uploads/events.',
            ]);
        }

        return $path;
    }

    private function deleteEventImage(?string $path): void
    {
        if (!$path) {
            return;
        }

        $path = ltrim($path, '/');

        if (str_starts_with($path, 'uploads/')) {
            $fullPath = public_path($path);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
            return;
        }

        if (str_starts_with($path, 'storage/')) {
            $publicStoragePath = public_path($path);
            if (is_file($publicStoragePath)) {
                @unlink($publicStoragePath);
            }

            $path = substr($path, strlen('storage/'));
        }

        Storage::disk('public')->delete($path);
    }

    private function storeEventProgramme(UploadedFile $file): string
    {
        $directory = public_path('uploads/events/programmes');

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw ValidationException::withMessages([
                'programme_pdf' => 'Le dossier des programmes d’événement n’a pas pu être créé.',
            ]);
        }

        $filename = Str::random(40) . '.pdf';
        $path = 'uploads/events/programmes/' . $filename;
        $file->move($directory, $filename);
        @chmod(public_path($path), 0664);

        if (!is_file(public_path($path))) {
            throw ValidationException::withMessages([
                'programme_pdf' => 'Le déroulé de l’événement n’a pas pu être enregistré.',
            ]);
        }

        return $path;
    }

    private function deleteEventProgramme(?string $path): void
    {
        if (!$path || !str_starts_with(ltrim($path, '/'), 'uploads/events/programmes/')) {
            return;
        }

        $fullPath = public_path(ltrim($path, '/'));
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function draftPayload(array $validated, ?Event $draft = null): array
    {
        unset($validated['draft_event_id'], $validated['image'], $validated['programme_pdf']);

        $value = fn (string $key, mixed $fallback = null) => array_key_exists($key, $validated)
            ? $validated[$key]
            : $fallback;

        $categoryId = $value('category_id', $draft?->category_id) ?? Category::whereNull('organization_id')->active()->value('id');
        $visibiliteId = $value('visibilite_id', $draft?->visibilite_id) ?? Visibilite::active()->value('id');
        $typeTarificationId = $value('type_tarification_id', $draft?->type_tarification_id) ?? TypeTarification::active()->value('id');

        if (!$categoryId || !$visibiliteId || !$typeTarificationId) {
            throw ValidationException::withMessages([
                'draft' => 'Ajoutez au moins une catégorie, une visibilité et un type de tarification avant de sauvegarder un brouillon.',
            ]);
        }

        $title = trim((string) ($validated['titre'] ?? '')) ?: ($draft?->titre ?: 'Brouillon sans titre');
        $dateDebut = $validated['date_debut'] ?? $draft?->date_debut?->toDateString() ?? now()->toDateString();
        $dateFin = $validated['date_fin'] ?? $draft?->date_fin?->toDateString() ?? $dateDebut;

        $payload = [
            'organization_id' => auth()->user()->organization_id,
            'titre' => $title,
            'description' => $value('description', $draft?->description),
            'video_url' => $value('video_url', $draft?->video_url),
            'social_links' => $value('social_links', $draft?->social_links),
            'category_id' => $categoryId,
            'date_debut' => $dateDebut,
            'heure_debut' => $value('heure_debut', $draft?->heure_debut) ?? '00:00',
            'date_fin' => $dateFin,
            'heure_fin' => $value('heure_fin', $draft?->heure_fin) ?? '00:00',
            'fuseau_horaire' => $value('fuseau_horaire', $draft?->fuseau_horaire),
            'lieu' => $value('lieu', $draft?->lieu),
            'adresse_complete' => $value('adresse_complete', $draft?->adresse_complete),
            'ville' => $value('ville', $draft?->ville),
            'code_postal' => $value('code_postal', $draft?->code_postal),
            'pays' => $value('pays', $draft?->pays),
            'latitude' => $value('latitude', $draft?->latitude),
            'longitude' => $value('longitude', $draft?->longitude),
            'lien_google_map' => $value('lien_google_map', $draft?->lien_google_map),
            'organisateur' => $value('organisateur', $draft?->organisateur),
            'email_contact' => $value('email_contact', $draft?->email_contact),
            'telephone' => $value('telephone', $draft?->telephone),
            'site_web' => $value('site_web', $draft?->site_web),
            'statut' => 'brouillon',
            'visibilite_id' => $visibiliteId,
            'date_publication' => $value('date_publication', $draft?->date_publication),
            'capacite_maximale' => $value('capacite_maximale', $draft?->capacite_maximale),
            'inscription_requise' => array_key_exists('inscription_requise', $validated)
                ? (bool) $validated['inscription_requise']
                : (bool) ($draft?->inscription_requise ?? false),
            'date_limite_inscription' => $value('date_limite_inscription', $draft?->date_limite_inscription),
            'type_tarification_id' => $typeTarificationId,
            'prix' => $value('prix', $draft?->prix),
            'devise_id' => $value('devise_id', $draft?->devise_id),
            'tags' => $value('tags', $draft?->tags),
            'notes_internes' => $value('notes_internes', $draft?->notes_internes),
            'user_id' => auth()->id(),
        ];

        if (!$draft || $draft->titre !== $title) {
            $payload['slug'] = Str::slug($title . '-' . ($draft?->id ?? time()));
        }

        return $payload;
    }

    /**
     * Affiche un événement
     */
    public function show(Event $event)
    {
        $event->load(['category', 'user', 'visibilite', 'typeTarification', 'devise']);

        // Vérifier l'accès selon la visibilité
        $visibilite = $event->visibilite->libelle;

        if ($visibilite === 'Public') {
            // Public : accessible à tous
            $event->incrementViews();
            return view('events.show', compact('event'));
        } elseif ($visibilite === 'Privé') {
            // Privé : nécessite authentification
            if (!auth()->check()) {
                return redirect()->route('login')
                    ->with('error', 'Vous devez être connecté pour accéder à cet événement.');
            }
            $event->incrementViews();
            return view('events.show', compact('event'));
        } elseif ($visibilite === 'Sur invitation') {
            // Sur invitation : nécessite un lien d'accès ou authentification admin
            if (!auth()->check()) {
                return redirect()->route('login')
                    ->with('error', 'Cet événement est sur invitation uniquement.');
            }

            // Les admins peuvent toujours voir
            $user = auth()->user();
            if ($user->isSuperAdmin() || $user->isAdmin() || $user->id === $event->user_id) {
                $event->incrementViews();
                return view('events.show', compact('event'));
            }

            // Vérifier si l'utilisateur a un lien d'accès valide
            $hasAccess = \App\Models\EventAccessLink::where('event_id', $event->id)
                ->forOrganization($event->organization_id)
                ->where('email_destinataire', $user->email)
                ->exists();

            if (!$hasAccess) {
                return redirect()->route('dashboard')
                    ->with('error', 'Vous n\'avez pas accès à cet événement.');
            }
        }

        $event->incrementViews();
        return view('events.show', compact('event'));
    }

    /**
     * Affiche le formulaire d'édition
     */
    public function edit(Event $event)
    {
        $categories = Category::whereNull('organization_id')->active()->orderBy('libelle')->get();
        $devises = Devise::whereNull('organization_id')->active()->orderBy('libelle')->get();
        $typeTarifications = TypeTarification::active()->get();
        $visibilites = Visibilite::active()->get();
        $countries = Country::whereNull('organization_id')->active()->orderBy('nom')->get();
        $cities = City::whereNull('organization_id')->active()->with('country')->orderBy('nom')->get();

        return view('events.edit', compact('event', 'categories', 'devises', 'typeTarifications', 'visibilites', 'countries', 'cities'));
    }

    /**
     * Met à jour un événement
     */
    public function update(Request $request, Event $event)
    {
        $this->normalizeEventDateTimes($request);

        $validated = $request->validate([
            'titre' => 'required|string|max:255',
            'description' => 'nullable|string',
            'video_url' => 'nullable|url|max:500',
            'programme_pdf' => 'nullable|file|mimes:pdf|max:10240',
            'social_links' => 'nullable|array',
            'social_links.*.label' => 'nullable|required_with:social_links.*.url|string|max:100',
            'social_links.*.url' => 'nullable|required_with:social_links.*.label|url|max:1000',
            'category_id' => ['required', Rule::exists('categories', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'date_debut' => 'required|date',
            'heure_debut' => 'required',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'heure_fin' => 'required',
            'fuseau_horaire' => 'nullable|string',
            'lieu' => 'nullable|string|max:255',
            'adresse_complete' => 'nullable|string',
            'ville' => 'nullable|string|max:255',
            'code_postal' => 'nullable|string|max:20',
            'pays' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'lien_google_map' => 'nullable|url',
            'organisateur' => 'nullable|string|max:255',
            'email_contact' => 'nullable|email',
            'telephone' => 'nullable|string|max:20',
            'site_web' => 'nullable|url',
            'statut' => ['required', Rule::in(['brouillon', 'publie'])],
            'visibilite_id' => 'required|exists:visibilites,id',
            'date_publication' => 'nullable|date',
            // La capacité ne peut pas descendre sous les places déjà attribuées (invités et inscrits non absents)
            'capacite_maximale' => ['nullable', 'integer', 'min:1', function ($attribute, $value, $fail) use ($event) {
                $occupied = EventCapacity::occupied($event);
                if ($value !== null && (int) $value < $occupied) {
                    $fail("{$occupied} place(s) sont déjà attribuées (invités et inscrits) : la capacité ne peut pas être inférieure.");
                }
            }],
            'inscription_requise' => 'boolean',
            'date_limite_inscription' => 'nullable|date',
            'type_tarification_id' => 'required|exists:type_de_tarifications,id',
            'prix' => ['nullable', 'numeric', 'min:0', Rule::requiredIf(fn () => $this->isPaidTarification($request->input('type_tarification_id')))],
            'devise_id' => ['nullable', Rule::requiredIf(fn () => $this->isPaidTarification($request->input('type_tarification_id'))), Rule::exists('devises', 'id')->where(fn ($query) => $query->whereNull('organization_id'))],
            'tags' => 'nullable|string|max:255',
            'notes_internes' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'invitation_experience' => 'nullable|array',
            'invitation_experience.template' => ['nullable', Rule::in(InvitationExperience::eventTemplateOptions())],
            'invitation_experience.music' => ['nullable', Rule::in(InvitationExperience::eventMusicOptions())],
            'invitation_experience.music_title' => 'nullable|string|max:120',
        ]);

        $this->validateEventChronology($validated);
        $validated = $this->normalizeEventLinks($this->normalizePricing($validated));

        // Génération du slug si le titre a changé
        if ($event->titre !== $validated['titre']) {
            $validated['slug'] = Str::slug($validated['titre'] . '-' . time());
        }

        // Gestion de l'image
        if ($request->hasFile('image')) {
            // Supprimer l'ancienne image
            if ($event->image) {
                $this->deleteEventImage($event->image);
            }
            $validated['image'] = $this->storeEventImage($request->file('image'));
        }

        if ($request->hasFile('programme_pdf')) {
            if ($event->programme_pdf) {
                $this->deleteEventProgramme($event->programme_pdf);
            }

            $validated['programme_pdf'] = $this->storeEventProgramme($request->file('programme_pdf'));
        }

        if (array_key_exists('invitation_experience', $validated)) {
            $validated['invitation_experience'] = InvitationExperience::sanitizeEventChoice($validated['invitation_experience'], $event->organization, $event, $request);
        }

        $event->update($validated);

        return redirect()->route('events.index')
            ->with('success', 'Événement mis à jour avec succès.');
    }

    private function normalizeEventDateTimes(Request $request): void
    {
        $normalized = [];

        foreach (['debut', 'fin'] as $suffix) {
            $value = $request->input('date_' . $suffix . '_at');
            if (!$value) {
                continue;
            }

            try {
                $dateTime = Carbon::createFromFormat('Y-m-d\\TH:i', $value);
                $normalized['date_' . $suffix] = $dateTime->toDateString();
                $normalized['heure_' . $suffix] = $dateTime->format('H:i');
            } catch (\Throwable) {
                // La validation Laravel retournera un message sur la date invalide.
            }
        }

        if ($normalized) {
            $request->merge($normalized);
        }
    }

    private function isPaidTarification(mixed $typeTarificationId): bool
    {
        return TypeTarification::whereKey($typeTarificationId)
            ->whereRaw('LOWER(libelle) = ?', ['payant'])
            ->exists();
    }

    private function normalizePricing(array $validated): array
    {
        if (!$this->isPaidTarification($validated['type_tarification_id'] ?? null)) {
            $validated['prix'] = null;
            $validated['devise_id'] = null;
        }

        return $validated;
    }

    private function normalizeEventLinks(array $validated): array
    {
        if (!array_key_exists('social_links', $validated)) {
            return $validated;
        }

        $validated['social_links'] = collect($validated['social_links'] ?? [])
            ->filter(fn ($link) => filled($link['label'] ?? null) && filled($link['url'] ?? null))
            ->map(fn ($link) => [
                'label' => trim($link['label']),
                'url' => trim($link['url']),
            ])
            ->values()
            ->all();

        return $validated;
    }

    private function validateEventChronology(array $validated): void
    {
        $start = Carbon::parse($validated['date_debut'] . ' ' . $validated['heure_debut']);
        $end = Carbon::parse($validated['date_fin'] . ' ' . $validated['heure_fin']);

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages([
                'date_fin' => 'La date et l’heure de fin doivent être postérieures à la date et l’heure de début.',
            ]);
        }
    }

    /**
     * Supprime un événement
     */
    public function destroy(Event $event)
    {
        // Supprimer l'image si elle existe
        if ($event->image) {
            $this->deleteEventImage($event->image);
        }

        if ($event->programme_pdf) {
            $this->deleteEventProgramme($event->programme_pdf);
        }

        $event->delete();

        return redirect()->route('events.index')
            ->with('success', 'Événement supprimé avec succès.');
    }

    public function destroyAll()
    {
        abort_unless(auth()->user()->isSuperAdmin() || auth()->user()->isAdmin(), 403);

        $eventIds = Event::withTrashed()->forOrganization()->pluck('id');

        if ($eventIds->isEmpty()) {
            return redirect()->route('events.index')
                ->with('success', 'Aucun événement à supprimer.');
        }

        $imagePaths = Event::withTrashed()
            ->forOrganization()
            ->whereNotNull('image')
            ->pluck('image')
            ->filter()
            ->values();

        $programmePaths = Event::withTrashed()
            ->forOrganization()
            ->whereNotNull('programme_pdf')
            ->pluck('programme_pdf')
            ->filter()
            ->values();

        $qrCodePaths = EventRegistration::whereIn('event_id', $eventIds)
            ->whereNotNull('qr_code_path')
            ->pluck('qr_code_path')
            ->filter()
            ->values();

        DB::transaction(function () use ($eventIds) {
            Event::withTrashed()
                ->forOrganization()
                ->whereIn('id', $eventIds)
                ->forceDelete();
        });

        $imagePaths->unique()->each(fn ($path) => $this->deleteEventImage($path));
        $programmePaths->unique()->each(fn ($path) => $this->deleteEventProgramme($path));

        if ($qrCodePaths->isNotEmpty()) {
            Storage::disk('public')->delete($qrCodePaths->unique()->values()->all());
        }

        return redirect()->route('events.index')
            ->with('success', $eventIds->count() . ' événement(s) et leurs éléments liés ont été supprimés.');
    }
}
