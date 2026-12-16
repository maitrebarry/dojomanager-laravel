<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demande de rectification des dates (type DATES) : acceptée par la ligue, elle ouvre au maître
 * la correction des dates d'obtention du disciple une seule fois (used_at quand c'est fait).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_change_requests', function (Blueprint $table) {
            $table->string('type', 8)->default('GRADE')->after('disciple_id')->index();   // GRADE, DATES
            $table->timestamp('used_at')->nullable()->after('decided_at');
            $table->foreignId('requested_grade_id')->nullable()->change();
            $table->date('date_obtention')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('grade_change_requests', function (Blueprint $table) {
            $table->dropColumn(['type', 'used_at']);
        });
    }
};
