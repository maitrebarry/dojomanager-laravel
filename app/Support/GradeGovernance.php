<?php

namespace App\Support;

use App\Models\Disciple;
use App\Models\GradeChange;
use App\Models\GradeChangeRequest;
use App\Models\LicencePaiement;
use App\Models\User;

/**
 * Qui peut changer le grade d'un disciple, et quand.
 *
 * - Tant qu'aucune licence régionale n'a été payée pour le disciple, sa fiche est en saisie :
 *   son maître règle librement son grade et ses dates (données de départ).
 * - Une fois une licence payée, la ligue a vu la fiche : grade et dates sont verrouillés.
 *   Le grade ne change plus que par une passation de grades finalisée, ou par une demande
 *   acceptée par le président de la ligue (ou toute personne ayant GRADES_VALIDER).
 *   Les dates des grades déjà atteints : seulement avec la permission GRADES_DATES.
 * - Chaque changement est inscrit au journal (GradeChange), consultable par la ligue.
 */
class GradeGovernance
{
    /** Fiche verrouillée : une licence régionale a déjà été payée pour ce disciple. */
    public static function isLocked(Disciple $disciple): bool
    {
        return LicencePaiement::where('disciple_id', $disciple->id)->exists();
    }

    /** Parmi ces disciples, ceux dont la fiche est verrouillée : [id => true]. */
    public static function lockedIds(iterable $ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();

        return $ids->isEmpty() ? [] : array_fill_keys(
            LicencePaiement::whereIn('disciple_id', $ids)->distinct()->pluck('disciple_id')->all(), true
        );
    }

    /** Décide des changements de grade : président de la ligue ou de la fédération, ou GRADES_VALIDER. */
    public static function canDecide(User $user): bool
    {
        if ($user->isReadOnly()) {
            return false;
        }
        $role = $user->role->value ?? $user->role;
        $fonction = strtoupper((string) $user->fonction);

        return $user->isSuperAdmin()
            || ($role === 'ligue' && $fonction === 'PRESIDENT_LIGUE')
            || ($role === 'federation' && $fonction === 'PRESIDENT')
            || $user->hasPermission('GRADES_VALIDER');
    }

    /** Change le grade directement (sinon : demande à la ligue). */
    public static function canChangeGrade(User $user, Disciple $disciple, ?bool $locked = null): bool
    {
        return self::canDecide($user) || !($locked ?? self::isLocked($disciple));
    }

    /** A, en général, le droit de corriger les dates des grades d'une fiche verrouillée. */
    public static function canEditLockedDates(User $user): bool
    {
        return !$user->isReadOnly() && (self::canDecide($user) || $user->hasPermission('GRADES_DATES'));
    }

    /** Corrige les dates des grades déjà atteints de ce disciple. */
    public static function canEditDates(User $user, Disciple $disciple, ?bool $locked = null): bool
    {
        return !$user->isReadOnly() && (self::canEditLockedDates($user) || !($locked ?? self::isLocked($disciple))
            || self::datesUnlock($disciple) !== null);
    }

    /** Rectification des dates acceptée par la ligue et pas encore faite (ouverte une seule fois). */
    public static function datesUnlock(Disciple $disciple): ?GradeChangeRequest
    {
        return GradeChangeRequest::where('disciple_id', $disciple->id)->where('type', GradeChangeRequest::TYPE_DATES)
            ->where('statut', GradeChangeRequest::ACCEPTED)->whereNull('used_at')->latest('decided_at')->first();
    }

    /** Parmi ces disciples, ceux dont la rectification des dates est ouverte : [id => true]. */
    public static function datesUnlockedIds(iterable $ids): array
    {
        return array_fill_keys(GradeChangeRequest::whereIn('disciple_id', collect($ids)->all())->where('type', GradeChangeRequest::TYPE_DATES)
            ->where('statut', GradeChangeRequest::ACCEPTED)->whereNull('used_at')->pluck('disciple_id')->all(), true);
    }

    /** Inscrit un changement au journal. */
    public static function log(Disciple $disciple, ?int $fromGradeId, ?int $toGradeId, string $source, ?User $user = null, array $extra = []): GradeChange
    {
        $disciple->loadMissing('salle:id,ligue_id');

        return GradeChange::create($extra + [
            'disciple_id' => $disciple->id,
            'salle_id' => $disciple->salle_id,
            'ligue_id' => $disciple->salle?->ligue_id,
            'from_grade_id' => $fromGradeId,
            'to_grade_id' => $toGradeId,
            'source' => $source,
            'user_id' => $user?->id ?? auth()->id(),
        ]);
    }
}
