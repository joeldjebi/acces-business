<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi des emails par les fournisseurs d'API autres que Mailjet et SMTP : Brevo, SendGrid, Mailgun, Resend.
 * Même format de retour que MailjetService ; pièces jointes au format Mailjet (ContentType, Filename, Base64Content).
 */
class EmailDriverService
{
    private const FAILURE = 'L’email n’a pas pu être envoyé. Réessayez plus tard.';

    public function send(
        string $driver,
        array $config,
        string $toEmail,
        string $toName,
        string $subject,
        string $textPart,
        string $htmlPart,
        ?string $fromEmail = null,
        ?string $fromName = null,
        ?array $attachments = null
    ): array {
        $fromEmail ??= $config['from_email'] ?? null;
        $fromName ??= ($config['from_name'] ?? null) ?: config('app.name');
        if (!$fromEmail || empty($config['api_key'])) {
            Log::error('Email : compte ' . $driver . ' incomplet (clé API ou adresse d’expédition manquante)');

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'missing_config: ' . (empty($config['api_key']) ? 'clé API' : 'adresse d’expédition')];
        }

        $attachments ??= [];

        try {
            $response = match ($driver) {
                'brevo' => Http::withHeaders(['api-key' => $config['api_key']])->acceptJson()->timeout(30)
                    ->post('https://api.brevo.com/v3/smtp/email', array_filter([
                        'sender' => ['email' => $fromEmail, 'name' => $fromName],
                        'to' => [['email' => $toEmail, 'name' => $toName]],
                        'subject' => $subject,
                        'htmlContent' => $htmlPart,
                        'textContent' => $textPart,
                        'attachment' => array_map(fn ($a) => ['content' => $a['Base64Content'], 'name' => $a['Filename']], $attachments) ?: null,
                    ])),
                'sendgrid' => Http::withToken($config['api_key'])->acceptJson()->timeout(30)
                    ->post('https://api.sendgrid.com/v3/mail/send', array_filter([
                        'personalizations' => [['to' => [['email' => $toEmail, 'name' => $toName]]]],
                        'from' => ['email' => $fromEmail, 'name' => $fromName],
                        'subject' => $subject,
                        'content' => [['type' => 'text/plain', 'value' => $textPart ?: ' '], ['type' => 'text/html', 'value' => $htmlPart]],
                        'attachments' => array_map(fn ($a) => ['content' => $a['Base64Content'], 'filename' => $a['Filename'], 'type' => $a['ContentType'] ?? 'application/octet-stream'], $attachments) ?: null,
                    ])),
                'mailgun' => $this->mailgun($config, $fromEmail, $fromName, $toEmail, $toName, $subject, $textPart, $htmlPart, $attachments),
                'resend' => Http::withToken($config['api_key'])->acceptJson()->timeout(30)
                    ->post('https://api.resend.com/emails', array_filter([
                        'from' => $fromName . ' <' . $fromEmail . '>',
                        'to' => [$toEmail],
                        'subject' => $subject,
                        'html' => $htmlPart,
                        'text' => $textPart,
                        'attachments' => array_map(fn ($a) => ['filename' => $a['Filename'], 'content' => $a['Base64Content']], $attachments) ?: null,
                    ])),
                default => null,
            };
        } catch (\Throwable $e) {
            Log::error('Email : échec de l’envoi via ' . $driver, ['to_email' => $toEmail, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'connection: ' . $e->getMessage()];
        }

        if (!$response instanceof Response) {
            return ['success' => false, 'message' => self::FAILURE];
        }

        if (!$response->successful()) {
            Log::warning('Email refusé par ' . $driver, ['to_email' => $toEmail, 'http_code' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            return ['success' => false, 'message' => self::FAILURE, 'http_code' => $response->status(), 'error' => mb_substr($response->body(), 0, 500)];
        }

        return ['success' => true, 'message' => 'Email envoyé avec succès', 'http_code' => $response->status()];
    }

    private function mailgun(array $config, string $fromEmail, string $fromName, string $toEmail, string $toName, string $subject, string $textPart, string $htmlPart, array $attachments): Response
    {
        $host = ($config['region'] ?? 'us') === 'eu' ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
        $request = Http::withBasicAuth('api', $config['api_key'])->acceptJson()->timeout(30)->asMultipart();
        foreach ($attachments as $a) {
            $request = $request->attach('attachment', base64_decode($a['Base64Content']), $a['Filename']);
        }

        return $request->post($host . '/v3/' . trim((string) $config['domain']) . '/messages', [
            'from' => $fromName . ' <' . $fromEmail . '>',
            'to' => $toName ? $toName . ' <' . $toEmail . '>' : $toEmail,
            'subject' => $subject,
            'text' => $textPart,
            'html' => $htmlPart,
        ]);
    }
}
