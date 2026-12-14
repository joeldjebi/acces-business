<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super administrateur de la plateforme : un seul compte, le plus ancien administrateur plateforme.
 * Il est le seul à pouvoir créer ou retirer d'autres administrateurs, et son compte est protégé
 * (ni suppression, ni modification de son identité ou de son rôle).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_owner')->default(false)->after('role');
        });

        $ownerId = DB::table('users')->where('role', 'platform_admin')->orderBy('id')->value('id');
        if ($ownerId) {
            DB::table('users')->where('id', $ownerId)->update(['is_platform_owner' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_owner');
        });
    }
};
