<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            // Paiement du billet pour les événements payants (FineoPay).
            $table->string('payment_status', 20)->nullable()->after('statut_reponse');
            $table->unsignedInteger('payment_amount')->nullable()->after('payment_status');
            $table->string('payment_reference', 64)->nullable()->unique()->after('payment_amount');
            $table->string('payment_transaction', 64)->nullable()->after('payment_reference');
            $table->string('payment_channel', 30)->nullable()->after('payment_transaction');
            $table->timestamp('paid_at')->nullable()->after('payment_channel');
            // Réponse choisie par l'invité, appliquée une fois le paiement confirmé.
            $table->json('pending_response')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropUnique(['payment_reference']);
            $table->dropColumn(['payment_status', 'payment_amount', 'payment_reference', 'payment_transaction', 'payment_channel', 'paid_at', 'pending_response']);
        });
    }
};
