<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les ceintures noires du registre (saisies à part, sans fiche disciple) paient aussi la
 * licence régionale : un paiement porte soit un disciple, soit une ceinture noire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licence_paiements', function (Blueprint $table) {
            $table->unsignedBigInteger('disciple_id')->nullable()->change();
            $table->foreignId('ceinture_noire_id')->nullable()->after('disciple_id')
                ->constrained('ceintures_noires_manuelles')->cascadeOnDelete();
            $table->index(['ligue_id', 'annee', 'ceinture_noire_id']);
        });
    }

    public function down(): void
    {
        Schema::table('licence_paiements', function (Blueprint $table) {
            $table->dropIndex(['ligue_id', 'annee', 'ceinture_noire_id']);
            $table->dropConstrainedForeignId('ceinture_noire_id');
        });
    }
};
