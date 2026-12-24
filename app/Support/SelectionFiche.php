<?php

namespace App\Support;

use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use App\Models\SelectionAthlete;
use App\Models\SelectionDelegue;
use App\Models\Salle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Fiche d'une personne de la sélection (athlète ou membre de la délégation) : sa photo, ce
 * qui lui manque pour sa carte de licence et la liste, et la fiche d'origine (disciple,
 * ceinture noire, compte) complétée d'après ce qui est saisi dans la sélection.
 */
class SelectionFiche
{
    /** Photo : celle de la fiche d'origine, sinon celle déposée dans la sélection. */
    public static function photoPath(SelectionAthlete|SelectionDelegue $p): ?string
    {
        $cn = $p instanceof SelectionAthlete ? $p->ceintureNoire : null;

        return $p->disciple?->photo ?: ($cn?->photo_path ?: ($p->user?->avatar ?: $p->photo));
    }

    public static function photoUrl(SelectionAthlete|SelectionDelegue $p): ?string
    {
        $path = self::photoPath($p);
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : Storage::disk('public')->url($path);
    }

    /**
     * Ce qui manque : photo, naissance, sexe, grade, licence, téléphone, club et poids (combat)
     * pour un athlète ; photo, grade et téléphone pour la délégation ; et la fiche elle-même.
     *
     * @return list<string>
     */
    public static function missing(SelectionAthlete|SelectionDelegue $p): array
    {
        if ($p instanceof SelectionDelegue) {
            $checks = [
                'fiche' => $p->disciple_id || $p->user_id,
                'photo' => (bool) self::photoPath($p),
                'grade' => $p->grade_id || $p->grade_libelle,
                'telephone' => filled($p->telephone),
            ];
        } else {
            $checks = [
                'fiche' => $p->hasFiche(),
                'photo' => (bool) self::photoPath($p),
                'naissance' => (bool) $p->date_naissance,
                'sexe' => filled($p->sexe),
                'grade' => (bool) $p->grade_id,
                'licence' => filled($p->numero_licence),
                'telephone' => filled($p->telephone),
                'club' => $p->salle_id || filled($p->club),
            ];
            if (! $p->isForme()) {
                $checks['poids'] = $p->poids !== null;
            }
        }

        return array_keys(array_filter($checks, fn ($ok) => ! $ok));
    }

    /** Photo déposée : sur la fiche d'origine (pour la carte), sinon gardée dans la sélection. */
    public static function storePhoto(SelectionAthlete|SelectionDelegue $p, UploadedFile $file): void
    {
        $cn = $p instanceof SelectionAthlete ? $p->ceintureNoire : null;
        [$folder, $owner, $column] = match (true) {
            (bool) $p->disciple => ['disciples', $p->disciple, 'photo'],
            (bool) $cn => ['ceintures-noires', $cn, 'photo_path'],
            (bool) $p->user => ['users/avatars', $p->user, 'avatar'],
            default => ['selections', $p, 'photo'],
        };
        $path = $file->store($folder, 'public');
        ImageOrientation::fixPhoto(Storage::disk('public')->path($path));
        $old = $owner->{$column};
        $owner->forceFill([$column => $path])->save();
        // L'ancienne photo de la fiche disciple ou de la sélection n'est plus utilisée.
        if ($old && $old !== $path && in_array($folder, ['disciples', 'selections'], true) && ! preg_match('#^https?://#', $old)) {
            Storage::disk('public')->delete($old);
        }
    }

    /**
     * Ce qui est saisi dans la sélection complète les cases vides de la fiche d'origine (rien
     * n'est remplacé) ; un disciple en attente dans « SANS SALLE » rejoint la salle choisie.
     */
    public static function completeFiche(SelectionAthlete|SelectionDelegue $p): void
    {
        $fill = function ($model, array $map) use ($p) {
            foreach ($map as $target => $source) {
                if (blank($model->{$target}) && filled($p->{$source})) {
                    $model->{$target} = $p->{$source};
                }
            }
            if ($model->isDirty()) {
                $model->save();
            }
        };

        if ($d = $p->disciple) {
            $map = ['sexe' => 'sexe', 'telephone' => 'telephone', 'grade_id' => 'grade_id'];
            if ($p instanceof SelectionAthlete) {
                // Le lieu de naissance va sur la fiche : c'est lui que la carte de licence imprime.
                $map += ['date_naissance' => 'date_naissance', 'date_lieu_naissance' => 'lieu_naissance'];
                // Né « vers » le 1er janvier (seule l'année connue) : la vraie date la remplace.
                if ($p->date_naissance && $d->date_naissance && $d->date_naissance->format('m-d') === '01-01' && $p->date_naissance->format('m-d') !== '01-01') {
                    $d->date_naissance = $p->date_naissance;
                }
                $sans = Salle::whereKey($d->salle_id)->value('nom') === Salle::SANS_SALLE;
                if ($sans && $p->salle_id) {
                    $d->salle_id = $p->salle_id;
                }
            }
            $fill($d, $map);
            if ($p instanceof SelectionAthlete) {
                self::syncGradeDate($p, $d);
            }
        } elseif ($p instanceof SelectionAthlete && ($cn = $p->ceintureNoire)) {
            $fill($cn, ['sexe' => 'sexe', 'telephone' => 'telephone', 'date_naissance' => 'date_naissance', 'date_lieu_naissance' => 'lieu_naissance']);
            self::syncGradeDate($p, $cn);
        } elseif ($u = $p->user) {
            $map = ['phone' => 'telephone', 'grade_id' => 'grade_id'];
            if ($p instanceof SelectionAthlete) {
                $map += ['date_naissance' => 'date_naissance', 'date_lieu_naissance' => 'lieu_naissance'];
            }
            $fill($u, $map);
        }
    }

    /**
     * Date d'obtention du grade saisie dans la sélection (le champ montre celle de la fiche) :
     * reportée sur la fiche quand c'est son grade actuel, et dans l'historique des grades du
     * disciple — c'est elle que la carte de licence imprime.
     */
    private static function syncGradeDate(SelectionAthlete $p, $fiche): void
    {
        if (! $p->date_obtention_grade || ! $p->grade_id || (int) $fiche->grade_id !== (int) $p->grade_id) {
            return;
        }
        if (! $fiche->date_obtention_grade || ! $fiche->date_obtention_grade->isSameDay($p->date_obtention_grade)) {
            $fiche->forceFill(['date_obtention_grade' => $p->date_obtention_grade])->save();
        }
        if ($fiche instanceof Disciple) {
            DiscipleGradeHistorique::updateOrCreate(
                ['disciple_id' => $fiche->id, 'grade_id' => $p->grade_id],
                ['date_obtention' => $p->date_obtention_grade]
            );
        }
    }
}
