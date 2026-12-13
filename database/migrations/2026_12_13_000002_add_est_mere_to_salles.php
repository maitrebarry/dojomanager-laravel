<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salle mère désignée par la ligue, même avant que des salles y soient rattachées.
 * Les salles qui ont déjà des salles dérivées deviennent mères.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salles', function (Blueprint $table) {
            $table->boolean('est_mere')->default(false)->after('salle_mere_id');
        });

        $meres = DB::table('salles')->whereNotNull('salle_mere_id')->distinct()->pluck('salle_mere_id');
        DB::table('salles')->whereIn('id', $meres)->update(['est_mere' => true]);
    }

    public function down(): void
    {
        Schema::table('salles', function (Blueprint $table) {
            $table->dropColumn('est_mere');
        });
    }
};
