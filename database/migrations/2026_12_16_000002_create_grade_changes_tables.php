<?php

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contrôle des grades : demandes de changement de grade (le maître demande, la ligue décide)
 * et journal de tous les changements (passation, demande acceptée, saisie, correction de dates).
 * Ajoute les permissions GRADES_VALIDER et GRADES_DATES.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disciple_id')->constrained('disciples')->cascadeOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->foreignId('ligue_id')->nullable()->constrained('ligues')->nullOnDelete();
            $table->foreignId('current_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('requested_grade_id')->constrained('grades')->cascadeOnDelete();
            $table->date('date_obtention');
            $table->string('motif', 500);
            $table->string('statut', 12)->default('EN_ATTENTE')->index();   // EN_ATTENTE, ACCEPTEE, REFUSEE
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('grade_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disciple_id')->constrained('disciples')->cascadeOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->foreignId('ligue_id')->nullable()->constrained('ligues')->nullOnDelete();
            $table->foreignId('from_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('to_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('source', 12)->index();   // PASSATION, DEMANDE, DIRECT, SAISIE, DATES
            $table->foreignId('session_id')->nullable()->constrained('grade_passage_sessions')->nullOnDelete();
            $table->foreignId('request_id')->nullable()->constrained('grade_change_requests')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('details', 1000)->nullable();
            $table->timestamps();
        });

        (new PermissionSeeder())->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_changes');
        Schema::dropIfExists('grade_change_requests');
    }
};
