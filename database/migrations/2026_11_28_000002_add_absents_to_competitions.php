<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clôture de la pesée : les athlètes non pesés sont marqués absents (retirés des listes,
 * réintégrables) ; la compétition garde la date de clôture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_athletes', function (Blueprint $table) {
            $table->boolean('absent')->default(false)->after('tete_de_serie');
        });
        Schema::table('competitions', function (Blueprint $table) {
            $table->timestamp('pesee_cloturee_at')->nullable()->after('manches');
        });
    }

    public function down(): void
    {
        Schema::table('competition_athletes', fn (Blueprint $table) => $table->dropColumn('absent'));
        Schema::table('competitions', fn (Blueprint $table) => $table->dropColumn('pesee_cloturee_at'));
    }
};
