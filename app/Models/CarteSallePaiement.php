<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paiement de la carte de licence de la salle d'un disciple pour une année. Les paiements
 * faits ensemble partagent la même « reference » : le numéro du reçu groupé.
 */
class CarteSallePaiement extends Model
{
    use ScopedToUser;

    protected static array $scopePaths = [
        'salle_id' => 'salle_id',
        'ligue_id' => 'salle.ligue_id',
        'federation_id' => 'salle.ligue.federation_id',
    ];

    protected $fillable = [
        'reference', 'disciple_id', 'salle_id', 'annee', 'montant',
        'mode_paiement', 'reference_paiement', 'date_paiement', 'created_by_user_id',
    ];

    protected $casts = ['montant' => 'decimal:2', 'annee' => 'integer', 'date_paiement' => 'date'];

    public function disciple(): BelongsTo { return $this->belongsTo(Disciple::class); }
    public function salle(): BelongsTo { return $this->belongsTo(Salle::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }

    /** Disciples (parmi $ids, ou tous) dont la carte de l'année est payée à la salle. */
    public static function paidDiscipleIds(int $salleId, int $annee, ?array $ids = null): array
    {
        return self::where('salle_id', $salleId)->where('annee', $annee)
            ->when($ids !== null, fn ($q) => $q->whereIn('disciple_id', $ids))
            ->distinct()->pluck('disciple_id')->all();
    }

    /**
     * Disciples dont la carte peut s'imprimer : tous si la salle n'a pas de tarif cette année
     * (carte gratuite), sinon ceux qui l'ont payée. null = pas de restriction.
     */
    public static function printableIds(int $salleId, int $annee, array $ids): ?array
    {
        return CarteSalleTarif::montantFor($salleId, $annee) ? self::paidDiscipleIds($salleId, $annee, $ids) : null;
    }

    /** Prochain numéro de reçu de la salle : CS4-2026-0001… */
    public static function nextReference(int $salleId, int $annee): string
    {
        $prefix = 'CS' . $salleId . '-' . $annee . '-';
        $last = self::where('reference', 'like', $prefix . '%')->orderByDesc('reference')->value('reference');
        $number = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
