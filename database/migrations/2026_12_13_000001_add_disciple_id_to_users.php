<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compte maître d'un athlète déjà enregistré comme disciple (combattant ceinture noire qui
 * tient une salle) : le compte est relié à sa fiche, pour ne compter la personne qu'une fois
 * dans les ceintures noires.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('disciple_id')->nullable()->after('salle_id')->constrained('disciples')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disciple_id');
        });
    }
};
