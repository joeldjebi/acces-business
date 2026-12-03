<?php

namespace App\Services;

use App\Models\BillingInvoice;
use App\Models\CommunicationCreditBalance;
use App\Models\CommunicationPackage;
use App\Models\Organization;
use App\Support\SaasPlans;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Paiement des abonnements et des crédits messages via FineoPay.
 *
 * 1. start*()  : crée une facture « pending » et un lien de paiement FineoPay.
 * 2. confirm() : appelé au retour de l'utilisateur ou par le callback FineoPay ; la transaction est relue
 *                auprès de l'API, puis l'abonnement ou les crédits sont appliqués une seule fois.
 */
class BillingPaymentService
{
    public function __construct(private FineopayService $fineopay)
    {
    }

    /**
     * @return array{invoice: BillingInvoice, url: ?string}
     */
    public function startSubscription(Organization $organization, string $planKey, string $cycle): array
    {
        $plan = SaasPlans::get($planKey);
        $isRenewal = $organization->plan === $planKey;

        $invoice = $this->createPendingInvoice($organization, 'SUB',
            ($isRenewal ? 'Renouvellement ' : 'Souscription ') . $plan['name'] . ' - cycle ' . ($cycle === 'yearly' ? 'annuel' : 'mensuel'),
            SaasPlans::price($plan, $cycle),
            $plan['currency'],
            [
                'type' => 'subscription',
                'plan' => $planKey,
                'plan_name' => $plan['name'],
                'billing_cycle' => $cycle,
                'action' => $isRenewal ? 'renewal' : 'subscription',
            ]
        );

        return ['invoice' => $invoice, 'url' => $this->checkoutLink($invoice, 'Abonnement ' . $plan['name'])];
    }

    /**
     * @return array{invoice: BillingInvoice, url: ?string}
     */
    public function startCredits(Organization $organization, CommunicationPackage $package, int $quantity, string $channelLabel): array
    {
        $invoice = $this->createPendingInvoice($organization, 'MSG',
            'Achat crédits ' . $channelLabel,
            $quantity * $package->unit_price,
            $package->currency,
            [
                'type' => 'communication_credits',
                'package_id' => $package->id,
                'package_name' => $package->name,
                'channel' => $package->channel,
                'quantity' => $quantity,
                'unit_price' => $package->unit_price,
            ]
        );

        return ['invoice' => $invoice, 'url' => $this->checkoutLink($invoice, $quantity . ' crédits ' . $channelLabel)];
    }

    /**
     * Vérifie la transaction FineoPay et applique le paiement. Renvoie le statut final de la facture :
     * « paid », « failed » ou « pending » (pas encore confirmé par FineoPay).
     */
    public function confirm(BillingInvoice $invoice, ?string $transactionReference): string
    {
        if ($invoice->status === 'paid' || !$transactionReference) {
            return $invoice->status;
        }

        $transaction = $this->fineopay->transaction($transactionReference);
        if (!$transaction) {
            return $invoice->status;
        }

        // La transaction doit bien concerner cette facture : sa référence figure dans l'URL de retour du lien.
        $redirectUrl = (string) data_get($transaction, 'payLink.redirectUrl', '');
        if (!str_contains($redirectUrl, $invoice->reference)) {
            Log::warning('FineoPay : transaction sans rapport avec la facture', ['invoice' => $invoice->reference, 'transaction' => $transactionReference]);

            return $invoice->status;
        }

        $status = strtolower((string) ($transaction['status'] ?? ''));

        return DB::transaction(function () use ($invoice, $transaction, $transactionReference, $status) {
            $invoice = BillingInvoice::whereKey($invoice->id)->lockForUpdate()->first();

            if ($invoice->status === 'paid') {
                return 'paid';
            }

            $meta = $invoice->metadata ?? [];
            $meta['fineopay_reference'] = $transactionReference;
            $meta['payment_operator'] = $transaction['canal'] ?? null;
            $meta['payment_operator_label'] = $this->channelLabel($transaction['canal'] ?? null);
            $meta['payment_phone'] = $transaction['clientAccountNumber'] ?? null;
            $meta['fees'] = $transaction['fees'] ?? null;

            if ($status !== 'success') {
                if ($status === 'failed') {
                    $invoice->update(['status' => 'failed', 'metadata' => $meta]);
                }

                return $invoice->status;
            }

            if ((int) ($transaction['amount'] ?? 0) < (int) $invoice->amount) {
                Log::error('FineoPay : montant payé inférieur au montant de la facture', ['invoice' => $invoice->reference, 'paid' => $transaction['amount'] ?? null, 'expected' => $invoice->amount]);

                return $invoice->status;
            }

            $period = $this->apply($invoice);
            $invoice->update(array_merge(['status' => 'paid', 'paid_at' => now(), 'metadata' => $meta], $period));

            return 'paid';
        });
    }

