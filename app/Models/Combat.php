<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Combat extends Model
{
    use HasFactory;

    protected $fillable = [
        'tour',
        'competition_id',
        'combattant1_id',
        'combattant2_id',
        'vainqueur_id',
        'category_id',
        'round',
        'position',
        'numero',
        'athlete1_id',
        'athlete2_id',
        'vainqueur_athlete_id',
        'exempt',
        'troisieme_place',
        'score',
        'decision',
        'manches',
        'manches_saisie',
        'joue_at',
    ];

    protected $casts = [
        'manches' => 'array',
        'manches_saisie' => 'array',
        'exempt' => 'boolean',
        'troisieme_place' => 'boolean',
        'joue_at' => 'datetime',
        'round' => 'integer',
        'position' => 'integer',
    ];

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function combattant1(): BelongsTo
    {
        return $this->belongsTo(Disciple::class, 'combattant1_id');
    }

    public function combattant2(): BelongsTo
    {
        return $this->belongsTo(Disciple::class, 'combattant2_id');
    }

    public function vainqueur(): BelongsTo
    {
        return $this->belongsTo(Disciple::class, 'vainqueur_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'category_id');
    }

    /** Combattant bleu (chung), en haut du tableau. */
    public function athlete1(): BelongsTo
    {
        return $this->belongsTo(CompetitionAthlete::class, 'athlete1_id');
    }

    /** Combattant rouge (hong), en bas du tableau. */
    public function athlete2(): BelongsTo
    {
        return $this->belongsTo(CompetitionAthlete::class, 'athlete2_id');
    }

    public function vainqueurAthlete(): BelongsTo
    {
        return $this->belongsTo(CompetitionAthlete::class, 'vainqueur_athlete_id');
    }

    /** Combat prêt à être disputé : deux combattants connus, pas encore de vainqueur. */
    public function isReady(): bool
    {
        return !$this->exempt && $this->athlete1_id && $this->athlete2_id && !$this->vainqueur_athlete_id;
    }

    public function loserId(): ?int
    {
        if (!$this->vainqueur_athlete_id || $this->exempt) {
            return null;
        }

        return $this->vainqueur_athlete_id === $this->athlete1_id ? $this->athlete2_id : $this->athlete1_id;
    }

    /** Résultat affiché : score, et mode de victoire s'il n'est pas aux points (« PUN », « 1-0 · PUN »). */
    public function resultText(array $profile, bool $long = false): string
    {
        $decision = $this->decision && $this->decision !== 'points' ? ($profile['decisions'][$this->decision] ?? null) : null;
        $label = $decision ? ($long ? $decision['label'] : ($decision['short'] ?: $decision['label'])) : '';

        // Version longue : détail des manches (« 2-1 (5-3, 2-4, 6-1) »).
        $roundText = function ($m) use ($profile) {
            $points = $m[0] !== null && $m[1] !== null ? $m[0] . '-' . $m[1] : '';
            $decision = isset($m[3]) ? ($profile['round_decisions'][$m[3]]['short'] ?? $m[3]) : '';

            return trim($points . ' ' . $decision) ?: '?';
        };
        $rounds = $long && $this->manches ? '(' . implode(', ', array_map($roundText, $this->manches)) . ')' : '';

        return implode(' · ', array_filter([trim(trim((string) $this->score) . ' ' . $rounds), $label]));
    }
}
