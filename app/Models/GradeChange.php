<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal des changements de grade (et des corrections de dates) des disciples. */
class GradeChange extends Model
{
    use ScopedToUser;

    /** Origine du changement. */
    public const SOURCES = ['PASSATION', 'DEMANDE', 'DIRECT', 'SAISIE', 'DATES'];

    protected static array $scopePaths = [
        'salle_id' => 'salle_id',
        'ligue_id' => 'ligue_id',
        'federation_id' => 'ligue.federation_id',
    ];

    protected $fillable = ['disciple_id', 'salle_id', 'ligue_id', 'from_grade_id', 'to_grade_id', 'source', 'session_id', 'request_id', 'user_id', 'details', 'reverted_at'];

    protected $casts = ['reverted_at' => 'datetime'];

    public function disciple(): BelongsTo { return $this->belongsTo(Disciple::class); }
    public function salle(): BelongsTo { return $this->belongsTo(Salle::class); }
    public function ligue(): BelongsTo { return $this->belongsTo(Ligue::class); }
    public function fromGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'from_grade_id'); }
    public function toGrade(): BelongsTo { return $this->belongsTo(Grade::class, 'to_grade_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
