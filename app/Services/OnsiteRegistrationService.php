<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use App\Support\EventCapacity;
use App\Support\SaasUsage;
use App\Support\SmsCredits;
use App\Support\SmsText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Invité enregistré sur place par un agent d'accueil : il est inscrit « présent » et son entrée est validée aussitôt.
 * Garde-fous : autorisation de l'événement, doublons (email / téléphone), capacité, quota d'invitations.
 */
class OnsiteRegistrationService
{
    public const PAYMENT_MODES = ['especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'offert' => 'Offert'];

    public function __construct(private EventRegistrationActivityLogger $activityLogger)
    {
    }

    /**
     * @return array{status: string, title: string, name: ?string, detail: ?string, code?: string}
     *   status : ok | existing | refused
     */
    public function register(Event $event, array $data, User $agent, Request $request): array
    {
        if (!$event->allow_onsite_registration) {
            return $this->refused('Inscriptions sur place désactivées', 'La structure n’a pas autorisé l’ajout d’invités sur place pour cet événement.');
        }

        $email = mb_strtolower(trim((string) ($data['email'] ?? ''))) ?: null;
        $phone = trim((string) ($data['telephone'] ?? '')) ?: null;
        $name = trim(($data['prenom'] ?? '') . ' ' . ($data['nom'] ?? ''));

        // Déjà invité ou inscrit : on propose de valider son entrée plutôt que de créer un doublon.
        if ($existing = $this->findExisting($event, $email, $phone)) {
            return [
                'status' => 'existing',
                'title' => 'Déjà sur la liste',
                'name' => $existing->checkInDisplayName(),
                'detail' => $existing->checked_in_at ? 'Entré à ' . $existing->checked_in_at->format('H:i') . '.' : 'Validez son entrée plutôt que de le recréer.',
                'code' => $existing->token_unique,
            ];
        }

        $paid = $event->requiresPayment();
        if ($paid && !array_key_exists($data['payment'] ?? '', self::PAYMENT_MODES)) {
            return $this->refused('Paiement à préciser', 'Indiquez si le billet est payé en espèces, en Mobile Money, ou offert.');
        }

        $organization = $event->organization;
        $result = DB::transaction(function () use ($event, $organization, $data, $email, $phone, $agent, $request, $paid) {
            // Verrou sur l'événement : deux agents ne peuvent pas prendre la dernière place en même temps.
            Event::whereKey($event->id)->lockForUpdate()->first();

            $alreadyInvited = $email && EventCapacity::holdsPlace($event, $email);
            if (!$alreadyInvited && !EventCapacity::canAccept($event)) {
                return $this->refused('Événement complet', EventCapacity::fullMessage($event));
            }
            if (!SaasUsage::canAdd($organization, 'invitations')) {
                return $this->refused('Quota d’invitations atteint', 'Le forfait de la structure ne permet plus d’ajouter d’invité.');
            }

            $mode = $data['payment'] ?? null;
            $registration = EventRegistration::create([
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'email' => $email,
                'nom' => trim((string) $data['nom']),
                'prenom' => trim((string) ($data['prenom'] ?? '')) ?: null,
                'telephone' => $phone,
                'entreprise' => trim((string) ($data['entreprise'] ?? '')) ?: null,
                'statut_reponse' => 'present',
                'source' => 'sur_place',
                'registered_by' => $agent->id,
                'date_inscription' => now(),
                'date_reponse' => now(),
            ]);

            $registration->forceFill(array_merge([
                'checked_in_at' => now(),
                'checked_in_by' => $agent->id,
                'checkin_ip' => $request->ip(),
                'checkin_user_agent' => substr((string) $request->userAgent(), 0, 500),
                'checkin_count' => 1,
            ], $paid ? [
                'payment_status' => $mode === 'offert' ? 'offered' : 'paid',
                'payment_amount' => $mode === 'offert' ? 0 : $event->ticketAmount(),
                'payment_channel' => 'Sur place · ' . self::PAYMENT_MODES[$mode],
                'payment_reference' => 'SP-' . strtoupper(Str::random(10)),
                'paid_at' => now(),
            ] : []))->save();

            $who = $registration->checkInDisplayName();
            $this->activityLogger->log($registration, 'onsite_registration', 'Inscrit sur place', $who . ' a été ajouté sur place par ' . $agent->name . '.', array_filter(['source' => 'scanner', 'agent' => $agent->name, 'payment' => $paid ? self::PAYMENT_MODES[$mode] : null]), $request);
            $this->activityLogger->log($registration, 'checked_in', 'Check-in validé', $who . ' a été validé à l’entrée.', ['source' => 'scanner', 'attendee' => $who], $request);

            return $registration;
        });

        if (is_array($result)) {
            return $result;
        }

        $this->notify($result, $event, !empty($data['notify_email']), !empty($data['notify_sms']));

        $detail = $paid ? ($result->payment_status === 'offered' ? 'Billet offert' : 'Billet payé · ' . self::PAYMENT_MODES[$data['payment']]) : ($result->entreprise ?: null);

        return ['status' => 'ok', 'title' => 'Invité ajouté · entrée validée', 'name' => $result->checkInDisplayName(), 'detail' => $detail];
    }

    private function findExisting(Event $event, ?string $email, ?string $phone): ?EventRegistration
    {
        $query = EventRegistration::where('event_id', $event->id)->forOrganization($event->organization_id);

        if ($email && ($found = (clone $query)->whereRaw('LOWER(email) = ?', [$email])->first())) {
            return $found;
        }

        $normalized = $phone ? SmsService::normalizePhone($phone) : null;
        if ($normalized) {
            return (clone $query)->whereNotNull('telephone')->get()
                ->first(fn (EventRegistration $r) => SmsService::normalizePhone($r->telephone) === $normalized);
        }

        return null;
    }

    /** Carte d'invitation par email et/ou SMS, après la réponse à l'agent (il n'attend pas l'envoi). */
    private function notify(EventRegistration $registration, Event $event, bool $email, bool $sms): void
    {
        $registrationId = $registration->id;

        if ($email && $registration->email) {
            dispatch(function () use ($registrationId) {
                $registration = EventRegistration::find($registrationId);
                if ($registration) {
                    app(InvitationCardService::class)->sendInvitationCard($registration);
                }
            })->afterResponse();
        }

        if ($sms && $registration->telephone) {
            dispatch(function () use ($registrationId) {
                $registration = EventRegistration::with('event.organization')->find($registrationId);
                $organization = $registration?->event?->organization;
                if (!$registration || !$organization || !SmsCredits::take($organization)) {
                    return;
                }
                $brand = (($organization->settings ?? [])['branding']['brand_name'] ?? null) ?: $organization->name;
                $message = SmsText::render('{structure} : bienvenue {invite} a {evenement}. Votre carte : {lien}', [
                    'structure' => $brand,
                    'invite' => $registration->prenom ?: $registration->nom,
                    'evenement' => $registration->event->titre,
                    'lien' => route('invitation.download', $registration->token_unique),
                ], ['evenement', 'structure', 'invite']);
                $sent = app(SmsService::class)->send($registration->telephone, $message, 'onsite-' . $registration->id);
                if (!($sent['success'] ?? false)) {
                    SmsCredits::refund($organization);
                    Log::warning('Invité sur place : SMS non envoyé', ['registration_id' => $registration->id]);
                }
            })->afterResponse();
        }
    }

    private function refused(string $title, string $detail): array
    {
        return ['status' => 'refused', 'title' => $title, 'name' => null, 'detail' => $detail];
    }
}
