<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Date d'obtention du grade saisie dans la sélection : reportée sur la fiche (et la carte de licence). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->date('date_obtention_grade')->nullable()->after('grade_id');
        });
    }

    public function down(): void
    {
        Schema::table('selection_athletes', function (Blueprint $table) {
            $table->dropColumn('date_obtention_grade');
        });
    }
};
