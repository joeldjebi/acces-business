<?php

namespace App\Support;

/**
 * Catalogue des fournisseurs d'envoi pris en charge (emails et SMS).
 *
 * Chaque fournisseur déclare ses champs : nom => [libellé, type, options].
 * Types : text, email, url, number, secret (chiffré), select, textarea.
 * Options : required, default, choices (select), help, env (clé de config .env, utilisée seulement pour les comptes historiques).
 * Pour ajouter un fournisseur : le déclarer ici, puis coder son envoi dans EmailDriverService ou SmsService.
 */
class DeliveryProviders
{
    public const CHANNELS = ['mail', 'sms'];

    public static function all(string $channel): array
    {
        return $channel === 'sms' ? self::sms() : self::mail();
    }

    public static function get(string $channel, string $driver): ?array
    {
        return self::all($channel)[$driver] ?? null;
    }

    private static function mail(): array
    {
        $from = [
            'from_email' => ['Adresse d’expédition', 'email', ['required' => true]],
            'from_name' => ['Nom d’expéditeur', 'text', []],
        ];

        return [
            'mailjet' => [
                'label' => 'Mailjet', 'icon' => 'bi-cloud-arrow-up', 'text' => 'API Mailjet : délivrabilité et suivi des envois.',
                'fields' => [
                    'api_key_public' => ['Clé API publique', 'text', ['required' => true, 'env' => 'services.mailjet.api_key_public']],
                    'api_key_private' => ['Clé API secrète', 'secret', ['required' => true, 'env' => 'services.mailjet.api_key_private']],
                    'from_email' => ['Adresse d’expédition', 'email', ['required' => true, 'env' => 'services.mailjet.from_email']],
                    'from_name' => ['Nom d’expéditeur', 'text', ['env' => 'services.mailjet.from_name']],
                ],
            ],
            'smtp' => [
                'label' => 'Serveur SMTP', 'icon' => 'bi-hdd-network', 'text' => 'Votre serveur de messagerie (LWS, Gmail, Office 365…).',
                'fields' => [
                    'host' => ['Serveur', 'text', ['required' => true, 'env' => 'mail.mailers.smtp.host', 'placeholder' => 'mail.exemple.com']],
                    'port' => ['Port', 'number', ['env' => 'mail.mailers.smtp.port', 'placeholder' => '465']],
                    'encryption' => ['Sécurité', 'select', ['choices' => ['' => 'Automatique (STARTTLS, port 587)', 'ssl' => 'SSL (port 465)'], 'env' => 'mail.mailers.smtp.scheme']],
                    'username' => ['Identifiant', 'text', ['env' => 'mail.mailers.smtp.username']],
                    'password' => ['Mot de passe', 'secret', ['env' => 'mail.mailers.smtp.password']],
                    'from_email' => ['Adresse d’expédition', 'email', ['required' => true, 'env' => 'mail.from.address']],
                    'from_name' => ['Nom d’expéditeur', 'text', ['env' => 'mail.from.name']],
                ],
            ],
            'brevo' => [
                'label' => 'Brevo', 'icon' => 'bi-envelope-paper', 'text' => 'Ex-Sendinblue : API transactionnelle.',
                'fields' => ['api_key' => ['Clé API (v3)', 'secret', ['required' => true]]] + $from,
            ],
            'sendgrid' => [
                'label' => 'SendGrid', 'icon' => 'bi-envelope-arrow-up', 'text' => 'API Twilio SendGrid.',
                'fields' => ['api_key' => ['Clé API', 'secret', ['required' => true]]] + $from,
            ],
            'mailgun' => [
                'label' => 'Mailgun', 'icon' => 'bi-mailbox', 'text' => 'API Mailgun (région US ou UE).',
                'fields' => [
                    'domain' => ['Domaine d’envoi', 'text', ['required' => true, 'placeholder' => 'mg.exemple.com']],
                    'api_key' => ['Clé API', 'secret', ['required' => true]],
                    'region' => ['Région', 'select', ['choices' => ['us' => 'États-Unis', 'eu' => 'Europe'], 'default' => 'us']],
                ] + $from,
            ],
            'resend' => [
                'label' => 'Resend', 'icon' => 'bi-send-check', 'text' => 'API Resend.',
                'fields' => ['api_key' => ['Clé API', 'secret', ['required' => true]]] + $from,
            ],
        ];
    }

