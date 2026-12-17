<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Délégation qui accompagne les athlètes d'une sélection nationale (chef de délégation, coachs, arbitres…). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('selection_delegues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('selection_id')->constrained('selections_nationales')->cascadeOnDelete();
            $table->foreignId('disciple_id')->nullable()->constrained('disciples')->nullOnDelete();
            $table->string('fonction', 20); // chef | coach | arbitre | medecin | officiel | autre
            $table->string('fonction_precision', 80)->nullable();
            $table->string('prenom', 120);
            $table->string('nom', 120);
            $table->string('sexe', 1)->nullable();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('numero_licence', 50)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('observations', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('selection_delegues');
    }
};
