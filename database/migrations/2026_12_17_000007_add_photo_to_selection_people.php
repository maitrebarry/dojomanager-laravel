<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photo d'un sélectionné ou d'un membre de la délégation sans fiche (disciple, ceinture noire,
 * compte) : reprise sur la fiche disciple quand elle est créée. Avec une fiche, la photo est
 * enregistrée sur la fiche elle-même (c'est elle qu'utilise la carte de licence).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selection_athletes', fn (Blueprint $table) => $table->string('photo', 255)->nullable()->after('telephone'));
        Schema::table('selection_delegues', fn (Blueprint $table) => $table->string('photo', 255)->nullable()->after('telephone'));
    }

    public function down(): void
    {
        Schema::table('selection_athletes', fn (Blueprint $table) => $table->dropColumn('photo'));
        Schema::table('selection_delegues', fn (Blueprint $table) => $table->dropColumn('photo'));
    }
};
