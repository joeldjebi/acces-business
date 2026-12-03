<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventAccessLink;
use App\Support\SmsCredits;
use App\Support\SmsTemplates;
use App\Support\SmsText;

/**
 * Envoi des invitations par SMS : 1 SMS (159 caractères max) = 1 crédit de la structure.
 * Statuts possibles sur l'invitation : sent, failed, no_credit, no_phone.
 */
class InvitationSmsService
{
    public function __construct(private SmsService $sms)
    {
    }

    /** Texte du SMS pour une invitation, à partir du modèle (celui de la structure si non fourni). */
    public function render(Event $event, ?EventAccessLink $link, ?string $template = null): string
    {
        $event->loadMissing('organization');
        $organization = $event->organization;
        $brand = (($organization?->settings ?? [])['branding']['brand_name'] ?? null) ?: $organization?->name;

        return SmsText::render($template ?: SmsTemplates::for($organization, 'invitation'), [
            'structure' => $brand,
            'prenom' => $link?->prenom ?: 'Invite',
            'nom' => $link?->nom,
            'evenement' => $event->titre,
            'date' => $event->date_debut?->format('d/m'),
            'heure' => $event->heure_debut ? substr($event->heure_debut, 0, 5) : '',
            'lieu' => $event->lieu ?: $event->ville,
            'lien' => $link?->short_url ?? route('invitation.short', 'AbCd1234'),
        ]);
    }

    /** Envoie le SMS d'une invitation et renvoie le statut obtenu. */
    public function send(EventAccessLink $link, Event $event, ?string $template = null): string
    {
        $event->loadMissing('organization');

        if (!SmsService::normalizePhone($link->telephone)) {
            $link->update(['sms_status' => 'no_phone']);

            return 'no_phone';
        }

        if (!SmsCredits::take($event->organization)) {
            $link->update(['sms_status' => 'no_credit']);

            return 'no_credit';
        }

        $result = $this->sms->send($link->telephone, $this->render($event, $link, $template), 'invitation-' . $link->id);

        if (!($result['success'] ?? false)) {
            SmsCredits::refund($event->organization);
            $link->update(['sms_status' => 'failed']);

            return 'failed';
        }

        $link->update(['sms_status' => 'sent', 'sms_sent_at' => now(), 'sms_ticket' => $result['ticket'] ?? null]);

        return 'sent';
    }

    /**
     * Envoie à une liste d'invitations, dans l'ordre, tant qu'il reste des crédits.
     * @return array<string, int> nombre d'invitations par statut
     */
    public function sendMany(iterable $links, Event $event, ?string $template = null): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'no_credit' => 0, 'no_phone' => 0];
        foreach ($links as $link) {
            $counts[$this->send($link, $event, $template)]++;
        }

        return $counts;
    }
}
