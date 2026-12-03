<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_access_links', function (Blueprint $table) {
            // Code court pour les SMS (lien du type domaine.com/i/Ab3xK9mQ).
            $table->string('short_code', 12)->nullable()->unique()->after('token_unique');
        });

        DB::table('event_access_links')->whereNull('short_code')->orderBy('id')->each(function ($link) {
            do {
                $code = Str::random(8);
            } while (DB::table('event_access_links')->where('short_code', $code)->exists());
            DB::table('event_access_links')->where('id', $link->id)->update(['short_code' => $code]);
        });
    }

    public function down(): void
    {
        Schema::table('event_access_links', function (Blueprint $table) {
            $table->dropUnique(['short_code']);
            $table->dropColumn('short_code');
        });
    }
};
