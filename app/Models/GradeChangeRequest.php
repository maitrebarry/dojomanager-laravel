<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande de changement de grade d'un disciple : le maître demande, la ligue accepte ou refuse. */
class GradeChangeRequest extends Model
{
    use ScopedToUser;

    public const PENDING = 'EN_ATTENTE';
    public const ACCEPTED = 'ACCEPTEE';
    public const REFUSED = 'REFUSEE';
    public const CANCELLED = 'ANNULEE';   // acceptée puis annulée par la ligue

    /** Changement de grade, ou rectification des dates d'obtention (ouverte une seule fois). */
    public const TYPE_GRADE = 'GRADE';
    public const TYPE_DATES = 'DATES';

    protected static array $scopePaths = [
        'salle_id' => 'salle_id',
        'ligue_id' => 'ligue_id',
        'federation_id' => 'ligue.federation_id',
    ];

    protected $fillable = [
        'disciple_id', 'type', 'salle_id', 'ligue_id', 'current_grade_id', 'requested_grade_id', 'date_obtention', 'motif',
        'statut', 'requested_by_user_id', 'decided_by_user_id', 'decided_at', 'used_at', 'decision_note',
    ];

    protected $casts = ['date_obtention' => 'date', 'decided_at' => 'datetime', 'used_at' => 'datetime'];

    public function isDates(): bool
    {
        return $this->type === self::TYPE_DATES;
    }

    public function disciple(): BelongsTo { return $this->belongsTo(Disciple::class); }
    public function salle(): BelongsTo { return $this->belongsTo(Salle::class); }
    public function ligue(): BelongsTo { return $this->belongsTo(Ligue::class); }
    public function currentGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'current_grade_id'); }
    public function requestedGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'requested_grade_id'); }
    public function requestedBy(): BelongsTo { return $this->belongsTo(User::class, 'requested_by_user_id'); }
    public function decidedBy(): BelongsTo { return $this->belongsTo(User::class, 'decided_by_user_id'); }
}
