<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un membre de la délégation n'est pas forcément un disciple : maître d'une salle, membre
 * du bureau de la ligue ou personne extérieure. On garde le lien et sa qualité.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selection_delegues', function (Blueprint $table) {
            $table->string('origine', 10)->nullable()->after('disciple_id'); // bureau | maitre | disciple (null : saisie libre)
            $table->foreignId('user_id')->nullable()->after('origine')->constrained('users')->nullOnDelete();
            $table->foreignId('maitre_id')->nullable()->after('user_id')->constrained('maitres')->nullOnDelete();
            $table->string('qualite', 160)->nullable()->after('fonction_precision');   // « Maître — Nieleni », « Président de la ligue »
            $table->string('grade_libelle', 60)->nullable()->after('grade_id');        // grade écrit (fiche maître)
        });
    }

    public function down(): void
    {
        Schema::table('selection_delegues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('maitre_id');
            $table->dropColumn(['origine', 'qualite', 'grade_libelle']);
        });
    }
};
