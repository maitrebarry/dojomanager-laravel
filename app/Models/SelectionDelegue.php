<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Membre de la délégation qui accompagne les athlètes d'une sélection nationale. */
class SelectionDelegue extends Model
{
    /** Fonctions, dans l'ordre d'affichage. */
    public const FONCTIONS = ['chef', 'coach', 'arbitre', 'medecin', 'officiel', 'autre'];

    protected $fillable = [
        'selection_id', 'disciple_id', 'origine', 'user_id', 'maitre_id', 'fonction', 'fonction_precision',
        'qualite', 'prenom', 'nom', 'sexe', 'grade_id', 'grade_libelle', 'numero_licence', 'telephone', 'photo', 'observations',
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

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** Grade : celui de la liste des grades, sinon celui écrit sur la fiche du maître. */
    public function gradeLabel(): ?string
    {
        return $this->grade?->nom_grade ?? $this->grade_libelle;
    }

    /** Clé de la personne liée (« u:12 », « m:3 », « d:45 »), pour le formulaire. */
    public function personKey(): ?string
    {
        return match (true) {
            (bool) $this->user_id => 'u:' . $this->user_id,
            (bool) $this->maitre_id => 'm:' . $this->maitre_id,
            (bool) $this->disciple_id => 'd:' . $this->disciple_id,
            default => null,
        };
    }

    public function fullName(): string
    {
        return $this->prenom . ' ' . mb_strtoupper($this->nom);
    }

    /** « Coach », « Autre (kiné) »… */
    public function fonctionLabel(): string
    {
        $label = __('messages.selections.fonction_' . $this->fonction);

        return $this->fonction_precision ? $label . ' (' . $this->fonction_precision . ')' : $label;
    }

    public function fonctionRank(): int
    {
        $rank = array_search($this->fonction, self::FONCTIONS, true);

        return $rank === false ? 99 : $rank;
    }
}
