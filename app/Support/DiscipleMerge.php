<?php

namespace App\Support;

use App\Models\Combat;
use App\Models\CompetitionAthlete;
use App\Models\Cotisation;
use App\Models\CotisationPaiement;
use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use App\Models\Grade;
use App\Models\LicencePaiement;
use Illuminate\Support\Facades\DB;

/**
 * Fusion de fiches en doublon : tout ce qui est rattaché aux fiches en trop passe sur la
 * fiche gardée (mensualités et leurs paiements, licences régionales, historique des grades,
 * inscriptions et combats en compétition, passages de grade, cotisations annuelles), ses
 * cases vides sont complétées, puis les fiches en trop sont archivées — jamais supprimées.
 */
class DiscipleMerge
{
    /** Champs recopiés depuis une fiche en trop quand la fiche gardée ne les a pas. */
    private const FILL = ['sexe', 'date_lieu_naissance', 'adresse', 'telephone', 'photo', 'nmle'];

    /**
     * @return array{merged: int, double_licences: array<int, int>} nombre de fiches fusionnées,
     *         et années où la licence régionale a été payée plusieurs fois (à rembourser).
     */
    public static function merge(Disciple $keep, iterable $others): array
    {
        $merged = 0;

        DB::transaction(function () use ($keep, $others, &$merged) {
            foreach ($others as $other) {
                if ($other->id === $keep->id) {
                    continue;
                }
                self::moveCotisations($other, $keep);
                self::moveGrades($other, $keep);
                LicencePaiement::where('disciple_id', $other->id)->update(['disciple_id' => $keep->id]);
                DB::table('users')->where('disciple_id', $other->id)->update(['disciple_id' => $keep->id]);
                CompetitionAthlete::where('disciple_id', $other->id)->update(['disciple_id' => $keep->id]);
                foreach (['combattant1_id', 'combattant2_id', 'vainqueur_id'] as $column) {
                    Combat::where($column, $other->id)->update([$column => $keep->id]);
                }
                DB::table('grade_passage_candidates')->where('candidate_type', 'DISCIPLE')
                    ->where('source_id', $other->id)->update(['source_id' => $keep->id]);
                DB::table('cotisations_annuelles_ceintures_noires')->where('origine', 'DISCIPLE')
                    ->where('source_id', $other->id)->update(['source_id' => $keep->id]);

                self::fill($keep, $other);
                $other->update(['archived_at' => now()]);
                $merged++;
            }
            $keep->save();
        });

        $double = LicencePaiement::where('disciple_id', $keep->id)
            ->selectRaw('annee, COUNT(*) AS nombre')->groupBy('annee')->havingRaw('COUNT(*) > 1')
            ->pluck('nombre', 'annee')->all();

        return ['merged' => $merged, 'double_licences' => $double];
    }

    /** Mensualités : un même mois des deux côtés → les paiements rejoignent celui de la fiche gardée. */
    private static function moveCotisations(Disciple $from, Disciple $to): void
    {
        foreach (Cotisation::where('disciple_id', $from->id)->get() as $cotisation) {
            $target = Cotisation::where('disciple_id', $to->id)
                ->where('mois', $cotisation->mois)->where('annee', $cotisation->annee)->first();
            if (!$target) {
                $cotisation->update(['disciple_id' => $to->id]);
                continue;
            }
            CotisationPaiement::where('cotisation_id', $cotisation->id)->update(['cotisation_id' => $target->id]);
            $cotisation->delete();
            $target->recompute();
        }
    }

    /** Historique des grades : un grade des deux côtés → la date d'obtention la plus ancienne. */
    private static function moveGrades(Disciple $from, Disciple $to): void
    {
        foreach (DiscipleGradeHistorique::where('disciple_id', $from->id)->get() as $entry) {
            $target = DiscipleGradeHistorique::where('disciple_id', $to->id)->where('grade_id', $entry->grade_id)->first();
            if (!$target) {
                $entry->update(['disciple_id' => $to->id]);
                continue;
            }
            if ($entry->date_obtention && (!$target->date_obtention || $entry->date_obtention->lt($target->date_obtention))) {
                $target->update(['date_obtention' => $entry->date_obtention]);
            }
            $entry->delete();
        }
    }

    private static function fill(Disciple $keep, Disciple $other): void
    {
        foreach (self::FILL as $field) {
            if (blank($keep->{$field}) && filled($other->{$field})) {
                $keep->{$field} = $other->{$field};
            }
        }

        // Date de naissance : la précise l'emporte sur une année seule (enregistrée au 1er janvier).
        $approximate = fn ($d) => $d && $d->day === 1 && $d->month === 1;
        if ($other->date_naissance && (!$keep->date_naissance || ($approximate($keep->date_naissance) && !$approximate($other->date_naissance)))) {
            $keep->date_naissance = $other->date_naissance;
        }

        // Inscription : la plus ancienne des deux.
        if ($other->date_inscription && (!$keep->date_inscription || $other->date_inscription->lt($keep->date_inscription))) {
            $keep->date_inscription = $other->date_inscription;
        }

        // Grade : le plus élevé des deux, avec sa date d'obtention.
        if ($other->grade_id && $other->grade_id !== $keep->grade_id) {
            $levels = Grade::whereIn('id', array_filter([$keep->grade_id, $other->grade_id]))->pluck('niveau', 'id');
            if (!$keep->grade_id || ($levels[$other->grade_id] ?? 0) > ($levels[$keep->grade_id] ?? 0)) {
                $keep->grade_id = $other->grade_id;
                $keep->date_obtention_grade = $other->date_obtention_grade;
            }
        }
    }
}
