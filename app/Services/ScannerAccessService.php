<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Support\SmsCredits;
use App\Support\SmsTemplates;
use App\Support\SmsText;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Comptes des agents d'accueil (rôle « scanner ») : création, événements autorisés, envoi des accès.
 * Le mot de passe est provisoire : il doit être changé à la première connexion.
 */
class ScannerAccessService
{
    public function __construct(private MailjetService $mailer, private SmsService $sms)
    {
    }

    /**
     * Crée le scanner (ou réutilise celui de la structure ayant ce numéro) et l'autorise sur les événements donnés.
     * @return array{user: User, created: bool}
     */
    public function upsert(Organization $organization, array $data, array $eventIds = []): array
    {
        $phone = SmsService::normalizePhone($data['phone'] ?? null);
        if (!$phone) {
            throw ValidationException::withMessages(['phone' => 'Numéro de téléphone invalide.']);
        }

        $user = User::where('phone', $phone)->first();
        if ($user && ((int) $user->organization_id !== (int) $organization->id || !$user->isScanner())) {
            throw ValidationException::withMessages(['phone' => 'Ce numéro est déjà utilisé par un autre compte.']);
        }

        $email = trim((string) ($data['email'] ?? '')) ?: null;
        if ($email && User::where('email', $email)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists()) {
            throw ValidationException::withMessages(['email' => 'Cet email est déjà utilisé par un autre compte.']);
        }

        $created = !$user;
        $user ??= new User(['organization_id' => $organization->id, 'role' => 'scanner', 'phone' => $phone]);
        $user->forceFill(['organization_id' => $organization->id, 'role' => 'scanner']);
        $user->name = trim((string) $data['name']);
        $user->email = $email ?? $user->email;
        if ($created) {
            $user->password = self::generatePassword();
            $user->must_change_password = true;
        }
        $user->save();

        $allowed = Event::where('organization_id', $organization->id)->whereIn('id', $eventIds)->pluck('id');
        $user->scannerEvents()->syncWithoutDetaching($allowed);

        return ['user' => $user, 'created' => $created];
    }

    /**
     * Génère un nouveau mot de passe provisoire et l'envoie (email, sms ou both).
     * @return array{email: ?bool, sms: ?string} résultat par canal (null = non demandé)
     */
    public function sendCredentials(User $user, string $channel, ?Event $event = null): array
    {
        $password = self::generatePassword();
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();

        $organization = $user->organization;
        $brand = (($organization?->settings ?? [])['branding']['brand_name'] ?? null) ?: $organization?->name;
        $eventTitle = $event?->titre ?: ($user->scannerEvents()->orderBy('date_debut')->value('titre') ?? 'vos evenements');
        $loginUrl = route('scan.login');
        $localPhone = preg_replace('/^\+225/', '', (string) $user->phone);
        $result = ['email' => null, 'sms' => null];

        if (in_array($channel, ['email', 'both'], true)) {
            if (!$user->email) {
                $result['email'] = false;
            } else {
                $html = view('emails.scanner-access', ['user' => $user, 'brand' => $brand, 'eventTitle' => $eventTitle, 'loginUrl' => $loginUrl, 'phone' => $localPhone, 'password' => $password])->render();
                $text = "Bonjour {$user->name},\n\n{$brand} vous donne accès au scan des invitations ({$eventTitle}).\n\nConnexion : {$loginUrl}\nTéléphone : {$localPhone}\nMot de passe provisoire : {$password}\n\nVous choisirez votre propre mot de passe à la première connexion.";
                $sent = $this->mailer->sendSimpleEmail($user->email, $user->name, 'Vos accès scanner · ' . $brand, $text, $html);
                $result['email'] = (bool) ($sent['success'] ?? false);
            }
        }

        if (in_array($channel, ['sms', 'both'], true)) {
            if (!$organization || !SmsCredits::take($organization)) {
                $result['sms'] = 'no_credit';
            } else {
                $message = SmsText::render(SmsTemplates::for($organization, 'scanner_access'), [
                    'structure' => $brand, 'evenement' => $eventTitle, 'lien' => $loginUrl, 'telephone' => $localPhone, 'mot_de_passe' => $password,
                ], ['evenement', 'structure']);
                $sent = $this->sms->send($user->phone, $message, 'scanner-' . $user->id);
                if (!($sent['success'] ?? false)) {
                    SmsCredits::refund($organization);
                    Log::warning('Accès scanner : SMS non envoyé', ['user_id' => $user->id]);
                }
                $result['sms'] = ($sent['success'] ?? false) ? 'sent' : 'failed';
            }
        }

        return $result;
    }

    /** Résumé lisible de l'envoi des accès. */
    public static function summary(array $result): string
    {
        $parts = [];
        if ($result['email'] !== null) {
            $parts[] = $result['email'] ? 'accès envoyés par email' : 'email non envoyé (adresse manquante ou erreur)';
        }
        if ($result['sms'] !== null) {
            $parts[] = ['sent' => 'accès envoyés par SMS', 'no_credit' => 'SMS non envoyé faute de crédits', 'failed' => 'SMS non envoyé'][$result['sms']];
        }

        return implode(' · ', $parts);
    }

    /** Mot de passe provisoire lisible (sans caractères ambigus 0/O, 1/l/I). */
    public static function generatePassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $password = '';
        for ($i = 0; $i < 9; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }
}
