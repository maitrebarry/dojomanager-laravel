<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courrier de la ligue : lettres rédigées à partir d'un modèle (demande d'audience, de
 * soutien, invitation, remerciement…) puis imprimées signées. Le numéro suit le registre
 * des documents sortants de la ligue, partagé avec les ordres de mission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ligue_id')->constrained('ligues')->cascadeOnDelete();
            $table->string('numero', 40)->index();
            $table->string('modele', 30);
            $table->string('expediteur', 255);
            $table->text('destinataire');
            $table->string('objet', 255);
            $table->text('references')->nullable();
            $table->text('pieces_jointes')->nullable();
            $table->text('corps');
            $table->text('ampliations')->nullable();
            $table->string('fait_a', 80)->nullable();
            $table->date('date_courrier');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriers');
    }
};
