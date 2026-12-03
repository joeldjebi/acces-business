<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Check-in d'un QR code d'invitation (page de scan des agents d'accueil).
 * Le QR contient l'URL …/events/verify-qr/{jeton} ; on accepte aussi le jeton seul (saisie manuelle).
 */
class CheckInService
{
    public function __construct(private EventRegistrationActivityLogger $activityLogger)
    {
    }

    /**
     * @return array{status: string, title: string, name: ?string, detail: ?string}
     *   status : ok | duplicate | refused | invalid
     */
    public function check(Event $event, string $scanned, Request $request): array
    {
        $token = self::extractToken($scanned);
        $registration = $token ? EventRegistration::where('token_unique', $token)->first() : null;

        if (!$registration) {
            return ['status' => 'invalid', 'title' => 'QR code inconnu', 'name' => null, 'detail' => 'Ce code ne correspond à aucune invitation.'];
        }

        if ((int) $registration->event_id !== (int) $event->id) {
            $other = $registration->event?->titre;

            return ['status' => 'refused', 'title' => 'Autre événement', 'name' => $registration->checkInDisplayName(), 'detail' => $other ? 'Invitation pour « ' . $other . ' ».' : 'Cette invitation ne concerne pas cet événement.'];
        }

        $name = $registration->checkInDisplayName();
        $detail = $registration->isRepresented() ? 'Représente ' . ($registration->nom_complet ?: $registration->email) : ($registration->entreprise ?: null);

        if ($refusal = $registration->checkInRefusal()) {
            $this->activityLogger->log($registration, 'checkin_rejected', 'Check-in refusé', $refusal . '.', ['source' => 'scanner'], $request);

            return ['status' => 'refused', 'title' => $refusal, 'name' => $name, 'detail' => $detail];
        }

        // Verrou : deux scanners qui lisent le même QR au même instant ne valident qu'une entrée.
        return DB::transaction(function () use ($registration, $request, $name, $detail) {
            $registration = EventRegistration::whereKey($registration->id)->lockForUpdate()->first();

            if ($registration->checked_in_at) {
                $registration->increment('checkin_count');
                $this->activityLogger->log($registration, 'duplicate_checkin', 'Double scan détecté', 'Le participant avait déjà été validé à l’entrée.', ['checked_in_at' => $registration->checked_in_at->toDateTimeString(), 'source' => 'scanner'], $request);

                return ['status' => 'duplicate', 'title' => 'Déjà entré à ' . $registration->checked_in_at->format('H:i'), 'name' => $name, 'detail' => $detail];
            }

            $registration->forceFill([
                'checked_in_at' => now(),
                'checked_in_by' => auth()->id(),
                'checkin_ip' => $request->ip(),
                'checkin_user_agent' => substr((string) $request->userAgent(), 0, 500),
                'checkin_count' => 1,
            ])->save();

            $this->activityLogger->log($registration, 'checked_in', 'Check-in validé', $name . ' a été validé à l’entrée.', ['source' => 'scanner', 'attendee' => $name], $request);

            return ['status' => 'ok', 'title' => 'Entrée validée', 'name' => $name, 'detail' => $detail];
        });
    }

    /** Compteur d'arrivées : invités autorisés à entrer et déjà entrés. */
    public static function stats(Event $event): array
    {
        $base = EventRegistration::where('event_id', $event->id);

        return [
            'arrived' => (clone $base)->whereNotNull('checked_in_at')->count(),
            'expected' => (clone $base)->where(fn ($q) => $q->whereIn('statut_reponse', ['present', 'peut_etre'])
                ->orWhere(fn ($r) => $r->where('statut_reponse', 'represente')->where('representant_statut', 'confirme')))->count(),
        ];
    }

    public static function extractToken(string $scanned): ?string
    {
        $scanned = trim($scanned);
        if (preg_match('#verify-qr/([A-Za-z0-9_-]+)#', $scanned, $m)) {
            return $m[1];
        }

        return preg_match('/^[A-Za-z0-9_-]{6,128}$/', $scanned) ? $scanned : null;
    }
}
