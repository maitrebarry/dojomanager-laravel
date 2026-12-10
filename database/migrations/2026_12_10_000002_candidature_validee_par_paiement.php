<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Passage de grade : la candidature est validée d'office dès que les frais sont soldés
 * (statut VALIDE / EN_ATTENTE), le résultat de l'examen reste dans « resultat » (ADMIS /
 * AJOURNE). Auparavant, « statut » recopiait le résultat (VALIDE = admis, REFUSE = ajourné).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('grade_passage_candidates')
            ->whereRaw('frais_participation - montant_paye <= 0')
            ->update(['statut_paiement' => 'PAYE']);

        DB::table('grade_passage_candidates')->where('statut_paiement', 'PAYE')->update(['statut' => 'VALIDE']);
        DB::table('grade_passage_candidates')->where('statut_paiement', '!=', 'PAYE')->update(['statut' => 'EN_ATTENTE']);
    }

    public function down(): void
    {
        DB::table('grade_passage_candidates')->where('resultat', 'ADMIS')->update(['statut' => 'VALIDE']);
        DB::table('grade_passage_candidates')->where('resultat', 'AJOURNE')->update(['statut' => 'REFUSE']);
        DB::table('grade_passage_candidates')->whereNull('resultat')->update(['statut' => 'EN_ATTENTE']);
    }
};
