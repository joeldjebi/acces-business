<?php

namespace App\Services;

use App\Support\SmsSettings;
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
        $chain = SmsSettings::chain();
        if (!$chain) {
            Log::warning('SMS non envoyé : envoi de SMS désactivé sur la plateforme');

            return ['success' => false, 'message' => 'L’envoi de SMS est momentanément désactivé.'];
        }

        $result = ['success' => false, 'message' => self::FAILURE];
        foreach ($chain as $index => $provider) {
            if ($index > 0) {
                Log::warning('SMS : bascule sur l’agrégateur de secours', ['provider' => $provider]);
            }
            $result = $this->sendWith($provider, $to, $message, $remoteId);
            // Numéro invalide : inutile d'essayer un autre agrégateur.
            if (($result['success'] ?? false) || ($result['code'] ?? null) === -2 || ($result['invalid'] ?? false)) {
                return $result;
            }
        }

        return $result;
    }

    /** Envoi par un agrégateur donné, sans secours (utilisé aussi pour les SMS de test). */
    public function sendWith(string $provider, string $to, string $message, ?string $remoteId = null): array
    {
        $msisdn = self::normalizePhone($to);
        if (!$msisdn) {
            return ['success' => false, 'invalid' => true, 'message' => 'Numéro de téléphone invalide.'];
        }

        // Garantit un seul SMS, même si l'appelant a oublié de passer par SmsText::render().
        $text = SmsText::cut(SmsText::gsm($message), SmsText::MAX);

        return match ($provider) {
            'mtarget' => $this->sendViaMtarget($msisdn, $text, $remoteId),
            default => ['success' => false, 'message' => self::FAILURE],
        };
    }

    private function sendViaMtarget(string $msisdn, string $text, ?string $remoteId): array
    {
        $config = SmsSettings::config('mtarget') + [
            'timeout' => config('services.mtarget.timeout', 30),
            'verify_ssl' => config('services.mtarget.verify_ssl', true),
        ];
        if (empty($config['url']) || empty($config['username']) || empty($config['password'])) {
            Log::error('SMS non envoyé : identifiants MTarget manquants');

            return ['success' => false, 'message' => self::FAILURE];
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
            ];
        } catch (\Throwable $e) {
            Log::error('MTarget : envoi SMS impossible', ['to' => $msisdn, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => self::FAILURE];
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
