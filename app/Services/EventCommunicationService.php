<?php

namespace App\Services;

use App\Models\CommunicationCreditBalance;
use App\Models\Event;
use App\Models\EventAccessLink;
use App\Models\EventRegistration;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventCommunicationService
{
    public function __construct(
        private MailjetService $mailjetService,
        private SmsService $smsService,
        private EventRegistrationActivityLogger $activityLogger
    ) {
    }

    public function sendReminder(EventRegistration $registration, ?Request $request = null, bool $automatic = false): bool
    {
        $registration->loadMissing('event');
        $event = $registration->event;

        if (!$registration->email || $registration->statut_reponse !== 'en_attente') {
            return false;
        }

        $name = $registration->nom_complet ?: $registration->email;
        $responseUrl = route('events.respond', $event);
        $accessUrl = $this->accessUrlFor($registration) ?: $responseUrl;
        $subject = 'Rappel de réponse - ' . $event->titre;

        $text = "Bonjour {$name},

";
        $text .= "Nous attendons encore votre réponse pour l'événement : {$event->titre}.
";
        $text .= "Répondre à l'invitation : {$accessUrl}

";
        $text .= "Merci.
";

        $html = view('emails.event-reminder', [
            'registration' => $registration,
            'event' => $event,
            'name' => $name,
            'responseUrl' => $accessUrl,
        ])->render();

        $result = $this->mailjetService->sendSimpleEmail($registration->email, $name, $subject, $text, $html);
        $success = (bool) ($result['success'] ?? false);

        if ($success) {
            $registration->forceFill([
                'last_reminder_sent_at' => now(),
                'reminder_count' => ((int) $registration->reminder_count) + 1,
            ])->save();
        }

        $this->activityLogger->log(
            $registration,
            $success ? 'reminder_sent' : 'reminder_failed',
            $success ? 'Relance envoyée' : 'Relance échouée',
            $result['message'] ?? null,
            ['automatic' => $automatic, 'email' => $registration->email],
            $request,
            $automatic ? 'system' : null
        );

        return $success;
    }

    /**
     * Relance un invité qui n'a pas encore ouvert son lien d'invitation (aucune inscription).
     */
    public function sendLinkReminder(EventAccessLink $link, bool $automatic = false): bool
    {
        $link->loadMissing('event');
        $event = $link->event;

        if (!$event || !$link->email_destinataire || $link->est_utilise) {
            return false;
        }

        $name = trim(($link->prenom ?? '') . ' ' . ($link->nom ?? '')) ?: $link->email_destinataire;
        $accessUrl = $link->access_url;
        $subject = 'Rappel de réponse - ' . $event->titre;
        $text = "Bonjour {$name},\n\nNous attendons encore votre réponse pour l'événement : {$event->titre}.\nRépondre à l'invitation : {$accessUrl}\n\nMerci.\n";
        $html = view('emails.event-reminder', [
            'event' => $event,
            'name' => $name,
            'responseUrl' => $accessUrl,
        ])->render();

        $result = $this->mailjetService->sendSimpleEmail($link->email_destinataire, $name, $subject, $text, $html);
        $success = (bool) ($result['success'] ?? false);

        if ($success) {
            $link->forceFill([
                'last_reminder_sent_at' => now(),
                'reminder_count' => ((int) $link->reminder_count) + 1,
            ])->save();
        } else {
            \Illuminate\Support\Facades\Log::warning('Relance d’invitation échouée', [
                'access_link_id' => $link->id,
                'automatic' => $automatic,
                'message' => $result['message'] ?? null,
            ]);
        }

        return $success;
    }

    public function sendThankYouSms(EventRegistration $registration, ?Request $request = null): array
    {
        $registration->loadMissing('event');
        $phone = $registration->checkInContact();

        if (!$phone) {
            $message = 'Téléphone du participant manquant.';
            $this->markThankYou($registration, false, $message, $request);
            return ['success' => false, 'message' => $message];
        }

        $balance = CommunicationCreditBalance::firstOrCreate(
            ['organization_id' => $registration->organization_id, 'channel' => 'sms'],
            ['purchased' => 0, 'used' => 0]
        );

        if ($balance->remaining < 1) {
            $message = 'Crédits SMS insuffisants.';
            $this->markThankYou($registration, false, $message, $request);
            return ['success' => false, 'message' => $message];
        }

        $result = $this->smsService->send($phone, $this->thankYouMessage($registration), 'thanks-' . $registration->id);
        $success = (bool) ($result['success'] ?? false);

        if ($success) {
            DB::transaction(function () use ($balance, $registration, $request) {
                $freshBalance = CommunicationCreditBalance::whereKey($balance->id)->lockForUpdate()->first();
                if (!$freshBalance || $freshBalance->remaining < 1) {
                    throw new \RuntimeException('Crédits SMS insuffisants.');
                }

                $freshBalance->increment('used');
                $this->markThankYou($registration, true, null, $request);
            });
        } else {
            $this->markThankYou($registration, false, $result['message'] ?? 'Erreur lors de l’envoi SMS.', $request);
        }

        return $result;
    }

    public function pendingReminderQuery(?Event $event = null, ?Organization $organization = null)
    {
        $query = EventRegistration::query()
            ->with('event')
            ->where('statut_reponse', 'en_attente')
            ->whereNotNull('email')
            ->where(function ($q) {
                $q->whereNull('last_reminder_sent_at')
                    ->orWhere('last_reminder_sent_at', '<=', now()->subDay());
            })
            ->whereHas('event', function ($eventQuery) {
                $eventQuery->where('statut', 'publie')
                    ->whereDate('date_debut', '>=', now()->toDateString());
            });

        if ($event) {
            $query->where('event_id', $event->id)
                ->where('organization_id', $event->organization_id);
        }

        if ($organization) {
            $query->where('organization_id', $organization->id);
        }

        return $query;
    }

    /**
     * Invitations envoyées mais jamais ouvertes : pas encore d'inscription pour cet email sur l'événement.
     */
    public function pendingLinkReminderQuery(?Event $event = null, ?Organization $organization = null)
    {
        $query = EventAccessLink::query()
            ->with('event')
            ->where('est_utilise', false)
            ->whereNotNull('email_destinataire')
            ->where(function ($q) {
                $q->whereNull('last_reminder_sent_at')
                    ->orWhere('last_reminder_sent_at', '<=', now()->subDay());
            })
            ->whereHas('event', function ($eventQuery) {
                $eventQuery->where('statut', 'publie')
                    ->whereDate('date_debut', '>=', now()->toDateString());
            })
            ->whereNotExists(function ($registration) {
                $registration->selectRaw(1)
                    ->from('event_registrations')
                    ->whereColumn('event_registrations.event_id', 'event_access_links.event_id')
                    ->whereColumn('event_registrations.email', 'event_access_links.email_destinataire');
            });

        if ($event) {
            $query->where('event_id', $event->id)
                ->where('organization_id', $event->organization_id);
        }

        if ($organization) {
            $query->where('organization_id', $organization->id);
        }

        return $query;
    }

    /**
     * Relance un invité qui n'a pas répondu par le canal choisi (email, sms ou both).
     * $target : inscription en attente, ou invitation jamais ouverte.
     * @return array{email: ?bool, sms: ?string} résultat par canal (null = non demandé)
     */
    public function remind(EventRegistration|EventAccessLink $target, string $channel, ?Request $request = null, bool $automatic = false): array
    {
        $result = ['email' => null, 'sms' => null];

        if (in_array($channel, ['email', 'both'], true)) {
            $result['email'] = $target instanceof EventRegistration
                ? $this->sendReminder($target, $request, $automatic)
                : $this->sendLinkReminder($target, $automatic);
        }

        if (in_array($channel, ['sms', 'both'], true)) {
            $result['sms'] = $this->sendReminderSms($target, $request, $automatic);
        }

        // Une relance réussie par SMS compte comme une relance (pas plus d'une par 24 h).
        if ($result['sms'] === 'sent' && !$result['email']) {
            $target->forceFill(['last_reminder_sent_at' => now(), 'reminder_count' => ((int) $target->reminder_count) + 1])->save();
        }

        return $result;
    }

    /**
     * Relance par SMS (1 crédit, 159 caractères max). Statuts : sent, failed, no_credit, no_phone.
     */
    public function sendReminderSms(EventRegistration|EventAccessLink $target, ?Request $request = null, bool $automatic = false): string
    {
        $target->loadMissing('event.organization');
        $event = $target->event;
        $organization = $event?->organization;
        $isRegistration = $target instanceof EventRegistration;

        // Lien personnel de l'invité (lien court) ; à défaut, page de réponse de l'événement.
        $link = $isRegistration
            ? $event?->accessLinks()->where('email_destinataire', $target->email)->latest()->first()
            : $target;
        $phone = $target->telephone ?: $link?->telephone;

        if (!$organization || !SmsService::normalizePhone($phone)) {
            return 'no_phone';
        }

        if (!\App\Support\SmsCredits::take($organization)) {
            return 'no_credit';
        }

        $brand = (($organization->settings ?? [])['branding']['brand_name'] ?? null) ?: $organization->name;
        $message = \App\Support\SmsText::render(\App\Support\SmsTemplates::for($organization, 'reminder'), [
            'structure' => $brand,
            'prenom' => $target->prenom,
            'nom' => $target->nom,
            'evenement' => $event->titre,
            'date' => $event->date_debut?->format('d/m'),
            'heure' => $event->heure_debut ? substr($event->heure_debut, 0, 5) : '',
            'lieu' => $event->lieu ?: $event->ville,
            'lien' => $link?->short_url ?? route('events.respond', $event),
        ]);

        $sent = $this->smsService->send($phone, $message, 'reminder-' . ($isRegistration ? 'r' : 'l') . $target->id);
        $success = (bool) ($sent['success'] ?? false);
        if (!$success) {
            \App\Support\SmsCredits::refund($organization);
        }

        if ($isRegistration) {
            $this->activityLogger->log($target, $success ? 'reminder_sent' : 'reminder_failed', $success ? 'Relance envoyée par SMS' : 'Relance SMS échouée', null, ['automatic' => $automatic, 'channel' => 'sms'], $request, $automatic ? 'system' : null);
        }

        return $success ? 'sent' : 'failed';
    }

    /** Résumé lisible d'un lot de relances. */
    public static function reminderSummary(array $results): string
    {
        $count = fn ($key, $value) => collect($results)->where($key, $value)->count();
        $parts = array_filter([
            $count('email', true) ? $count('email', true) . ' relance(s) par email' : null,
            $count('sms', 'sent') ? $count('sms', 'sent') . ' par SMS' : null,
            $count('sms', 'no_credit') ? $count('sms', 'no_credit') . ' SMS non envoyé(s) faute de crédits' : null,
            $count('sms', 'no_phone') ? $count('sms', 'no_phone') . ' invité(s) sans numéro' : null,
            $count('email', false) + $count('sms', 'failed') ? ($count('email', false) + $count('sms', 'failed')) . ' échec(s)' : null,
        ]);

        return $parts ? implode(' · ', $parts) . '.' : 'Aucune relance envoyée.';
    }

    private function accessUrlFor(EventRegistration $registration): ?string
    {
        $link = $registration->event?->accessLinks()
            ->where('organization_id', $registration->organization_id)
            ->where('email_destinataire', $registration->email)
            ->latest()
            ->first();

        return $link?->access_url;
    }

    private function markThankYou(EventRegistration $registration, bool $success, ?string $error, ?Request $request): void
    {
        $registration->forceFill([
            'thank_you_sms_sent_at' => $success ? now() : $registration->thank_you_sms_sent_at,
            'thank_you_sms_status' => $success ? 'sent' : 'failed',
            'thank_you_sms_error' => $success ? null : $error,
        ])->save();

        $this->activityLogger->log(
            $registration,
            $success ? 'thank_you_sms_sent' : 'thank_you_sms_failed',
            $success ? 'SMS de remerciement envoyé' : 'SMS de remerciement échoué',
            $error,
            ['phone' => $registration->checkInContact()],
            $request
        );
    }

    private function thankYouMessage(EventRegistration $registration): string
    {
        $event = $registration->event;
        $event->loadMissing('organization');
        $organization = $event->organization;
        $brand = (($organization?->settings ?? [])['branding']['brand_name'] ?? null) ?: $organization?->name;

        // Modèle de la structure (ou modèle proposé), limité à 159 caractères.
        return \App\Support\SmsText::render(\App\Support\SmsTemplates::for($organization, 'thank_you'), [
            'structure' => $brand,
            'prenom' => $registration->prenom ?: $registration->checkInDisplayName(),
            'nom' => $registration->nom,
            'evenement' => $event->titre,
            'date' => $event->date_debut?->format('d/m'),
            'heure' => $event->heure_debut ? substr($event->heure_debut, 0, 5) : '',
            'lieu' => $event->lieu,
        ]);
    }
}
