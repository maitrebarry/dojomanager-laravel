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
    /**
     * Disciple (parmi $disciples) qui est la même personne qu'un compte ou une saisie manuelle :
     * même nom et, au choix, naissance compatible, même téléphone ou même salle (une saisie
     * manuelle porte souvent une date de naissance différente de celle, approximative, du disciple).
     */
    public static function matchDisciple($disciples, string $nameKey, $birth, ?string $phone = null, $salleId = null): ?Disciple
    {
        if ($nameKey === '') {
            return null;
        }

        return $disciples->first(fn (Disciple $d) => self::isSamePerson($d, $nameKey, $birth))
            ?? $disciples->first(fn (Disciple $d) => self::isSamePerson($d, $nameKey, $birth, $phone, $salleId));
    }

    /** La saisie manuelle et le disciple sont la même personne (voir matchDisciple). */
    public static function isSameAsManuelle(Disciple $disciple, CeintureNoireManuelle $m): bool
    {
        return self::isSamePerson($disciple, DiscipleDuplicates::nameKey($m->prenom, $m->nom), $m->date_naissance, $m->telephone, $m->salle_id);
    }

    public static function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        // 223 (indicatif du Mali) ignoré : « +223 98 15 51 65 » = « 98155165 ».
        return strlen($digits) > 8 ? substr($digits, -8) : $digits;
    }

    /** Clé de nom d'un compte : « Prénom Nom » écrit d'un bloc. */
    public static function userKey(User $user): string
    {
        return DiscipleDuplicates::nameKey($user->name, '');
    }

    public static function isSamePerson(Disciple $disciple, string $nameKey, $birth, ?string $phone = null, $salleId = null): bool
    {
        if ($nameKey === '' || DiscipleDuplicates::nameKey($disciple->prenom, $disciple->nom) !== $nameKey) {
            return false;
        }
        $phone = self::phoneDigits($phone);

        return DiscipleDuplicates::sameBirth($disciple->date_naissance, $birth)
            || (strlen($phone) >= 8 && $phone === self::phoneDigits($disciple->telephone))
            || ($salleId && (int) $salleId === (int) $disciple->salle_id);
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
            } elseif ((int) $manuelle->grade_id === (int) $disciple->grade_id && !$disciple->date_obtention_grade) {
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
