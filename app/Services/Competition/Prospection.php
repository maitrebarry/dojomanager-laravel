<?php

namespace App\Services\Competition;

use App\Models\Competition;
use App\Models\CompetitionCategory;
use Illuminate\Support\Collection;

/**
 * Prospection des combats d'une compétition de ligue : pour chaque catégorie, les athlètes
 * classés (or, argent, bronze, puis les autres par nombre de victoires), avec leur pesée et
 * leur club, pour choisir ceux qui représenteront la ligue au niveau national.
 */
class Prospection
{
    /**
     * @return Collection<int, array{category: CompetitionCategory, groupe: string, sexe: ?string, label: string, weight: string, complete: bool, rows: array}>
     */
    public static function for(Competition $competition): Collection
    {
        $competition->load(['categories.athletes', 'categories.combats']);
        $draws = app(DrawService::class);
        $weights = self::weightLabels($competition);
        $year = $competition->referenceYear();

        return $competition->sortedCategories(null, false)->map(function (CompetitionCategory $category) use ($draws, $weights, $year) {
            $podium = $category->athletes->isNotEmpty() ? $draws->podium($category) : ['gold' => null, 'silver' => null, 'bronze' => [], 'complete' => false];
            $wins = [];
            foreach ($category->combats as $combat) {
                if (! $combat->exempt && $combat->vainqueur_athlete_id) {
                    $wins[$combat->vainqueur_athlete_id] = ($wins[$combat->vainqueur_athlete_id] ?? 0) + 1;
                }
            }
            $medal = [];
            if ($podium['complete']) {
                if ($podium['gold']) {
                    $medal[$podium['gold']->id] = 'or';
                }
                if ($podium['silver']) {
                    $medal[$podium['silver']->id] = 'argent';
                }
                foreach ($podium['bronze'] as $b) {
                    $medal[$b->id] = 'bronze';
                }
            }
            $rank = ['or' => 1, 'argent' => 2, 'bronze' => 3];
            $rows = $category->athletes->map(fn ($a) => [
                'athlete' => $a,
                'resultat' => $medal[$a->id] ?? 'participant',
                'victoires' => $wins[$a->id] ?? 0,
                'age' => $a->sportAge($year),
            ])->sortBy(fn ($r) => [$rank[$r['resultat']] ?? 9, -$r['victoires'], $r['athlete']->nom, $r['athlete']->prenom])->values()->all();

            return [
                'category' => $category,
                'groupe' => $category->groupe,
                'sexe' => $category->sexe,
                'label' => $category->groupLabel() . ' ' . $weights[$category->id],
                'weight' => $weights[$category->id],
                'complete' => $podium['complete'],
                'rows' => $rows,
            ];
        })->filter(fn ($c) => count($c['rows']) > 0)->values();
    }

    /** « -68 kg » / « +87 kg » par catégorie (le « + » reprend la limite de la catégorie précédente). */
    public static function weightLabels(Competition $competition): array
    {
        $labels = [];
        $competition->categories->groupBy(fn (CompetitionCategory $c) => $c->groupKey())->each(function ($group) use (&$labels) {
            $previousMax = null;
            foreach ($group->sortBy(fn ($c) => $c->poids_max === null ? PHP_FLOAT_MAX : (float) $c->poids_max) as $category) {
                $labels[$category->id] = $category->weightLabel($previousMax);
                $previousMax = $category->poids_max !== null ? (float) $category->poids_max : $previousMax;
            }
        });

        return $labels;
    }
}