    private static function sms(): array
    {
        return [
            'mtarget' => [
                'label' => 'MTarget', 'icon' => 'bi-broadcast', 'text' => 'Agrégateur SMS prépayé, envoi international.',
                'fields' => [
                    'url' => ['URL de l’API', 'url', ['required' => true, 'env' => 'services.mtarget.url', 'default' => 'https://api-public-2.mtarget.fr/messages']],
                    'username' => ['Identifiant', 'text', ['required' => true, 'env' => 'services.mtarget.username']],
                    'password' => ['Mot de passe', 'secret', ['required' => true, 'env' => 'services.mtarget.password']],
                    'sender' => ['Expéditeur (11 caractères max.)', 'text', ['env' => 'services.mtarget.sender', 'max' => 11]],
                ],
            ],
            'orange' => [
                'label' => 'Orange SMS API', 'icon' => 'bi-phone', 'text' => 'API Orange Developer (Côte d’Ivoire et Afrique).',
                'fields' => [
                    'client_id' => ['Client ID', 'text', ['required' => true]],
                    'client_secret' => ['Client secret', 'secret', ['required' => true]],
                    'sender_number' => ['Numéro expéditeur du contrat', 'text', ['required' => true, 'placeholder' => '+2250000000000', 'help' => 'Numéro « senderAddress » fourni par Orange.']],
                    'sender_name' => ['Nom d’expéditeur (si autorisé)', 'text', ['max' => 11]],
                ],
            ],
            'infobip' => [
                'label' => 'Infobip', 'icon' => 'bi-globe2', 'text' => 'Agrégateur international.',
                'fields' => [
                    'base_url' => ['URL de base', 'url', ['required' => true, 'placeholder' => 'https://xxxxx.api.infobip.com']],
                    'api_key' => ['Clé API', 'secret', ['required' => true]],
                    'sender' => ['Expéditeur', 'text', ['max' => 11]],
                ],
            ],
            'twilio' => [
                'label' => 'Twilio', 'icon' => 'bi-chat-square-dots', 'text' => 'API Twilio Messaging.',
                'fields' => [
                    'account_sid' => ['Account SID', 'text', ['required' => true]],
                    'auth_token' => ['Auth token', 'secret', ['required' => true]],
                    'from' => ['Expéditeur', 'text', ['required' => true, 'help' => 'Numéro Twilio (+1…), nom alphanumérique, ou Messaging Service SID (MG…).']],
                ],
            ],
            'vonage' => [
                'label' => 'Vonage', 'icon' => 'bi-chat-left-text', 'text' => 'Ex-Nexmo : API SMS.',
                'fields' => [
                    'api_key' => ['Clé API', 'text', ['required' => true]],
                    'api_secret' => ['Secret API', 'secret', ['required' => true]],
                    'from' => ['Expéditeur', 'text', ['required' => true, 'max' => 11]],
                ],
            ],
            'http' => [
                'label' => 'API HTTP personnalisée', 'icon' => 'bi-code-slash', 'text' => 'Tout autre agrégateur disposant d’une API HTTP.',
                'fields' => [
                    'url' => ['URL de l’API', 'url', ['required' => true, 'help' => 'Variables possibles dans l’URL et le corps : {to}, {to_digits}, {message}, {sender}.']],
                    'method' => ['Méthode', 'select', ['choices' => ['POST' => 'POST', 'GET' => 'GET'], 'default' => 'POST']],
                    'format' => ['Format du corps', 'select', ['choices' => ['json' => 'JSON', 'form' => 'Formulaire (x-www-form-urlencoded)'], 'default' => 'json']],
                    'body' => ['Corps de la requête', 'textarea', ['default' => '{"to": "{to}", "message": "{message}", "sender": "{sender}"}', 'help' => 'JSON, ou paires clé=valeur séparées par & pour le format formulaire.']],
                    'auth_header' => ['En-tête d’authentification', 'text', ['placeholder' => 'Authorization']],
                    'auth_value' => ['Valeur de l’en-tête', 'secret', ['placeholder' => 'Bearer …']],
                    'sender' => ['Expéditeur', 'text', ['max' => 11]],
                    'success_contains' => ['Texte attendu dans la réponse', 'text', ['help' => 'Facultatif : sinon, toute réponse HTTP 2xx compte comme un succès.']],
                ],
            ],
        ];
    }
}
