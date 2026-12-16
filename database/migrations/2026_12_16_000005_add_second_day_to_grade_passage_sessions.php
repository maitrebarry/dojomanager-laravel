<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passation sur deux jours : à partir du grade visé « jour2_grade_id », les candidats passent
 * le second jour (date_session_2) ; les grades inférieurs, le premier jour (date_session).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_passage_sessions', function (Blueprint $table) {
            $table->date('date_session_2')->nullable()->after('date_session');
            $table->foreignId('jour2_grade_id')->nullable()->after('date_session_2')->constrained('grades')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grade_passage_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('jour2_grade_id');
            $table->dropColumn('date_session_2');
        });
    }
};
