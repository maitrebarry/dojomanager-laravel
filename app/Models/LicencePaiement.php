<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement de la licence régionale d'un disciple pour une année. Les paiements faits
 * ensemble partagent la même « reference » : c'est le numéro du reçu groupé.
 */
class LicencePaiement extends Model
{
    use ScopedToUser;

    protected static array $scopePaths = [
        'salle_id' => 'disciple.salle_id',
        'ligue_id' => 'ligue_id',
        'federation_id' => 'ligue.federation_id',
    ];

    protected $fillable = [
        'reference', 'disciple_id', 'ligue_id', 'annee', 'salle_id', 'salle_nom',
        'montant', 'mode_paiement', 'reference_paiement', 'date_paiement', 'created_by_user_id',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
        'annee' => 'integer',
        'date_paiement' => 'date',
    ];

    public function disciple(): BelongsTo
    {
        return $this->belongsTo(Disciple::class);
    }

    public function ligue(): BelongsTo
    {
        return $this->belongsTo(Ligue::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** Disciples (parmi $ids, ou tous) dont la licence régionale de l'année est payée à la ligue. */
    public static function paidDiscipleIds(int $ligueId, int $annee, ?array $ids = null): array
    {
        return self::where('ligue_id', $ligueId)->where('annee', $annee)
            ->when($ids !== null, fn ($q) => $q->whereIn('disciple_id', $ids))
            ->distinct()->pluck('disciple_id')->all();
    }

    /** Prochain numéro de reçu de la ligue : LR-2026-0001, LR-2026-0002… */
    public static function nextReference(int $ligueId, int $annee): string
    {
        $prefix = 'LR' . $ligueId . '-' . $annee . '-';
        $last = self::where('reference', 'like', $prefix . '%')->orderByDesc('reference')->value('reference');
        $number = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
