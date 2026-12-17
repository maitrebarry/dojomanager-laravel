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
        'observations', 'statut', 'envoyee_at', 'inscrite_at', 'created_by_user_id',
    ];

    protected $casts = [
        'date_competition' => 'date',
        'date_fin' => 'date',
        'envoyee_at' => 'datetime',
        'inscrite_at' => 'datetime',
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

    /** Année de référence de l'âge sportif (année de la compétition − année de naissance). */
    public function referenceYear(): int
    {
        return (int) ($this->date_competition?->year ?? $this->competition?->date_competition?->year ?? now()->year);
    }
}
