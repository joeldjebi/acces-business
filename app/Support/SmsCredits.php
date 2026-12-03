<?php

namespace App\Support;

use App\Models\CommunicationCreditBalance;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Crédits SMS d'une structure : 1 SMS envoyé = 1 crédit (les SMS sont limités à 159 caractères).
 */
class SmsCredits
{
    public static function remaining(?Organization $organization): int
    {
        if (!$organization) {
            return 0;
        }

        $balance = CommunicationCreditBalance::where('organization_id', $organization->id)->where('channel', 'sms')->first();

        return max(0, (int) ($balance?->remaining ?? 0));
    }

    /**
     * Réserve un crédit avant l'envoi (verrou : deux envois simultanés ne peuvent pas dépasser le solde).
     * Renvoie false s'il n'y a plus de crédit.
     */
    public static function take(Organization $organization): bool
    {
        return DB::transaction(function () use ($organization) {
            $balance = CommunicationCreditBalance::where('organization_id', $organization->id)->where('channel', 'sms')->lockForUpdate()->first();
            if (!$balance || $balance->remaining < 1) {
                return false;
            }
            $balance->increment('used');

            return true;
        });
    }

    /** Rend le crédit réservé si le SMS n'a finalement pas pu partir. */
    public static function refund(Organization $organization): void
    {
        CommunicationCreditBalance::where('organization_id', $organization->id)->where('channel', 'sms')->where('used', '>', 0)->decrement('used');
    }
}
