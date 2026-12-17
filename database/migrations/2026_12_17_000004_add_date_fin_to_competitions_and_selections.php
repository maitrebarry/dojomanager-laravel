<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un championnat peut durer plusieurs jours (souvent deux) : date de fin, facultative. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->date('date_fin')->nullable()->after('date_competition');
        });
        Schema::table('selections_nationales', function (Blueprint $table) {
            $table->date('date_fin')->nullable()->after('date_competition');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', fn (Blueprint $table) => $table->dropColumn('date_fin'));
        Schema::table('selections_nationales', fn (Blueprint $table) => $table->dropColumn('date_fin'));
    }
};
