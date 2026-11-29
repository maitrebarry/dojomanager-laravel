<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes par manche en cours de saisie (combat pas encore gagné) : partagées entre les
 * postes, pour que chacun voie la manche 1 dès qu'elle est notée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combats', function (Blueprint $table) {
            $table->json('manches_saisie')->nullable()->after('manches');
        });
    }

    public function down(): void
    {
        Schema::table('combats', fn (Blueprint $table) => $table->dropColumn('manches_saisie'));
    }
};
