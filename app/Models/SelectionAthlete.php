<?php

namespace App\Models;

use App\Services\Competition\KnownAthletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Athlète retenu dans une sélection nationale (prospection des combats ou ajout manuel). */
class SelectionAthlete extends Model
{
    public const RESULTATS = ['or', 'argent', 'bronze', 'participant'];

    /** Épreuves d'un championnat : combat et formes techniques (poomsae, kata). */
    public const EPREUVES = ['combat', 'forme'];

    /** Formes : individuel, paire (mixte, 2 athlètes) ou équipe (3 du même sexe). */
    public const FORME_TYPES = ['individuel', 'paire', 'equipe'];

    /** Effectif attendu d'une paire / équipe. */
    public const FORME_SIZE = ['paire' => 2, 'equipe' => 3];

    protected $fillable = [
        'selection_id', 'disciple_id', 'user_id', 'ceinture_noire_id', 'source', 'epreuve', 'forme_type', 'equipe', 'source_competition_id', 'source_athlete_id',
        'resultat', 'victoires', 'resultat_libelle', 'prenom', 'nom', 'sexe', 'date_naissance',
        'lieu_naissance', 'poids', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id', 'date_obtention_grade',
        'numero_licence', 'telephone', 'photo', 'statut', 'observations',
    ];

    protected $casts = [
        'date_naissance' => 'date',
        'date_obtention_grade' => 'date',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ceintureNoire(): BelongsTo
    {
        return $this->belongsTo(CeintureNoireManuelle::class);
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

    /** A une fiche (disciple, compte ou ceinture noire) d'où imprimer sa carte de licence. */
    public function hasFiche(): bool
    {
        return (bool) ($this->disciple_id || $this->user_id || $this->ceinture_noire_id);
    }

    public function isForme(): bool
    {
        return $this->epreuve === 'forme';
    }

    /**
     * « Seniors garçons -68 kg » (combat) ; « Poomsae · Juniors filles · Individuel »,
     * « Poomsae · Cadets · Paire mixte » (formes).
     */
    public function categoryLabel(string $formsLabel = 'Poomsae'): string
    {
        $sexe = match ($this->sexe) { 'M' => 'garçons', 'F' => 'filles', default => '' };
        if ($this->isForme()) {
            $type = match ($this->forme_type) { 'paire' => 'Paire mixte', 'equipe' => 'Équipe', default => 'Individuel' };

            return implode(' · ', array_filter([$formsLabel, trim($this->groupe . ' ' . ($this->forme_type === 'paire' ? '' : $sexe)) ?: null, $type]));
        }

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
