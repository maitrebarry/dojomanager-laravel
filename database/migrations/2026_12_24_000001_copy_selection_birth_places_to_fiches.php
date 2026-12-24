<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lieu de naissance saisi dans une sélection nationale : recopié sur la fiche (disciple,
 * ceinture noire du registre, compte) quand elle n'en a pas. La carte de licence lit la fiche :
 * sans cela, « à … » restait vide. Les fiches qui ont déjà un lieu ne sont pas touchées.
 */
return new class extends Migration
{
    public function up(): void
    {
        $athletes = DB::table('selection_athletes')
            ->whereNotNull('lieu_naissance')->where('lieu_naissance', '!=', '')
            ->orderBy('updated_at')->get(['disciple_id', 'ceinture_noire_id', 'user_id', 'lieu_naissance']);

        foreach ($athletes as $a) {
            [$table, $id] = match (true) {
                (bool) $a->disciple_id => ['disciples', $a->disciple_id],
                (bool) $a->ceinture_noire_id => ['ceintures_noires_manuelles', $a->ceinture_noire_id],
                (bool) $a->user_id => ['users', $a->user_id],
                default => [null, null],
            };
            if ($table) {
                DB::table($table)->where('id', $id)
                    ->where(fn ($q) => $q->whereNull('date_lieu_naissance')->orWhere('date_lieu_naissance', ''))
                    ->update(['date_lieu_naissance' => trim($a->lieu_naissance)]);
            }
        }
    }

    public function down(): void
    {
        // Données complétées : rien à défaire.
    }
};
