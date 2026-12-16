<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cartes de licence de la salle payantes : tarif de la salle par année, paiements par
 * disciple (les paiements faits ensemble partagent la référence du reçu groupé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carte_salle_tarifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salle_id')->constrained('salles')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->decimal('montant', 12, 2);
            $table->timestamps();
            $table->unique(['salle_id', 'annee']);
        });

        Schema::create('carte_salle_paiements', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->index();
            $table->foreignId('disciple_id')->constrained('disciples')->cascadeOnDelete();
            $table->foreignId('salle_id')->constrained('salles')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->decimal('montant', 12, 2);
            $table->string('mode_paiement', 20);
            $table->string('reference_paiement', 100)->nullable();
            $table->date('date_paiement');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['salle_id', 'annee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carte_salle_paiements');
        Schema::dropIfExists('carte_salle_tarifs');
    }
};
