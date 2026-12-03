<?php

namespace App\Http\Controllers;

use App\Models\BillingInvoice;
use App\Services\BillingPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FineopayController extends Controller
{
    /**
     * Retour de l'utilisateur après le paiement (?reference=TRX…&syncRef=…&status=success|failed).
     * Le statut de l'URL n'est pas fiable : la transaction est relue auprès de FineoPay.
     */
    public function return(Request $request, BillingPaymentService $payments, string $invoice)
    {
        $invoice = BillingInvoice::forOrganization(auth()->user()->organization_id)
            ->where('reference', $invoice)
            ->firstOrFail();

        $status = $payments->confirm($invoice, $request->query('reference'));
        $isCredits = ($invoice->metadata['type'] ?? null) === 'communication_credits';
        $redirect = redirect()->route($isCredits ? 'saas.communications' : 'saas.billing');

        return match ($status) {
            'paid' => $redirect->with('success', $isCredits
                ? 'Paiement confirmé : vos crédits ont été ajoutés.'
                : 'Paiement confirmé : votre abonnement est actif.'),
            'failed' => $redirect->with('error', 'Le paiement n’a pas abouti. Aucun montant n’a été débité ; vous pouvez réessayer.'),
            default => $redirect->with('warning', 'Votre paiement est en cours de vérification. Il sera pris en compte automatiquement dès sa confirmation.'),
        };
    }

    /**
     * Notification serveur à serveur envoyée par FineoPay. Sécurisée par le jeton secret placé dans l'URL.
     */
    public function callback(Request $request, BillingPaymentService $payments, string $token)
    {
        $expected = (string) config('services.fineopay.callback_token');
        if ($expected === '' || !hash_equals($expected, $token)) {
            Log::warning('FineoPay : callback refusé (jeton invalide)', ['ip' => $request->ip()]);

            return response()->json(['received' => false], 403);
        }

        // Billet d'un événement payant (référence TKT-…).
        if (str_starts_with((string) $request->input('syncRef'), 'TKT-')) {
            $registration = \App\Models\EventRegistration::where('payment_reference', (string) $request->input('syncRef'))->first();
            if (!$registration) {
                return response()->json(['received' => true]);
            }

            $tickets = app(EventRegistrationController::class);
            [$status, $justPaid] = $tickets->confirmTicketPayment($registration, (string) $request->input('reference'), $request);
            if ($justPaid) {
                $registration->refresh();
                $pending = $registration->pending_response ?? [];
                $tickets->applyResponse($request, $registration->event, $registration, $pending, $pending['verified_email'] ?? $registration->email);
            }

            return response()->json(['received' => true, 'status' => $status]);
        }

        $invoice = BillingInvoice::where('reference', (string) $request->input('syncRef'))->first();
        if (!$invoice) {
            Log::warning('FineoPay : callback pour une facture inconnue', ['sync_ref' => $request->input('syncRef'), 'reference' => $request->input('reference')]);

            return response()->json(['received' => true]);
        }

        $status = $payments->confirm($invoice, (string) $request->input('reference'));

        return response()->json(['received' => true, 'status' => $status]);
    }
}
