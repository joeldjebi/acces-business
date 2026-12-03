<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client de l'API FineoPay (liens de paiement Mobile Money / Wave / carte).
 * Documentation : https://devsandbox.fineopay.com/
 */
class FineopayService
{
    public function isConfigured(): bool
    {
        return (bool) (config('services.fineopay.business_code') && config('services.fineopay.api_key'));
    }

    /**
     * Crée un lien de paiement et renvoie son URL, ou null en cas d'échec.
     * Montant en XOF (entier). $syncRef est notre référence, renvoyée par FineoPay au retour et au callback.
     */
    public function createCheckoutLink(string $title, int $amount, string $syncRef, string $callbackUrl, string $redirectUrl): ?string
    {
        try {
            $response = $this->client()->post(config('services.fineopay.checkout_path', '/checkout-link'), [
                'title' => $title,
                'amount' => $amount,
                'syncRef' => $syncRef,
                'callbackUrl' => $callbackUrl,
                'redirectUrl' => $redirectUrl,
                'autoRedirect' => true,
            ]);

            $link = $response->json('data.checkoutLink');

            if (!$response->successful() || !$link) {
                Log::error('FineoPay : création du lien de paiement refusée', [
                    'sync_ref' => $syncRef,
                    'http_code' => $response->status(),
                    'response' => $response->json() ?? $response->body(),
                ]);

                return null;
            }

            return $link;
        } catch (\Throwable $e) {
            Log::error('FineoPay : création du lien de paiement impossible', ['sync_ref' => $syncRef, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Détail d'une transaction FineoPay (référence TRX…), ou null si introuvable / indisponible.
     */
    public function transaction(string $reference): ?array
    {
        try {
            $response = $this->client()->get('/transactions/' . rawurlencode($reference));

            if (!$response->successful()) {
                Log::warning('FineoPay : transaction introuvable', ['reference' => $reference, 'http_code' => $response->status(), 'response' => $response->json() ?? $response->body()]);

                return null;
            }

            $data = $response->json('data.transaction');

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::error('FineoPay : vérification de transaction impossible', ['reference' => $reference, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('services.fineopay.base_url'))
            ->withHeaders([
                'businessCode' => (string) config('services.fineopay.business_code'),
                'apiKey' => (string) config('services.fineopay.api_key'),
            ])
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }
}
