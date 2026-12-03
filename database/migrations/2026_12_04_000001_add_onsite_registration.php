<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inscriptions sur place par les agents d'accueil :
 * - autorisation par événement ;
 * - origine de l'inscription et agent qui l'a faite ;
 * - email facultatif (un invité sur place peut ne donner que son nom).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('allow_onsite_registration')->default(false)->after('capacite_maximale');
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('source', 20)->nullable()->after('statut_reponse');
            $table->foreignId('registered_by')->nullable()->after('source')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_by');
            $table->dropColumn('source');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('allow_onsite_registration');
        });
    }
};
