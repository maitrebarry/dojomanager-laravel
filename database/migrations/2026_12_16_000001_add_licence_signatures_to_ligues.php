<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licence régionale : signature du président et cachet de la ligue (images téléversées),
 * signature du directeur technique (téléversée ou dessinée), apposées sur les cartes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ligues', function (Blueprint $table) {
            $table->string('signature_president')->nullable()->after('region');
            $table->string('cachet')->nullable()->after('signature_president');
            $table->string('signature_dtn')->nullable()->after('cachet');
        });
    }

    public function down(): void
    {
        Schema::table('ligues', function (Blueprint $table) {
            $table->dropColumn(['signature_president', 'cachet', 'signature_dtn']);
        });
    }
};
