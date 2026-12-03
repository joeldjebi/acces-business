<?php

namespace App\Services;

use App\Support\DeliverySettings;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envoi des emails par SMTP (réglages définis dans la console plateforme).
 * Même format de retour que MailjetService.
 */
class SmtpMailService
{
    private const MAILER = 'platform_smtp';

    /** Configuration du transport SMTP à partir des champs d'un compte. */
    public static function transportConfig(array $config): array
    {
        // « smtps » : valeur MAIL_SCHEME du .env équivalente à SSL.
        $encryption = in_array($config['encryption'] ?? null, ['ssl', 'smtps'], true) ? 'ssl' : null;

        return [
            'transport' => 'smtp',
            // "ssl" = connexion chiffrée dès le départ (port 465) ; sinon STARTTLS est négocié automatiquement.
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $config['host'] ?? null,
            'port' => (int) (($config['port'] ?? null) ?: ($encryption === 'ssl' ? 465 : 587)),
            'username' => $config['username'] ?? null,
            'password' => $config['password'] ?? null,
            'timeout' => 20,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
            'from_email' => $config['from_email'] ?? null,
            'from_name' => $config['from_name'] ?? null,
        ];
    }

    /**
     * @param array|null $attachments [['ContentType' => '...', 'Filename' => '...', 'Base64Content' => '...']]
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $textPart,
        string $htmlPart,
        ?string $fromEmail = null,
        ?string $fromName = null,
        ?array $attachments = null,
        ?array $smtp = null
    ): array {
        if ($smtp === null) {
            $account = collect(DeliverySettings::get('mail')['accounts'])->firstWhere('driver', 'smtp');
            $smtp = self::transportConfig($account ? DeliverySettings::config('mail', $account) : []);
        }
        $fromEmail ??= $smtp['from_email'];
        $fromName ??= $smtp['from_name'];

        if (!$smtp['host'] || !$fromEmail) {
            Log::error('SMTP : hôte ou adresse d’expédition non configuré');

            return ['success' => false, 'message' => 'L’email n’a pas pu être envoyé. Réessayez plus tard.', 'error' => 'missing_config: ' . (!$smtp['host'] ? 'serveur SMTP' : 'adresse d’expédition')];
        }

        // Mailer construit à la volée avec les réglages courants.
        config(['mail.mailers.' . self::MAILER => collect($smtp)->except(['from_email', 'from_name'])->all()]);
        app('mail.manager')->purge(self::MAILER);

        try {
            Mail::mailer(self::MAILER)->send([], [], function (Message $message) use ($toEmail, $toName, $subject, $textPart, $htmlPart, $fromEmail, $fromName, $attachments) {
                $message->to($toEmail, $toName)
                    ->from($fromEmail, $fromName)
                    ->subject($subject)
                    ->html($htmlPart)
                    ->text($textPart);

                foreach ($attachments ?? [] as $attachment) {
                    $message->attachData(base64_decode($attachment['Base64Content']), $attachment['Filename'], ['mime' => $attachment['ContentType'] ?? 'application/octet-stream']);
                }
            });

            return ['success' => true, 'message' => 'Email envoyé avec succès'];
        } catch (\Throwable $e) {
            Log::error('SMTP : échec de l’envoi', ['to_email' => $toEmail, 'host' => $smtp['host'], 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'L’email n’a pas pu être envoyé. Réessayez plus tard.', 'error' => $e->getMessage()];
        }
    }
}
