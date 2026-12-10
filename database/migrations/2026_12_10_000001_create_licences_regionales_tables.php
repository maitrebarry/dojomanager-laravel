<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licence régionale payante : chaque ligue fixe son tarif pour l'année, et la carte
 * régionale d'un disciple ne s'imprime qu'une fois sa licence de l'année payée. Un même
 * reçu (reference) regroupe les disciples payés ensemble (une salle, « SANS SALLE »…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('licence_tarifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ligue_id')->constrained('ligues')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->decimal('montant', 10, 2);
            $table->timestamps();
            $table->unique(['ligue_id', 'annee']);
        });

        Schema::create('licence_paiements', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 30)->index();
            $table->foreignId('disciple_id')->constrained('disciples')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('ligue_id')->constrained('ligues')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            // Salle du disciple au moment du paiement (le reçu reste juste s'il change de salle).
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->string('salle_nom', 150)->nullable();
            $table->decimal('montant', 10, 2);
            $table->string('mode_paiement', 30);
            $table->string('reference_paiement', 100)->nullable();
            $table->date('date_paiement');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Pas d'unicité (disciple, année) en base : la fusion de deux fiches en doublon
            // peut réunir deux paiements de la même année, qu'il faut alors voir pour rembourser.
            $table->index(['ligue_id', 'annee', 'disciple_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licence_paiements');
        Schema::dropIfExists('licence_tarifs');
    }
};
