<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAccessLink;
use App\Models\Organization;
use App\Services\InvitationCardService;
use App\Services\MailjetService;
use App\Support\EventCapacity;
use App\Support\SaasUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class EventAccessController extends Controller
{
    protected $mailjetService;
    protected $invitationCardService;

    public function __construct(MailjetService $mailjetService, InvitationCardService $invitationCardService)
    {
        $this->mailjetService = $mailjetService;
        $this->invitationCardService = $invitationCardService;
    }

    /**
     * Affiche le formulaire d'envoi de lien d'accès (admin)
     */
    public function showSendLinkForm(Request $request, Event $event)
    {
        $event->load(['visibilite']);
        
        // Vérifier que l'événement nécessite un lien d'accès
        if (!in_array($event->visibilite->libelle, ['Privé', 'Sur invitation'])) {
            return redirect()->route('events.show', $event)
                ->with('error', 'Cet événement ne nécessite pas de lien d\'accès.');
        }

        $query = EventAccessLink::forOrganization($event->organization_id)
            ->where('event_id', $event->id);

        // Filtre par statut
        if ($request->filled('statut')) {
            if ($request->statut === 'utilise') {
                $query->whereNotNull('utilise_le');
            } elseif ($request->statut === 'envoye') {
                $query->whereNull('utilise_le');
            }
        }

        // Filtre : SMS non reçus (échec, crédits insuffisants ou jamais envoyé avec un numéro)
        if ($request->input('sms') === 'missing') {
            $query->whereNotNull('telephone')->where('telephone', '!=', '')
                ->where(fn ($q) => $q->whereNull('sms_status')->orWhereIn('sms_status', ['failed', 'no_credit']));
        }

        // Filtre par recherche email
        if ($request->filled('search')) {
            $query->where('email_destinataire', 'like', '%' . $request->search . '%');
        }

        // Filtre par date d'envoi
        if ($request->filled('date_from')) {
            $query->whereDate('envoye_le', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('envoye_le', '<=', $request->date_to);
        }

        $links = $query->orderBy('created_at', 'desc')
            ->paginate(10)
            ->withQueryString();

        $cardDesign = $this->invitationCardService->cardDesignForEvent($event);
        $quota = SaasUsage::forOrganization($event->organization);

        // SMS : crédits disponibles, modèle de la structure (ou proposé) et aperçu.
        $event->loadMissing('organization');
        $smsCredits = \App\Support\SmsCredits::remaining($event->organization);
        $smsTemplate = \App\Support\SmsTemplates::for($event->organization, 'invitation');
        $smsDefault = \App\Support\SmsTemplates::default('invitation');
        $brand = (($event->organization->settings ?? [])['branding']['brand_name'] ?? null) ?: $event->organization->name;
        $smsVars = [
            'structure' => $brand,
            'prenom' => 'Marie',
            'nom' => 'Koffi',
            'evenement' => $event->titre,
            'date' => $event->date_debut?->format('d/m'),
            'heure' => $event->heure_debut ? substr($event->heure_debut, 0, 5) : '',
            'lieu' => $event->lieu ?: $event->ville,
            'lien' => route('invitation.short', 'Ab3xK9mQ'),
        ];

        return view('events.send-link', compact('event', 'links', 'cardDesign', 'quota', 'smsCredits', 'smsTemplate', 'smsDefault', 'smsVars'));
    }

    /**
     * Envoie un lien d'accès
     */
    public function sendLink(Request $request, Event $event)
    {
        if ($event->registrationDeadlineHasPassed()) {
            return redirect()->back()->with('error', 'La date limite d’inscription est dépassée. Aucun nouveau lien ne peut être envoyé.');
        }

        $validated = $request->validate([
            'email' => 'nullable|required_without:csv_file|email|max:255',
            'nom' => 'nullable|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:30',
            'entreprise' => 'nullable|string|max:255',
            'fonction' => 'nullable|string|max:255',
            'csv_file' => 'nullable|file|mimes:csv,txt|max:2048',
            'message' => 'nullable|string|max:1000',
            // Canal d'envoi choisi par la structure, et modèle SMS (proposé ou modifié).
            'channel' => ['nullable', \Illuminate\Validation\Rule::in(['email', 'sms', 'both'])],
            'sms_template' => 'nullable|string|max:480',
            'save_sms_template' => 'nullable|boolean',
        ]);
        $channel = $validated['channel'] ?? 'email';

        // Vérifier que l'événement nécessite un lien d'accès
        if (!in_array($event->visibilite->libelle, ['Privé', 'Sur invitation'])) {
            return redirect()->back()->with('error', 'Cet événement ne nécessite pas de lien d\'accès.');
        }

        $contacts = [];

        if ($request->hasFile('csv_file')) {
            $contacts = array_merge($contacts, $this->parseInviteCsv($request->file('csv_file')->getRealPath()));
        }

        if (!empty($validated['email'])) {
            $contacts[] = [
                'email' => $validated['email'],
                'nom' => $validated['nom'] ?? null,
                'prenom' => $validated['prenom'] ?? null,
                'telephone' => $validated['telephone'] ?? null,
                'entreprise' => $validated['entreprise'] ?? null,
                'fonction' => $validated['fonction'] ?? null,
            ];
        }

        $contacts = collect($contacts)
            ->filter(fn ($contact) => filter_var($contact['email'] ?? null, FILTER_VALIDATE_EMAIL))
            ->unique(fn ($contact) => strtolower($contact['email']))
            ->values();

        if ($contacts->isEmpty()) {
            return redirect()->back()->with('error', 'Aucun email valide fourni.');
        }

        // Un email déjà invité reçoit à nouveau son lien : ni place ni quota consommé.
        $existingLinks = EventAccessLink::forOrganization($event->organization_id)
            ->where('event_id', $event->id)
            ->get()
            ->keyBy(fn ($link) => mb_strtolower($link->email_destinataire));
        [$resends, $newContacts] = $contacts->partition(fn ($contact) => $existingLinks->has(mb_strtolower($contact['email'])));

        // Verrou sur l'organisation et l'événement : deux envois simultanés ne peuvent pas dépasser les limites.
        $limitError = null;
        $createdLinks = DB::transaction(function () use ($event, $newContacts, &$limitError) {
            Organization::whereKey($event->organization_id)->lockForUpdate()->first();
            Event::whereKey($event->id)->lockForUpdate()->first();

            if (!EventCapacity::canAccept($event, $newContacts->count())) {
                $limitError = EventCapacity::fullMessage($event, $newContacts->count())
                    . ' Augmentez la capacité de l’événement, ou attendez que des invités répondent « Absent ».';
                return collect();
            }

            if (!SaasUsage::canAdd($event->organization, 'invitations', $newContacts->count())) {
                $remaining = SaasUsage::remaining($event->organization, 'invitations');
                $limitError = SaasUsage::limitMessage($event->organization, 'invitations')
                    . ($remaining !== null ? ' Il reste ' . $remaining . ' invitation(s), votre envoi en contient ' . $newContacts->count() . ' nouvelle(s).' : '');
                return collect();
            }

            return $newContacts->map(fn ($contact) => EventAccessLink::create([
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'email_destinataire' => $contact['email'],
                'nom' => $contact['nom'] ?? null,
                'prenom' => $contact['prenom'] ?? null,
                'telephone' => $contact['telephone'] ?? null,
                'entreprise' => $contact['entreprise'] ?? null,
                'fonction' => $contact['fonction'] ?? null,
                'envoye_par' => auth()->id(),
            ]));
        });

        if ($limitError) {
            return redirect()->back()->withInput()->with('error', $limitError);
        }

        $linksToSend = $createdLinks->merge($resends->map(function ($contact) use ($existingLinks) {
            $link = $existingLinks->get(mb_strtolower($contact['email']));
            // Un numéro fourni au renvoi complète l'invitation existante (utile pour le SMS).
            if (!empty($contact['telephone']) && $link->telephone !== $contact['telephone']) {
                $link->update(['telephone' => $contact['telephone']]);
            }

            return $link;
        }));

        $sentCount = 0;
        $errors = [];

        foreach (in_array($channel, ['email', 'both'], true) ? $linksToSend : [] as $accessLink) {
            $contact = ['email' => $accessLink->email_destinataire];
            try {
                // Envoyer l'email avec le lien
                $subject = "Invitation à l'événement : " . $event->titre;

                $html = view('emails.access-link', [
                    'event' => $event,
                    'accessLink' => $accessLink,
                    'message' => $validated['message'] ?? null,
                    'senderName' => auth()->user()->name,
                ])->render();

                $text = "Bonjour,\n\n";
                $text .= "Vous êtes invité(e) à participer à l'événement \"" . $event->titre . "\".\n\n";
                $text .= "Cliquez sur le lien ci-dessous pour accéder à l'événement :\n";
                $text .= $accessLink->access_url . "\n\n";
                if ($event->date_limite_inscription) {
                    $text .= 'Ce lien est valable jusqu’au ' . $event->date_limite_inscription->format('d/m/Y') . " inclus.\n\n";
                }
                if (!empty($validated['message'])) {
                    $text .= $validated['message'] . "\n\n";
                }
                $text .= "Cordialement,\n" . auth()->user()->name;

                $result = $this->mailjetService->sendSimpleEmail(
                    $contact['email'],
                    $contact['email'],
                    $subject,
                    $text,
                    $html
                );

                if ($result['success']) {
                    $sentCount++;
                } else {
                    $errors[] = $contact['email'];
                }
            } catch (\Exception $e) {
                \Log::error('Envoi d’invitation impossible', ['email' => $contact['email'], 'error' => $e->getMessage()]);
                $errors[] = $contact['email'];
            }
        }

        // SMS : envoyés dans la limite des crédits disponibles, sans bloquer l'envoi.
        $sms = null;
        if (in_array($channel, ['sms', 'both'], true)) {
            $template = trim((string) ($validated['sms_template'] ?? '')) ?: null;
            if (!empty($validated['save_sms_template'])) {
                \App\Support\SmsTemplates::save($event->organization, 'invitation', $template);
            }
            $sms = app(\App\Services\InvitationSmsService::class)->sendMany($linksToSend, $event, $template);
        }

        $parts = [];
        if (in_array($channel, ['email', 'both'], true)) {
            $parts[] = $sentCount . ' email(s) envoyé(s)';
        }
        if ($sms) {
            $parts[] = $sms['sent'] . ' SMS envoyé(s)';
            if ($sms['no_credit']) {
                $parts[] = $sms['no_credit'] . ' SMS non envoyé(s) faute de crédits (à renvoyer après recharge)';
            }
            if ($sms['no_phone']) {
                $parts[] = $sms['no_phone'] . ' invité(s) sans numéro';
            }
            if ($sms['failed']) {
                $parts[] = $sms['failed'] . ' SMS en échec';
            }
        }
        $message = implode(' · ', $parts)
            . ($resends->isNotEmpty() ? ' (dont ' . $resends->count() . ' renvoi(s) à des invités déjà invités)' : '') . '.';
        if (!empty($errors)) {
            $message .= ' Email impossible pour : ' . implode(', ', $errors) . '. Réessayez plus tard.';
        }
        $complete = empty($errors) && (!$sms || ($sms['no_credit'] + $sms['failed'] + $sms['no_phone']) === 0);

        return redirect()->back()->with($complete ? 'success' : 'warning', $message);
    }

    /**
     * Envoie (ou renvoie) le SMS d'invitation aux invités sélectionnés, par exemple après une recharge de crédits.
     */
    public function sendSms(Request $request, Event $event)
    {
        $validated = $request->validate([
            'link_ids' => 'required|array|min:1',
            'link_ids.*' => 'integer',
        ], ['link_ids.required' => 'Sélectionnez au moins un invité.']);

        $links = EventAccessLink::forOrganization($event->organization_id)
            ->where('event_id', $event->id)
            ->whereIn('id', $validated['link_ids'])
            ->orderBy('id')
            ->get();

        $sms = app(\App\Services\InvitationSmsService::class)->sendMany($links, $event);
        $message = $sms['sent'] . ' SMS envoyé(s)'
            . ($sms['no_credit'] ? ' · ' . $sms['no_credit'] . ' non envoyé(s) faute de crédits' : '')
            . ($sms['no_phone'] ? ' · ' . $sms['no_phone'] . ' sans numéro' : '')
            . ($sms['failed'] ? ' · ' . $sms['failed'] . ' en échec' : '') . '.';

        return back()->with($sms['sent'] === $links->count() ? 'success' : 'warning', $message);
    }

    public function destroyLink(Event $event, EventAccessLink $accessLink)
    {
        abort_unless((int) $accessLink->event_id === (int) $event->id, 404);
        abort_unless((int) $accessLink->organization_id === (int) $event->organization_id, 404);

        $accessLink->delete();

        return back()->with('success', 'Invitation supprimée.');
    }

    /**
     * Affiche le formulaire de vérification d'accès (avec token)
     */
    public function showAccessForm(Event $event, string $token)
    {
        // Trouver le lien d'accès
        $accessLink = EventAccessLink::forOrganization($event->organization_id)
            ->where('event_id', $event->id)
            ->where('token_unique', $token)
            ->first();

        if (!$accessLink) {
            return redirect()->route('events.show', $event)
                ->with('error', 'Lien d\'accès invalide.');
        }

        if ($event->registrationDeadlineHasPassed()) {
            return response()->view('events.invitation-expired', compact('event'), 410);
        }

        // Marquer le lien comme utilisé
        if (!$accessLink->est_utilise) {
            $accessLink->markAsUsed();
        }

        session([
            'otp_verified_' . $event->id => true,
            'otp_email_' . $event->id => $accessLink->email_destinataire,
        ]);

        return redirect()->route('events.respond', $event);
    }

    /**
     * Télécharge le modèle CSV pour l'import d'emails
     */
    public function downloadCsvTemplate()
    {
        $filename = 'modele_invitations.csv';

        $csvContent = "email,nom,prenom,telephone,entreprise,fonction\n";
        $csvContent .= "exemple1@email.com,Doe,Jean,+2250700000000,Entreprise A,Directeur\n";
        $csvContent .= "exemple2@email.com,Kouassi,Aya,+2250500000000,Entreprise B,Responsable Marketing\n";

        return response($csvContent, 200)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->header('Cache-Control', 'must-revalidate, post-check=0, pre-check=0')
            ->header('Pragma', 'public');
    }

    private function parseInviteCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            return [];
        }

        $contacts = [];
        $headers = null;

        while (($row = fgetcsv($handle, 0, ',')) !== false) {
            $row = array_map(fn ($value) => trim((string) $value), $row);

            if ($headers === null) {
                $headers = array_map(fn ($value) => strtolower(trim($value)), $row);
                if (!in_array('email', $headers, true)) {
                    $contacts[] = $this->contactFromCsvRow(['email'], $row);
                    $headers = ['email'];
                }
                continue;
            }

            $contacts[] = $this->contactFromCsvRow($headers, $row);
        }

        fclose($handle);

        return array_filter($contacts, fn ($contact) => !empty($contact['email']));
    }

    private function contactFromCsvRow(array $headers, array $row): array
    {
        $data = [];
        foreach ($headers as $index => $header) {
            $data[$header] = $row[$index] ?? null;
        }

        return [
            'email' => $data['email'] ?? null,
            'nom' => $data['nom'] ?? null,
            'prenom' => $data['prenom'] ?? ($data['prenoms'] ?? null),
            'telephone' => $data['telephone'] ?? null,
            'entreprise' => $data['entreprise'] ?? null,
            'fonction' => $data['fonction'] ?? null,
        ];
    }
}
