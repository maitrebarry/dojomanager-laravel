<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordre de passage réglable par compétition : ordre des groupes (Seniors, Juniors…) et
 * enchaînement « tour par tour » (tous groupes mêlés) ou « groupe par groupe ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->json('ordre_groupes')->nullable()->after('pesee_cloturee_at');
            $table->string('ordre_mode', 10)->default('tour')->after('ordre_groupes');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', fn (Blueprint $table) => $table->dropColumn(['ordre_groupes', 'ordre_mode']));
    }
};
