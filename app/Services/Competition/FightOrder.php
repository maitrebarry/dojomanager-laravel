<?php

namespace App\Services\Competition;

use App\Models\Combat;
use App\Models\Competition;
use Illuminate\Support\Collection;

/**
 * Ordre de passage de tous les combats d'une compétition. Dans chaque série, on joue
 * d'abord les tours les plus éloignés de la finale (premiers tours, puis quarts, demies,
 * match pour la 3e place) et les finales en dernier : les athlètes ont du repos entre deux
 * combats. À tour égal, les catégories qui ont le plus de combats passent d'abord, puis
 * l'ordre des groupes choisi pour la compétition, garçons puis filles, du plus léger au
 * plus lourd.
 *
 * Deux enchaînements (réglage de la compétition) :
 *  - « tour » : tous les groupes mêlés à chaque tour, toutes les finales à la fin ;
 *  - « groupe » : groupe par groupe dans l'ordre choisi (ex. tous les Seniors, finales des
 *    Seniors comprises en fin de série, puis les Juniors…).
 *
 * Avec plusieurs aires de combat, les combats sont répartis à tour de rôle (1, 2, 1, 2…).
 * L'ordre est recalculé à chaque affichage : il suit les tirages en cours.
 */
class FightOrder
{
    /**
     * @param Competition $competition catégories chargées avec leurs combats
     * @return Collection<int, array{order: int, aire: int, combat: Combat, category_id: int, stage: string}>
     */
    public static function for(Competition $competition, int $aires = 1): Collection
    {
        $aires = max(1, $aires);
        $groupRank = array_flip($competition->groupOrder());
        $byGroup = ($competition->ordre_mode ?? 'tour') === 'groupe';
        // Ordre des catégories à tour égal : celles qui ont le plus de combats d'abord, puis
        // l'ordre des groupes, garçons puis filles, du plus léger au plus lourd.
        $fightCount = $competition->categories->mapWithKeys(fn ($c) => [$c->id => $c->combats->reject(fn ($f) => $f->exempt)->count()]);
        $categoryRank = $competition->categories->values()
            ->map(fn ($c, $i) => ['id' => $c->id, 'key' => [
                -$fightCount[$c->id], $groupRank[$c->groupe] ?? 99, $c->sexe === 'M' ? 0 : ($c->sexe === 'F' ? 1 : 2),
                $c->poids_max === null ? PHP_FLOAT_MAX : (float) $c->poids_max, $i,
            ]])
            ->sortBy('key')->values()
            ->mapWithKeys(fn ($c, $i) => [$c['id'] => $i]);

        $fights = collect();
        foreach ($competition->categories as $category) {
            $rounds = (int) $category->combats->reject(fn ($c) => $c->troisieme_place)->max('round');
            foreach ($category->combats as $combat) {
                if ($combat->exempt) {
                    continue;
                }
                // Distance à la finale : 0 = finale, 0,5 = match pour la 3e place (juste avant).
                $distance = $combat->troisieme_place ? 0.5 : $rounds - $combat->round;
                $fights->push([
                    'combat' => $combat,
                    'category_id' => $category->id,
                    'distance' => $distance,
                    'stage' => $combat->tour,
                    // Groupe par groupe : la série du groupe d'abord, puis le tour dans le groupe.
                    'rank' => [$byGroup ? ($groupRank[$category->groupe] ?? 99) : 0, -$distance, $categoryRank[$category->id], $combat->position],
                ]);
            }
        }

        return $fights
            ->sortBy(fn ($f) => $f['rank'])
            ->values()
            ->map(fn ($f, $i) => [
                'order' => $i + 1,
                'aire' => $i % $aires + 1,
                'combat' => $f['combat'],
                'category_id' => $f['category_id'],
                'stage' => $f['stage'],
            ]);
    }
}
