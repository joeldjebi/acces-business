<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Services d'envoi des emails, définis par l'administrateur de la plateforme.
 *
 * - "mailjet" : API Mailjet (clés saisies dans la console, sinon celles du .env)
 * - "smtp"    : serveur SMTP (champs vides = valeurs MAIL_* du .env)
 *
 * Chaque service peut être activé ou non. Le service principal envoie tous les emails ;
 * si le secours est activé et qu'un envoi échoue, l'autre service actif prend le relais.
 */
class MailSettings
{
    public const KEY = 'mail_delivery';
    public const PROVIDERS = ['mailjet', 'smtp'];
    public const LABELS = ['mailjet' => 'Mailjet', 'smtp' => 'Serveur SMTP'];

    private static function stored(): array
    {
        return PlatformSetting::get(self::KEY, []) ?: [];
    }

    public static function get(): array
    {
        $stored = self::stored();
        $provider = in_array($stored['provider'] ?? null, self::PROVIDERS, true) ? $stored['provider'] : 'mailjet';
        // Réglages antérieurs : seul le service choisi était actif.
        $enabled = $stored['enabled'] ?? [$provider => true];

        return [
            'provider' => $provider,
            'enabled' => collect(self::PROVIDERS)->mapWithKeys(fn ($p) => [$p => $p === $provider || !empty($enabled[$p])])->all(),
            'fallback' => (bool) ($stored['fallback'] ?? false),
            'host' => $stored['host'] ?? null,
            'port' => $stored['port'] ?? null,
            'encryption' => $stored['encryption'] ?? null,
            'username' => $stored['username'] ?? null,
            'has_password' => !empty($stored['password']),
            'from_email' => $stored['from_email'] ?? null,
            'from_name' => $stored['from_name'] ?? null,
            'mailjet_public' => $stored['mailjet']['api_key_public'] ?? null,
            'mailjet_has_private' => !empty($stored['mailjet']['api_key_private']),
            'mailjet_from_email' => $stored['mailjet']['from_email'] ?? null,
            'mailjet_from_name' => $stored['mailjet']['from_name'] ?? null,
        ];
    }

    public static function provider(): string
    {
        return self::get()['provider'];
    }

    /** Ordre d'essai : le service principal, puis les autres services actifs si le secours est activé. */
    public static function chain(): array
    {
        $settings = self::get();
        $chain = [$settings['provider']];
        if ($settings['fallback']) {
            foreach (self::PROVIDERS as $p) {
                if ($p !== $settings['provider'] && $settings['enabled'][$p]) {
                    $chain[] = $p;
                }
            }
        }

        return $chain;
    }

    /** Configuration Mailjet effective : console, sinon .env. */
    public static function mailjet(): array
    {
        $stored = self::stored()['mailjet'] ?? [];

        return [
            'api_key_public' => ($stored['api_key_public'] ?? null) ?: config('services.mailjet.api_key_public'),
            'api_key_private' => self::decrypt($stored['api_key_private'] ?? null) ?? config('services.mailjet.api_key_private'),
            'from_email' => ($stored['from_email'] ?? null) ?: config('services.mailjet.from_email'),
            'from_name' => ($stored['from_name'] ?? null) ?: config('services.mailjet.from_name'),
        ];
    }

    public static function mailjetConfigured(): bool
    {
        $config = self::mailjet();

        return $config['api_key_public'] && $config['api_key_private'];
    }

    /**
     * Configuration SMTP effective : réglages de la plateforme, sinon valeurs du .env.
     */
    public static function smtp(): array
    {
        $stored = self::stored();
        $password = self::decrypt($stored['password'] ?? null);
        $encryption = $stored['encryption'] ?? null;

        return [
            'transport' => 'smtp',
            // "ssl" = connexion chiffrée dès le départ (port 465) ; sinon STARTTLS est négocié automatiquement.
            'scheme' => $encryption === 'ssl' ? 'smtps' : (($encryption === null && config('mail.mailers.smtp.scheme')) ? config('mail.mailers.smtp.scheme') : 'smtp'),
            'host' => ($stored['host'] ?? null) ?: config('mail.mailers.smtp.host'),
            'port' => (int) (($stored['port'] ?? null) ?: config('mail.mailers.smtp.port')),
            'username' => ($stored['username'] ?? null) ?: config('mail.mailers.smtp.username'),
            'password' => $password ?? config('mail.mailers.smtp.password'),
            'timeout' => 20,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
            'from_email' => ($stored['from_email'] ?? null) ?: config('mail.from.address'),
            'from_name' => ($stored['from_name'] ?? null) ?: config('mail.from.name'),
        ];
    }

    public static function save(array $values): void
    {
        $current = self::stored();
        $currentMailjet = $current['mailjet'] ?? [];

        $enabled = collect(self::PROVIDERS)->mapWithKeys(fn ($p) => [$p => !empty($values['enabled'][$p]) || $p === $values['provider']])->all();

        $data = [
            'provider' => $values['provider'],
            'enabled' => $enabled,
            'fallback' => !empty($values['fallback']),
            'host' => $values['host'] ?? null,
            'port' => $values['port'] ?? null,
            'encryption' => $values['encryption'] ?? null,
            'username' => $values['username'] ?? null,
            'from_email' => $values['from_email'] ?? null,
            'from_name' => $values['from_name'] ?? null,
            // Secrets chiffrés ; champ vide = on garde la valeur déjà enregistrée.
            'password' => !empty($values['password']) ? Crypt::encryptString($values['password']) : ($current['password'] ?? null),
            'mailjet' => [
                'api_key_public' => $values['mailjet_public'] ?? null,
                'api_key_private' => !empty($values['mailjet_private']) ? Crypt::encryptString($values['mailjet_private']) : ($currentMailjet['api_key_private'] ?? null),
                'from_email' => $values['mailjet_from_email'] ?? null,
                'from_name' => $values['mailjet_from_name'] ?? null,
            ],
        ];

        if (!empty($values['remove_password'])) {
            $data['password'] = null;
        }
        if (!empty($values['remove_mailjet_private'])) {
            $data['mailjet']['api_key_private'] = null;
        }

        PlatformSetting::put(self::KEY, $data);
    }

    private static function decrypt(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
