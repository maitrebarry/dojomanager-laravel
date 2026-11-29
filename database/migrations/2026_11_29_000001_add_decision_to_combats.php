<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mode de victoire d'un combat : aux points (vide), pénalités / gam-jeom, arrêt de
 * l'arbitre, abandon, forfait, disqualification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combats', function (Blueprint $table) {
            $table->string('decision', 20)->nullable()->after('score');
        });
    }

    public function down(): void
    {
        Schema::table('combats', fn (Blueprint $table) => $table->dropColumn('decision'));
    }
};
