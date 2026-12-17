<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sélection d'une ligue pour une compétition nationale de la fédération : les athlètes
 * retenus d'après les combats des compétitions de la ligue (prospection) ou ajoutés à la
 * main, envoyés à la fédération, qui les inscrit dans sa compétition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('selections_nationales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ligue_id')->constrained('ligues')->cascadeOnDelete();
            $table->foreignId('federation_id')->nullable()->constrained('federations')->nullOnDelete();
            // Compétition nationale visée (compétition de la fédération, sans ligue), si elle existe déjà.
            $table->foreignId('competition_id')->nullable()->constrained('competitions')->nullOnDelete();
            $table->string('titre', 180);
            $table->date('date_competition')->nullable();
            $table->string('lieu', 180)->nullable();
            $table->text('observations')->nullable();
            $table->string('statut', 20)->default('brouillon'); // brouillon | envoyee | inscrite
            $table->timestamp('envoyee_at')->nullable();
            $table->timestamp('inscrite_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('selection_athletes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('selection_id')->constrained('selections_nationales')->cascadeOnDelete();
            $table->foreignId('disciple_id')->nullable()->constrained('disciples')->nullOnDelete();
            $table->string('source', 10)->default('manuel'); // combat | manuel
            // Prospection : compétition et inscription d'où vient l'athlète, et son résultat.
            $table->foreignId('source_competition_id')->nullable()->constrained('competitions')->nullOnDelete();
            $table->unsignedBigInteger('source_athlete_id')->nullable();
            $table->string('resultat', 10)->nullable(); // or | argent | bronze | participant
            $table->unsignedSmallInteger('victoires')->nullable();
            $table->string('resultat_libelle', 255)->nullable();
            $table->string('prenom', 120);
            $table->string('nom', 120);
            $table->string('sexe', 1)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance', 120)->nullable();
            $table->decimal('poids', 7, 3)->nullable();
            $table->string('groupe', 60)->nullable();     // Seniors, Juniors, Cadets…
            $table->string('categorie', 40)->nullable();  // « -68 kg », « +87 kg »
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->string('club', 150)->nullable();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('numero_licence', 50)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('statut', 12)->default('titulaire'); // titulaire | remplacant
            $table->string('observations', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('selection_athletes');
        Schema::dropIfExists('selections_nationales');
    }
};
