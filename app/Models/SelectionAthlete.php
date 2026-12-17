<?php

namespace App\Models;

use App\Services\Competition\KnownAthletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Athlète retenu dans une sélection nationale (prospection des combats ou ajout manuel). */
class SelectionAthlete extends Model
{
    public const RESULTATS = ['or', 'argent', 'bronze', 'participant'];

    protected $fillable = [
        'selection_id', 'disciple_id', 'source', 'source_competition_id', 'source_athlete_id',
        'resultat', 'victoires', 'resultat_libelle', 'prenom', 'nom', 'sexe', 'date_naissance',
        'lieu_naissance', 'poids', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id',
        'numero_licence', 'telephone', 'statut', 'observations',
    ];

    protected $casts = [
        'date_naissance' => 'date',
        'poids' => 'decimal:3',
    ];

    public function selection(): BelongsTo
    {
        return $this->belongsTo(SelectionNationale::class, 'selection_id');
    }

    public function disciple(): BelongsTo
    {
        return $this->belongsTo(Disciple::class);
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function sourceCompetition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'source_competition_id');
    }

    public function fullName(): string
    {
        return $this->prenom . ' ' . mb_strtoupper($this->nom);
    }

    /** Même personne : même prénom et nom (sans accents ni casse), même année de naissance si connue. */
    public function personKey(): array
    {
        return ['key' => KnownAthletes::nameKey($this->prenom, $this->nom), 'year' => $this->date_naissance?->year];
    }

    /** « Seniors garçons -68 kg » */
    public function categoryLabel(): string
    {
        $sexe = match ($this->sexe) { 'M' => 'garçons', 'F' => 'filles', default => '' };

        return trim(implode(' ', array_filter([$this->groupe, $this->groupe ? $sexe : null, $this->categorie])));
    }

    /** Tri : groupe (âge décroissant fourni par l'appelant), sexe, puis poids croissant (« + » en dernier). */
    public function weightSort(): float
    {
        if (! $this->categorie) {
            return PHP_FLOAT_MAX;
        }
        $n = (float) str_replace(',', '.', preg_replace('/[^0-9,.]/', '', $this->categorie));

        return str_starts_with(trim($this->categorie), '+') ? 10000 + $n : $n;
    }
}
