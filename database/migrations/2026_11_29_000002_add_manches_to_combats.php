<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notes par manche d'un combat (points de chaque coin, vainqueur de la manche). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combats', function (Blueprint $table) {
            $table->json('manches')->nullable()->after('decision');
        });
    }

    public function down(): void
    {
        Schema::table('combats', fn (Blueprint $table) => $table->dropColumn('manches'));
    }
};
