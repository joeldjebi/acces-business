<?php

namespace App\Services;

use App\Support\DeliverySettings;
use App\Support\SmsText;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi de SMS par l'agrégateur actif (choisi dans la console plateforme), avec secours éventuel.
 * MTarget : authentification HTTP Basic.
 * Documentation : https://developers.m-target.com/
 * Chaque message est converti en GSM-7 et limité à 159 caractères : 1 message = 1 SMS = 1 crédit.
 */
class SmsService
{
    /** Indicatif par défaut pour les numéros locaux (Côte d'Ivoire). */
    private const DEFAULT_COUNTRY_CODE = '225';

    private const FAILURE = 'Le SMS n’a pas pu être envoyé. Réessayez plus tard.';

    /**
     * @return array{success: bool, message: string, ticket?: ?string, smscount?: int, code?: int, msisdn?: string}
     */
    public function send(string $to, string $message, ?string $remoteId = null): array
    {
        $chain = DeliverySettings::chain('sms');
        if (!$chain) {
            Log::warning('SMS non envoyé : envoi de SMS désactivé sur la plateforme');

            return ['success' => false, 'message' => 'L’envoi de SMS est momentanément désactivé.'];
        }

        $result = ['success' => false, 'message' => self::FAILURE];
        foreach ($chain as $index => $account) {
            if ($index > 0) {
                Log::warning('SMS : bascule sur l’agrégateur de secours', ['account' => $account['name']]);
            }
            $result = $this->sendWith($account, $to, $message, $remoteId);
            // Numéro invalide : inutile d'essayer un autre agrégateur.
            if (($result['success'] ?? false) || ($result['code'] ?? null) === -2 || ($result['invalid'] ?? false)) {
                return $result;
            }
        }

        return $result;
    }

    /** Envoi par un compte donné, sans secours (utilisé aussi pour les SMS de test). */
    public function sendWith(array $account, string $to, string $message, ?string $remoteId = null): array
    {
        $msisdn = self::normalizePhone($to);
        if (!$msisdn) {
            return ['success' => false, 'invalid' => true, 'message' => 'Numéro de téléphone invalide.'];
        }

        // Garantit un seul SMS, même si l'appelant a oublié de passer par SmsText::render().
        $text = SmsText::cut(SmsText::gsm($message), SmsText::MAX);

        $config = DeliverySettings::config('sms', $account);
        if (!DeliverySettings::configured('sms', $account)) {
            Log::error('SMS non envoyé : compte ' . $account['name'] . ' incomplet');

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'missing_config: ' . implode(', ', DeliverySettings::missingFields('sms', $account))];
        }

        try {
            return match ($account['driver']) {
                'mtarget' => $this->sendViaMtarget($config, $msisdn, $text, $remoteId),
                default => $this->sendViaApi($account['driver'], $config, $msisdn, $text),
            };
        } catch (\Throwable $e) {
            Log::error('SMS : envoi impossible via ' . $account['name'], ['to' => $msisdn, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'connection: ' . $e->getMessage()];
        }
    }

    /** Orange, Infobip, Twilio, Vonage et API HTTP personnalisée. */
    private function sendViaApi(string $driver, array $config, string $msisdn, string $text): array
    {
        $digits = ltrim($msisdn, '+');
        $sender = fn (string $key = 'sender') => mb_substr((string) ($config[$key] ?? ''), 0, 11) ?: null;

        switch ($driver) {
            case 'orange':
                $token = Http::asForm()->withBasicAuth($config['client_id'], $config['client_secret'])->acceptJson()->timeout(20)
                    ->post('https://api.orange.com/oauth/v3/token', ['grant_type' => 'client_credentials'])->json('access_token');
                if (!$token) {
                    Log::warning('Orange SMS : jeton refusé');

                    return ['success' => false, 'message' => self::FAILURE, 'http_code' => 401, 'error' => 'Jeton OAuth refusé par Orange (Client ID ou secret).'];
                }
                $from = 'tel:+' . ltrim(preg_replace('/\s+/', '', (string) $config['sender_number']), '+');
                $response = Http::withToken($token)->acceptJson()->timeout(30)
                    ->post('https://api.orange.com/smsmessaging/v1/outbound/' . rawurlencode($from) . '/requests', [
                        'outboundSMSMessageRequest' => array_filter([
                            'address' => 'tel:' . $msisdn,
                            'senderAddress' => $from,
                            'senderName' => $sender('sender_name'),
                            'outboundSMSTextMessage' => ['message' => $text],
                        ]),
                    ]);
                $success = $response->successful();
                break;

            case 'infobip':
                $response = Http::withHeaders(['Authorization' => 'App ' . $config['api_key']])->acceptJson()->timeout(30)
                    ->post(rtrim((string) $config['base_url'], '/') . '/sms/2/text/advanced', [
                        'messages' => [array_filter(['destinations' => [['to' => $digits]], 'from' => $sender(), 'text' => $text])],
                    ]);
                // Groupes Infobip : 1 = en attente, 3 = délivré ; 2, 4, 5 = refusé.
                $success = $response->successful() && in_array((int) $response->json('messages.0.status.groupId'), [1, 3], true);
                break;

            case 'twilio':
                $from = (string) $config['from'];
                $response = Http::asForm()->withBasicAuth($config['account_sid'], $config['auth_token'])->acceptJson()->timeout(30)
                    ->post('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($config['account_sid']) . '/Messages.json', [
                        'To' => $msisdn,
                        'Body' => $text,
                        str_starts_with($from, 'MG') ? 'MessagingServiceSid' : 'From' => $from,
                    ]);
                $success = $response->successful() && !in_array($response->json('status'), ['failed', 'undelivered'], true);
                break;

            case 'vonage':
                $response = Http::asForm()->acceptJson()->timeout(30)->post('https://rest.nexmo.com/sms/json', [
                    'api_key' => $config['api_key'],
                    'api_secret' => $config['api_secret'],
                    'from' => $sender('from'),
                    'to' => $digits,
                    'text' => $text,
                ]);
                $success = $response->successful() && (string) $response->json('messages.0.status') === '0';
                break;

            case 'http':
                $response = $this->sendViaCustomHttp($config, $msisdn, $digits, $text, $sender());
                $success = $response->successful() && (empty($config['success_contains']) || str_contains($response->body(), (string) $config['success_contains']));
                break;

            default:
                return ['success' => false, 'message' => self::FAILURE];
        }

