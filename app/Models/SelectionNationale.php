<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sélection d'une ligue pour une compétition nationale de la fédération. */
class SelectionNationale extends Model
{
    use ScopedToUser;

    protected $table = 'selections_nationales';

    // Une ligue voit ses sélections, une fédération celles de ses ligues.
    protected static array $scopePaths = [
        'ligue_id' => 'ligue_id',
        'federation_id' => 'federation_id',
    ];

    public const STATUTS = ['brouillon', 'envoyee', 'inscrite'];

    protected $fillable = [
        'ligue_id', 'federation_id', 'competition_id', 'titre', 'date_competition', 'date_fin', 'lieu',
        'observations', 'ordre_mission', 'statut', 'envoyee_at', 'inscrite_at', 'created_by_user_id',
    ];

    protected $casts = [
        'date_competition' => 'date',
        'date_fin' => 'date',
        'envoyee_at' => 'datetime',
        'inscrite_at' => 'datetime',
        'ordre_mission' => 'array',
    ];

    public function ligue(): BelongsTo
    {
        return $this->belongsTo(Ligue::class);
    }

    public function federation(): BelongsTo
    {
        return $this->belongsTo(Federation::class);
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(SelectionAthlete::class, 'selection_id');
    }

    /** Délégation qui accompagne les athlètes, rangée par fonction. */
    public function delegues(): HasMany
    {
        return $this->hasMany(SelectionDelegue::class, 'selection_id');
    }

    /** La ligue modifie sa sélection tant qu'elle ne l'a pas envoyée. */
    public function isEditable(): bool
    {
        return $this->statut === 'brouillon';
    }

    /** « 20/03/2027 » ou « 20 → 21/03/2027 » (championnat sur deux jours). */
    public function datesLabel(): ?string
    {
        return \App\Support\DateRange::label($this->date_competition, $this->date_fin);
    }

    /**
     * Ordre de mission de la délégation : ce qui a été saisi, sinon des valeurs proposées
     * d'après la sélection (objet, lieu, départ la veille, retour le lendemain de la fin…).
     *
     * @return array<string, string|null>
     */
    public function ordreMission(): array
    {
        $debut = $this->date_competition;
        $fin = $this->date_fin ?? $debut;
        $chef = $this->delegues->firstWhere('fonction', 'chef');

        return array_merge([
            'numero' => '',
            'references' => '',
            'objet' => 'Participation au ' . ($this->competition?->nom ?? $this->titre),
            'destination' => (string) $this->lieu,
            'date_depart' => $debut?->copy()->subDay()->toDateString(),
            'date_retour' => $fin?->copy()->addDay()->toDateString(),
            'chef' => $chef?->fullName() ?? '',
            'transport' => 'Transport en commun',
            'prise_en_charge' => '',
            'fait_a' => (string) ($this->ligue?->region ?: ''),
            'date_signature' => now()->toDateString(),
        ], array_filter($this->ordre_mission ?? [], fn ($v) => $v !== null));
    }

    /** Année de référence de l'âge sportif (année de la compétition − année de naissance). */
    public function referenceYear(): int
    {
        return (int) ($this->date_competition?->year ?? $this->competition?->date_competition?->year ?? now()->year);
    }
}
