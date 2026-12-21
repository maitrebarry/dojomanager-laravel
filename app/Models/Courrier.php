<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lettre de la ligue (demande d'audience, de soutien, invitation…), numérotée et signée. */
class Courrier extends Model
{
    use ScopedToUser;

    protected static array $scopePaths = [
        'ligue_id' => 'ligue_id',
        'federation_id' => 'ligue.federation_id',
    ];

    protected $fillable = [
        'ligue_id', 'numero', 'modele', 'expediteur', 'destinataire', 'objet', 'references', 'pieces_jointes',
        'corps', 'ampliations', 'fait_a', 'date_courrier', 'created_by_user_id',
    ];

    protected $casts = [
        'date_courrier' => 'date',
    ];

    public function ligue(): BelongsTo
    {
        return $this->belongsTo(Ligue::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
