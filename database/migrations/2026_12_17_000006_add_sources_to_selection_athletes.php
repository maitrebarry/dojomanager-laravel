<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Athlète de la sélection repris d'une ceinture noire saisie à la main ou d'un compte (maître
 * ceinture noire) : gardé pour imprimer sa carte de licence depuis la sélection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('disciple_id')->constrained('users')->nullOnDelete();
            $table->foreignId('ceinture_noire_id')->nullable()->after('user_id')->constrained('ceintures_noires_manuelles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ceinture_noire_id');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
