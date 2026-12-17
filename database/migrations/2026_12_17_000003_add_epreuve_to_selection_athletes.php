<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un championnat a deux épreuves : le combat et les formes techniques (poomsae en
 * taekwondo, kata en karaté). Une même personne peut être retenue dans les deux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->string('epreuve', 10)->default('combat')->after('source');   // combat | forme
            $table->string('forme_type', 12)->nullable()->after('categorie');     // individuel | paire | equipe
            $table->string('equipe', 60)->nullable()->after('forme_type');        // « Paire A », « Équipe 1 »
        });
    }

    public function down(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->dropColumn(['epreuve', 'forme_type', 'equipe']);
        });
    }
};
