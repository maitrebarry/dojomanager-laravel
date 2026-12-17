<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competition extends Model
{
    use HasFactory, ScopedToUser;

    // Une ligue voit ses compétitions, une fédération celles de toutes ses ligues.
    protected static array $scopePaths = [
        'ligue_id' => 'ligue_id',
        'federation_id' => 'federation_id',
    ];

    protected $fillable = [
        'nom',
        'date_competition',
        'date_fin',
        'lieu',
        'type',
        'bronze',
        'tolerance_g',
        'manche_s',
        'repos_s',
        'manches',
        'pesee_cloturee_at',
        'ordre_groupes',
        'ordre_mode',
        'federation_id',
        'ligue_id',
        'created_by_user_id',
    ];

    protected $casts = [
        'date_competition' => 'date',
        'date_fin' => 'date',
        'pesee_cloturee_at' => 'datetime',
        'ordre_groupes' => 'array',
    ];

    public function combats(): HasMany
    {
        return $this->hasMany(Combat::class);
    }

    public function categories(): HasMany
    {
        // Partout le même ordre : Seniors, Juniors, Cadets… (âge minimum décroissant, sans âge
        // à la fin), garçons puis filles, du plus léger au plus lourd (« + » en dernier).
        return $this->hasMany(CompetitionCategory::class)
            ->orderByRaw('COALESCE(age_min, age_max, -1) DESC')
            ->orderBy('groupe')
            ->orderByRaw("CASE sexe WHEN 'M' THEN 0 WHEN 'F' THEN 1 ELSE 2 END")
            ->orderByRaw('poids_max IS NULL')
            ->orderBy('poids_max')
            ->orderBy('id');
    }

    /**
     * Groupes d'âge dans l'ordre de passage choisi (noms de groupe : « Seniors », « Cadets »…).
     * Par défaut : du plus âgé au plus jeune. Les groupes ajoutés depuis le réglage suivent.
     */
    public function groupOrder(): array
    {
        $defaults = $this->categories->sortByDesc(fn ($c) => $c->age_min ?? $c->age_max ?? -1)
            ->pluck('groupe')->unique()->values()->all();
        $chosen = array_values(array_intersect($this->ordre_groupes ?? [], $defaults));

        return array_values(array_unique(array_merge($chosen, $defaults)));
    }

    /**
     * Catégories rangées selon l'ordre des groupes choisi (ordre de passage). Dans un groupe :
     * avec $bySize, les catégories qui ont le plus d'athlètes (donc de combats) d'abord, celles
     * de 2 athlètes (finale directe) en dernier ; puis garçons avant filles, du plus léger au
     * plus lourd (« + » en dernier). Sans $bySize : seulement sexe et poids (réglage des catégories).
     */
    public function sortedCategories($categories = null, bool $bySize = true)
    {
        $rank = array_flip($this->groupOrder());
        $size = fn ($c) => $c->athletes_count ?? ($c->relationLoaded('athletes') ? $c->athletes->count() : $c->athletes()->count());

        return ($categories ?? $this->categories)->sortBy(fn ($c) => [
            $rank[$c->groupe] ?? 99, $bySize ? -$size($c) : 0, $c->sexe === 'M' ? 0 : ($c->sexe === 'F' ? 1 : 2),
            $c->poids_max === null ? PHP_FLOAT_MAX : (float) $c->poids_max, $c->id,
        ])->values();
    }

    /** Athlètes de la compétition, hors absents (non pesés à la clôture de la pesée). */
    public function athletes(): HasMany
    {
        return $this->hasMany(CompetitionAthlete::class)->where('absent', false);
    }

    /** Absents : non pesés à la clôture de la pesée, réintégrables. */
    public function absents(): HasMany
    {
        return $this->hasMany(CompetitionAthlete::class)->where('absent', true);
    }

    /** Tous les inscrits, absents compris (contrôle des doublons). */
    public function allAthletes(): HasMany
    {
        return $this->hasMany(CompetitionAthlete::class);
    }

    public function federation(): BelongsTo
    {
        return $this->belongsTo(Federation::class);
    }

    public function ligue(): BelongsTo
    {
        return $this->belongsTo(Ligue::class);
    }

    /** Profil de la discipline (vocabulaire des coins, grades, catégories proposées). */
    public function profile(): array
    {
        return \App\Support\Discipline::forCompetition($this);
    }

    /**
     * Durées des combats (secondes) : celles de la compétition, à défaut celles de la
     * discipline. La durée d'une manche peut encore être précisée par catégorie.
     *
     * @return array{round: int, rest: int, rounds: int}
     */
    public function chronoSettings(): array
    {
        $default = $this->profile()['chrono'];

        return [
            'round' => $this->manche_s ?? $default['round'],
            'rest' => $this->repos_s ?? $default['rest'],
            'rounds' => $this->manches ?? $default['rounds'],
        ];
    }

    /** « 20/03/2027 » ou, sur plusieurs jours, « 20 → 21/03/2027 ». */
    public function datesLabel(): ?string
    {
        return \App\Support\DateRange::label($this->date_competition, $this->date_fin);
    }

    /** Jours de la compétition (du premier au dernier), au format Y-m-d. */
    public function days(): array
    {
        if (! $this->date_competition) {
            return [];
        }
        $end = $this->date_fin && $this->date_fin->gt($this->date_competition) ? $this->date_fin : $this->date_competition;

        return collect(\Carbon\CarbonPeriod::create($this->date_competition, $end))->map(fn ($d) => $d->toDateString())->take(10)->all();
    }

    /** Année de référence pour l'âge sportif (année de la compétition − année de naissance). */
    public function referenceYear(): int
    {
        return (int) ($this->date_competition?->year ?? now()->year);
    }
}
