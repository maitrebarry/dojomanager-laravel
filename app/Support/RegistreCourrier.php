<?php

namespace App\Support;

use App\Models\Courrier;
use App\Models\Ligue;
use App\Models\SelectionNationale;

/**
 * Registre des documents sortants d'une ligue : lettres et ordres de mission partagent un
 * même compteur par année, 001/LRTS-2026, 002/LRTS-2026… (sigle tiré du nom de la ligue).
 * L'appelant verrouille la ligue (lockForUpdate) pour que deux postes n'aient pas le même numéro.
 */
class RegistreCourrier
{
    /** « LIGUE REGIONALE DE TAEKWONDO DE SEGOU » → LRTS. */
    public static function sigle(?string $nom): string
    {
        $words = preg_split('/[\s\'’-]+/u', \Illuminate\Support\Str::ascii(mb_strtoupper((string) $nom)), -1, PREG_SPLIT_NO_EMPTY);
        $sigle = collect($words)->reject(fn ($w) => in_array($w, ['DE', 'DU', 'DES', 'LA', 'LE', 'LES', 'D', 'L', 'ET'], true))
            ->map(fn ($w) => $w[0])->implode('');

        return $sigle !== '' ? $sigle : 'L';
    }

    public static function next(Ligue $ligue, int $annee): string
    {
        $suffix = '/' . self::sigle($ligue->nom) . '-' . $annee;
        $numbers = SelectionNationale::where('ligue_id', $ligue->id)->whereNotNull('ordre_mission')->get(['ordre_mission'])
            ->map(fn ($s) => (string) ($s->ordre_mission['numero'] ?? ''))
            ->concat(Courrier::where('ligue_id', $ligue->id)->where('numero', 'like', '%' . $suffix)->pluck('numero'))
            ->filter(fn ($n) => str_ends_with($n, $suffix));

        return str_pad((string) ((int) $numbers->map(fn ($n) => (int) $n)->max() + 1), 3, '0', STR_PAD_LEFT) . $suffix;
    }
}