        if (!$success) {
            Log::warning('SMS refusé par ' . $driver, ['to' => $msisdn, 'http_code' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
        }

        return array_filter([
            'success' => $success,
            'message' => $success ? 'SMS envoyé.' : self::FAILURE,
            'msisdn' => $msisdn,
            'http_code' => $success ? null : $response->status(),
            'error' => $success ? null : mb_substr($response->body(), 0, 500),
        ], fn ($v) => $v !== null);
    }

    /** API HTTP personnalisée : variables {to}, {to_digits}, {message}, {sender} dans l'URL et le corps. */
    private function sendViaCustomHttp(array $config, string $msisdn, string $digits, string $text, ?string $sender): \Illuminate\Http\Client\Response
    {
        $vars = ['{to}' => $msisdn, '{to_digits}' => $digits, '{message}' => $text, '{sender}' => (string) $sender];
        $url = strtr((string) $config['url'], array_map('rawurlencode', $vars));
        $request = Http::timeout(30);
        if (!empty($config['auth_header']) && !empty($config['auth_value'])) {
            $request = $request->withHeaders([$config['auth_header'] => $config['auth_value']]);
        }

        if (($config['method'] ?? 'POST') === 'GET') {
            return $request->get($url);
        }

        $body = (string) ($config['body'] ?? '');
        if (($config['format'] ?? 'json') === 'form') {
            parse_str($body, $fields);
            $fields = array_map(fn ($value) => is_string($value) ? strtr($value, $vars) : $value, $fields);

            return $request->asForm()->post($url, $fields);
        }

        // JSON : valeurs échappées pour rester valides à l'intérieur des guillemets du modèle.
        $escaped = array_map(fn ($value) => substr(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1), $vars);

        return $request->withBody(strtr($body, $escaped), 'application/json')->acceptJson()->post($url);
    }

    private function sendViaMtarget(array $config, string $msisdn, string $text, ?string $remoteId): array
    {
        $config += [
            'timeout' => config('services.mtarget.timeout', 30),
            'verify_ssl' => config('services.mtarget.verify_ssl', true),
        ];
        if (empty($config['url']) || empty($config['username']) || empty($config['password'])) {
            Log::error('SMS non envoyé : identifiants MTarget manquants');

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'missing_config: URL, identifiant ou mot de passe'];
        }

        $payload = array_filter([
            'msg' => $text,
            'msisdn' => $msisdn,
            'sender' => mb_substr((string) ($config['sender'] ?? ''), 0, 11) ?: null,
            'remoteid' => $remoteId,
        ], fn ($value) => $value !== null && $value !== '');

        try {
            $response = Http::withBasicAuth($config['username'], $config['password'])
                ->withOptions(['verify' => $config['verify_ssl'] ?? true])
                ->timeout($config['timeout'] ?? 30)
                ->acceptJson()
                ->asJson()
                ->post($config['url'], $payload);

            $result = $response->json('results.0') ?? [];
            $code = (int) ($result['code'] ?? -99);
            $success = $response->successful() && $code === 0;

            if (!$success) {
                Log::warning('MTarget : SMS refusé', ['to' => $msisdn, 'http_code' => $response->status(), 'result' => $result ?: $response->body()]);
            }

            return [
                'success' => $success,
                'message' => $success ? 'SMS envoyé.' : ($code === -2 ? 'Numéro de téléphone invalide.' : self::FAILURE),
                'ticket' => $result['ticket'] ?? null,
                'smscount' => (int) ($result['smscount'] ?? 0),
                'code' => $code,
                'msisdn' => $msisdn,
                'http_code' => $response->status(),
                'error' => $success ? null : ('MTarget ' . ($result ? 'code ' . $code . (isset($result['reason']) ? ' : ' . $result['reason'] : '') : 'HTTP ' . $response->status() . ' : ' . mb_substr($response->body(), 0, 300))),
            ];
        } catch (\Throwable $e) {
            Log::error('MTarget : envoi SMS impossible', ['to' => $msisdn, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => self::FAILURE, 'error' => 'connection: ' . $e->getMessage()];
        }
    }

    /**
     * Numéro au format international (+225…). Accepte 07 00 00 00 00, 0700000000, 225…, 00225…, +225….
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with(trim((string) $phone), '+')) {
            $international = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $international = substr($digits, 2);
        } elseif (str_starts_with($digits, self::DEFAULT_COUNTRY_CODE) && strlen($digits) > 10) {
            $international = $digits;
        } else {
            // Numéro local ivoirien à 10 chiffres (07…, 05…, 01…, 27…, 25…, 21…).
            $international = self::DEFAULT_COUNTRY_CODE . $digits;
        }

        return strlen($international) >= 8 && strlen($international) <= 15 ? '+' . $international : null;
    }
}
