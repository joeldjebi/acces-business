<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rôle « scanner » : agents d'accueil qui scannent les invitations (connexion par téléphone).
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('platform_admin','super_admin','admin','manager','moderateur','scanner') NULL DEFAULT 'moderateur'");
            DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NULL');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->unique()->after('email');
            $table->boolean('must_change_password')->default(false)->after('password');
        });

        // Événements sur lesquels chaque scanner est autorisé.
        Schema::create('event_scanner', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_scanner');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'must_change_password']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::table('users')->where('role', 'scanner')->delete();
            DB::statement("ALTER TABLE users MODIFY role ENUM('platform_admin','super_admin','admin','manager','moderateur') NULL DEFAULT 'moderateur'");
        }
    }
};
