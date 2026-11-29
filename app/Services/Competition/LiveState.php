<?php

namespace App\Services\Competition;

use App\Models\Combat;
use App\Models\Competition;
use App\Models\CompetitionAthlete;
use Illuminate\Support\Facades\DB;

/**
 * Empreinte de chaque catégorie de l'onglet Tirage (tirage, combats, athlètes). Quand
 * plusieurs postes saisissent en même temps, chaque page compare régulièrement ces
 * empreintes à celles qu'elle affiche et ne recharge que les catégories qui ont changé.
 */
class LiveState
{
    /** @return array<int, string> id de catégorie => empreinte (catégories ayant des athlètes) */
    public static function versions(Competition $competition): array
    {
        $agg = fn ($query) => $query
            ->select('category_id', DB::raw('COUNT(*) AS n'), DB::raw('SUM(id) AS s'), DB::raw('MAX(updated_at) AS u'))
            ->whereNotNull('category_id')->groupBy('category_id')->get()->keyBy('category_id');

        $combats = $agg(Combat::query()->whereIn('category_id', $competition->categories()->select('id')));
        $athletes = $agg(CompetitionAthlete::query()->where('competition_id', $competition->id)->where('absent', false));

        $versions = [];
        foreach ($competition->categories()->get(['id', 'updated_at', 'tirage_at', 'tirage_valide']) as $c) {
            $a = $athletes[$c->id] ?? null;
            if (!$a) {
                continue; // carte non affichée
            }
            $f = $combats[$c->id] ?? null;
            $versions[$c->id] = substr(md5(implode('|', [
                $c->updated_at, $c->tirage_at, (int) $c->tirage_valide,
                $a->n, $a->s, $a->u, $f?->n, $f?->s, $f?->u,
            ])), 0, 12);
        }

        return $versions;
    }
}
