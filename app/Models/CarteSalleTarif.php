<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tarif de la carte de licence de la salle pour une année. */
class CarteSalleTarif extends Model
{
    protected $fillable = ['salle_id', 'annee', 'montant'];

    protected $casts = ['montant' => 'decimal:2', 'annee' => 'integer'];

    public static function montantFor(int $salleId, int $annee): ?float
    {
        $montant = self::where('salle_id', $salleId)->where('annee', $annee)->value('montant');

        return $montant === null ? null : (float) $montant;
    }
}
