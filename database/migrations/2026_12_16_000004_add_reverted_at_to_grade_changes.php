<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Changement de grade annulé par la ligue (le grade précédent a été remis). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_changes', function (Blueprint $table) {
            $table->timestamp('reverted_at')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('grade_changes', function (Blueprint $table) {
            $table->dropColumn('reverted_at');
        });
    }
};
