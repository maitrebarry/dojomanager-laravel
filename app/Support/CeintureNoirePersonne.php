<?php

namespace App\Support;

use App\Models\CeintureNoireManuelle;
use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Une ceinture noire = une seule personne, qu'elle soit enregistrée comme disciple (athlète,
 * combattant), saisie à la main dans « Ceintures noires », ou maître avec un compte. Retrouve
 * la même personne d'une source à l'autre (même prénom et nom, naissance compatible) et
 * réunit une saisie manuelle dans la fiche du disciple.
 */
class CeintureNoirePersonne
{
    /** Disciple (parmi $disciples) qui est la même personne qu'un compte ou une saisie manuelle. */
    public static function matchDisciple($disciples, string $nameKey, $birth): ?Disciple
    {
        if ($nameKey === '') {
            return null;
        }

        return $disciples->first(fn (Disciple $d) => DiscipleDuplicates::nameKey($d->prenom, $d->nom) === $nameKey
            && DiscipleDuplicates::sameBirth($d->date_naissance, $birth));
    }

    /** Clé de nom d'un compte : « Prénom Nom » écrit d'un bloc. */
    public static function userKey(User $user): string
    {
        return DiscipleDuplicates::nameKey($user->name, '');
    }

    public static function isSamePerson(Disciple $disciple, string $nameKey, $birth): bool
    {
        return DiscipleDuplicates::nameKey($disciple->prenom, $disciple->nom) === $nameKey
            && DiscipleDuplicates::sameBirth($disciple->date_naissance, $birth);
    }

    /**
     * La saisie manuelle rejoint la fiche du disciple : grade DAN (et son historique), cases
     * vides complétées, cotisations annuelles reportées ; la saisie est archivée.
     */
    public static function mergeIntoDisciple(CeintureNoireManuelle $manuelle, Disciple $disciple): void
    {
        DB::transaction(function () use ($manuelle, $disciple) {
            $levels = Grade::whereIn('id', array_filter([$manuelle->grade_id, $disciple->grade_id]))->pluck('niveau', 'id');
            if ($manuelle->grade_id && (!$disciple->grade_id || ($levels[$manuelle->grade_id] ?? 0) > ($levels[$disciple->grade_id] ?? 0))) {
                $disciple->grade_id = $manuelle->grade_id;
                $disciple->date_obtention_grade = $manuelle->date_obtention_grade;
            }
            if ($manuelle->grade_id && $manuelle->date_obtention_grade) {
                DiscipleGradeHistorique::firstOrCreate(
                    ['disciple_id' => $disciple->id, 'grade_id' => $manuelle->grade_id],
                    ['date_obtention' => $manuelle->date_obtention_grade]
                );
            }

            foreach (['sexe', 'date_lieu_naissance', 'adresse', 'telephone', 'nmle'] as $field) {
                if (blank($disciple->{$field}) && filled($manuelle->{$field})) {
                    $disciple->{$field} = $manuelle->{$field};
                }
            }
            if (blank($disciple->photo) && filled($manuelle->photo_path)) {
                $disciple->photo = $manuelle->photo_path;
            }
            $approximate = fn ($d) => $d && $d->day === 1 && $d->month === 1;
            if ($manuelle->date_naissance && (!$disciple->date_naissance || ($approximate($disciple->date_naissance) && !$approximate($manuelle->date_naissance)))) {
                $disciple->date_naissance = $manuelle->date_naissance;
            }
            $disciple->save();

            DB::table('cotisations_annuelles_ceintures_noires')->where('origine', 'MANUELLE')->where('source_id', $manuelle->id)
                ->update(['origine' => 'DISCIPLE', 'source_id' => $disciple->id]);

            // La photo est désormais celle du disciple : la saisie archivée n'y renvoie plus.
            $manuelle->update(['archived_at' => now(), 'photo_path' => $manuelle->photo_path === $disciple->photo ? null : $manuelle->photo_path]);
        });
    }
}
