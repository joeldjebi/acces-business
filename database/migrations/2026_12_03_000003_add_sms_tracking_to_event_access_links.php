<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_access_links', function (Blueprint $table) {
            // Suivi de l'invitation par SMS : sent, failed, no_credit, no_phone (null = pas demandé).
            $table->string('sms_status', 20)->nullable()->after('est_utilise');
            $table->timestamp('sms_sent_at')->nullable()->after('sms_status');
            $table->string('sms_ticket', 64)->nullable()->after('sms_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_access_links', function (Blueprint $table) {
            $table->dropColumn(['sms_status', 'sms_sent_at', 'sms_ticket']);
        });
    }
};