    /**
     * Applique le paiement : prolonge l'abonnement ou crédite le solde de messages.
     */
    private function apply(BillingInvoice $invoice): array
    {
        $meta = $invoice->metadata ?? [];
        $organization = Organization::whereKey($invoice->organization_id)->lockForUpdate()->first();

        if (($meta['type'] ?? null) === 'communication_credits') {
            $balance = CommunicationCreditBalance::firstOrCreate(
                ['organization_id' => $organization->id, 'channel' => $meta['channel']],
                ['purchased' => 0, 'used' => 0]
            );
            $balance->increment('purchased', (int) $meta['quantity']);

            return [];
        }

        $cycle = $meta['billing_cycle'] ?? 'monthly';
        // Un renouvellement prolonge la période en cours ; sinon la nouvelle période démarre aujourd'hui.
        $startsAt = $organization->subscription_ends_at && $organization->subscription_ends_at->isFuture()
            ? $organization->subscription_ends_at->copy()
            : now();
        $endsAt = $cycle === 'yearly' ? $startsAt->copy()->addYear() : $startsAt->copy()->addMonth();

        $settings = $organization->settings ?? [];
        $settings['billing_cycle'] = $cycle;
        $organization->update([
            'plan' => $meta['plan'],
            'status' => 'active',
            'subscription_ends_at' => $endsAt,
            'settings' => $settings,
        ]);

        return ['period_start' => $startsAt->toDateString(), 'period_end' => $endsAt->toDateString()];
    }

    private function createPendingInvoice(Organization $organization, string $prefix, string $description, int $amount, string $currency, array $meta): BillingInvoice
    {
        return BillingInvoice::create([
            'organization_id' => $organization->id,
            'reference' => $prefix . '-' . now()->format('YmdHis') . '-' . $organization->id . '-' . Str::upper(Str::random(4)),
            'description' => $description,
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'pending',
            'due_at' => now(),
            'metadata' => $meta + ['payment_provider' => 'fineopay'],
        ]);
    }

    private function checkoutLink(BillingInvoice $invoice, string $title): ?string
    {
        $url = $this->fineopay->createCheckoutLink(
            config('app.name') . ' · ' . $title . ' · ' . $invoice->reference,
            (int) $invoice->amount,
            $invoice->reference,
            route('fineopay.callback', ['token' => config('services.fineopay.callback_token')]),
            route('fineopay.return', ['invoice' => $invoice->reference])
        );

        if ($url) {
            $invoice->update(['metadata' => array_merge($invoice->metadata ?? [], ['checkout_link' => $url])]);
        } else {
            $invoice->update(['status' => 'failed']);
        }

        return $url;
    }

    private function channelLabel(?string $channel): string
    {
        return ['orange' => 'Orange Money', 'mtn' => 'MTN Money', 'moov' => 'Moov Money', 'wave' => 'Wave', 'fineo' => 'Compte Fineo'][$channel] ?? 'FineoPay';
    }
}
