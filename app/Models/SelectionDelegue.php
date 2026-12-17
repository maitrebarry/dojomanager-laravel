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
        'selection_id', 'disciple_id', 'fonction', 'fonction_precision', 'prenom', 'nom', 'sexe',
        'grade_id', 'numero_licence', 'telephone', 'observations',
    ];

    public function selection(): BelongsTo
    {
        return $this->belongsTo(SelectionNationale::class, 'selection_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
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
