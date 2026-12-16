<?php

namespace App\Models;

use App\Models\Concerns\ScopedToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradePassageSession extends Model
{
    use HasFactory, ScopedToUser;

    protected static array $scopePaths = [
        'federation_id' => 'federation_id',
    ];

    protected $table = 'grade_passage_sessions';

    protected $fillable = [
        'date_session',
        'date_session_2',
        'jour2_grade_id',
        'lieu',
        'type_grade',
        'frais_participation',
        'type_notation',
        'bareme',
        'federation_id',
        'ligue_id',
        'annonce',
        'finalisee',
        'created_by_user_id',
    ];

    protected $casts = [
        'date_session' => 'date',
        'date_session_2' => 'date',
        'frais_participation' => 'decimal:2',
        'bareme' => 'integer',
        'finalisee' => 'boolean',
    ];

    public function jour2Grade(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Grade::class, 'jour2_grade_id');
    }

    /** Session sur deux jours ? */
    public function isTwoDays(): bool
    {
        return $this->date_session_2 !== null && $this->jour2_grade_id !== null;
    }

    /**
     * Date de passage d'un grade visé : le second jour à partir du grade « jour2 »
     * (niveau supérieur ou égal), sinon le premier jour.
     */
    public function dateFor(?int $proposedGradeId): ?\Illuminate\Support\Carbon
    {
        if (!$this->isTwoDays() || !$proposedGradeId) {
            return $this->date_session;
        }
        $target = self::niveauOf($proposedGradeId);
        $seuil = self::niveauOf((int) $this->jour2_grade_id);

        return ($target !== null && $seuil !== null && $target >= $seuil) ? $this->date_session_2 : $this->date_session;
    }

    private static array $niveaux = [];

    private static function niveauOf(int $gradeId): ?int
    {
        return self::$niveaux[$gradeId] ??= Grade::whereKey($gradeId)->value('niveau');
    }

    /** « 28/06/2026 » ou « 28/06/2026 et 29/06/2026 ». */
    public function datesLabel(): string
    {
        $first = $this->date_session?->format('d/m/Y') ?? '';

        return $this->isTwoDays() ? $first . ' ' . __('messages.grade_passages.and') . ' ' . $this->date_session_2->format('d/m/Y') : $first;
    }

    public function candidats(): HasMany
    {
        return $this->hasMany(GradePassageCandidate::class, 'session_id');
    }
}
