<?php

namespace App\Support;

use App\Models\Disciple;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Doublons de disciples : une même personne ne doit exister qu'une fois dans une salle
 * (contrôlé à la saisie), et la ligue retrouve celles enregistrées dans deux salles (clusters).
 * Même personne = même prénom et nom (sans tenir compte des accents, majuscules ni espaces)
 * et date de naissance compatible : identique, ou même année quand l'une n'est connue qu'à
 * l'année (enregistrée au 1er janvier), ou inconnue d'un côté.
 */
class DiscipleDuplicates
{
    public static function nameKey(?string $prenom, ?string $nom): string
    {
        return preg_replace('/\s+/', ' ', Str::lower(Str::ascii(trim($prenom . ' ' . $nom))));
    }

    public static function sameBirth($a, $b): bool
    {
        if (!$a || !$b) {
            return true;
        }
        $a = Carbon::parse($a);
        $b = Carbon::parse($b);
        if ($a->isSameDay($b)) {
            return true;
        }
        $approximate = fn (Carbon $d) => $d->day === 1 && $d->month === 1;

        return $a->year === $b->year && ($approximate($a) || $approximate($b));
    }

    /**
     * Groupes de fiches qui semblent être la même personne, toutes salles confondues (ex. un
     * pratiquant de « SANS SALLE » retrouvé ensuite dans son club). Un groupe ne réunit que des
     * fiches de naissances compatibles deux à deux : deux homonymes nés à des dates différentes
     * ne sont pas signalés.
     *
     * @param  \Illuminate\Support\Collection<int, Disciple>  $disciples
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, Disciple>>
     */
    public static function clusters($disciples)
    {
        return $disciples
            ->groupBy(fn ($d) => self::nameKey($d->prenom, $d->nom))
            ->filter(fn ($group, $key) => $key !== '' && $group->count() > 1)
            ->flatMap(function ($group) {
                $clusters = [];
                foreach ($group as $d) {
                    foreach ($clusters as $i => $cluster) {
                        if (collect($cluster)->every(fn ($o) => self::sameBirth($o->date_naissance, $d->date_naissance))) {
                            $clusters[$i][] = $d;
                            continue 2;
                        }
                    }
                    $clusters[] = [$d];
                }

                return collect($clusters)->filter(fn ($c) => count($c) > 1)->map(fn ($c) => collect($c));
            })
            ->values();
    }

    /** Identifiants des fiches qui font partie d'un groupe de doublons (repère dans les listes). */
    public static function clusterIds($disciples): array
    {
        return self::clusters($disciples)->flatten(1)->pluck('id')->flip()->all();
    }

    /** Disciple (actif) de la salle qui est la même personne, sinon null. */
    public static function find(int $salleId, ?string $prenom, ?string $nom, $birth = null, ?int $exceptId = null): ?Disciple
    {
        $key = self::nameKey($prenom, $nom);

        return Disciple::where('salle_id', $salleId)->whereNull('archived_at')
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'prenom', 'nom', 'date_naissance', 'nmle', 'salle_id'])
            ->first(fn ($d) => self::nameKey($d->prenom, $d->nom) === $key && self::sameBirth($d->date_naissance, $birth));
    }
}
