<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarif de la licence régionale d'une ligue pour une année. */
class LicenceTarif extends Model
{
    protected $fillable = ['ligue_id', 'annee', 'montant'];

    protected $casts = ['montant' => 'decimal:2', 'annee' => 'integer'];

    public function ligue(): BelongsTo
    {
        return $this->belongsTo(Ligue::class);
    }

    public static function montantFor(int $ligueId, int $annee): ?float
    {
        $montant = self::where('ligue_id', $ligueId)->where('annee', $annee)->value('montant');

        return $montant === null ? null : (float) $montant;
    }
}
