<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ordre de mission de la délégation (numéro, objet, dates, références…), gardé pour réimprimer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selections_nationales', function (Blueprint $table) {
            $table->json('ordre_mission')->nullable()->after('observations');
        });
    }

    public function down(): void
    {
        Schema::table('selections_nationales', function (Blueprint $table) {
            $table->dropColumn('ordre_mission');
        });
    }
};
