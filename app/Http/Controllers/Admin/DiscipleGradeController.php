<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Support\GradeGovernance;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Grades des disciples, côté maître, en dehors des passations de grades.
 * Fiche encore en saisie (aucune licence régionale payée) : le maître règle le grade lui-même.
 * Fiche verrouillée : il envoie une demande à la ligue, qui l'accepte ou la refuse
 * (GradeChangeController) ; cf. App\Support\GradeGovernance. Tout est inscrit au journal.
 */
class DiscipleGradeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:maitre')->except(['history', 'saveHistory']);
        // Dates d'obtention : aussi pour la ligue / la fédération (contrôle fin dans GradeGovernance).
        $this->middleware('role:maitre,ligue,federation')->only(['history', 'saveHistory']);
        $this->middleware('permission:DISCIPLE_UPDATE');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('search'));
        $gradeId = $request->query('grade_id');

        $sequence = $this->gradeSequence($user);
        $nextGradeMap = $this->nextGradeMap($sequence);

        $disciples = Disciple::active()
            ->visibleTo($user)
            ->with('grade')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('nom', 'like', "%{$search}%")
                        ->orWhere('prenom', 'like', "%{$search}%")
                        ->orWhere('nom_complet', 'like', "%{$search}%")
                        ->orWhere('nmle', 'like', "%{$search}%");
                });
            })
            ->when($gradeId !== null && $gradeId !== '', fn ($q) => $q->where('grade_id', $gradeId))
            ->orderBy('prenom')->orderBy('nom')
            ->get();

        return view('admin.disciples.grade-updates', [
            'locked' => GradeGovernance::lockedIds($disciples->pluck('id')),
            'pendingRequests' => GradeChangeRequest::where('statut', GradeChangeRequest::PENDING)->where('type', GradeChangeRequest::TYPE_GRADE)
                ->whereIn('disciple_id', $disciples->pluck('id'))->with('requestedGrade:id,nom_grade')->get()->keyBy('disciple_id'),
            'pendingDates' => GradeChangeRequest::where('statut', GradeChangeRequest::PENDING)->where('type', GradeChangeRequest::TYPE_DATES)
                ->whereIn('disciple_id', $disciples->pluck('id'))->pluck('disciple_id')->flip(),
            'datesUnlocked' => GradeGovernance::datesUnlockedIds($disciples->pluck('id')),
            'myRequests' => GradeChangeRequest::visibleTo($user)->with(['disciple:id,prenom,nom', 'requestedGrade:id,nom_grade', 'decidedBy:id,name'])
                ->latest()->limit(15)->get(),
            'canDecide' => GradeGovernance::canDecide($user),
            'canLockedDates' => GradeGovernance::canEditLockedDates($user),
            'disciples' => $disciples,
            'grades' => $sequence,
            'nextGradeMap' => $nextGradeMap,
            'search' => $search,
            'gradeId' => $gradeId,
            'page_title' => __('messages.disciple_grades.title'),
        ]);
    }

    /**
     * Dates des passations clôturées où les disciples ont été déclarés admis :
     * ["discipleId-gradeId" => date de la session].
     */
    public static function sessionDates(Collection $discipleIds): array
    {
        return \App\Models\GradePassageCandidate::query()
            ->join('grade_passage_sessions as s', 's.id', '=', 'grade_passage_candidates.session_id')
            ->where('s.finalisee', true)->whereNotNull('s.date_session')
            ->where('grade_passage_candidates.candidate_type', 'DISCIPLE')->where('grade_passage_candidates.resultat', 'ADMIS')
            ->whereIn('grade_passage_candidates.source_id', $discipleIds)
            ->orderBy('s.date_session')
            ->get(['grade_passage_candidates.source_id', 'grade_passage_candidates.proposed_grade_id', 's.date_session'])
            ->mapWithKeys(fn ($c) => [$c->source_id . '-' . $c->proposed_grade_id => substr((string) $c->date_session, 0, 10)])
            ->all();
    }

    public function apply(Request $request): RedirectResponse
    {
        $user = $request->user();
        $sequence = $this->gradeSequence($user);

        $validated = $request->validate([
            'disciple_ids' => ['required', 'array', 'min:1'],
            'disciple_ids.*' => ['integer', 'exists:disciples,id'],
            'update_mode' => ['required', 'in:next,custom'],
            'target_grade_id' => ['nullable', 'integer', Rule::in($sequence->pluck('id')->all())],
            'date_obtention' => ['nullable', 'date', 'before_or_equal:today'],
            'motif' => ['nullable', 'string', 'max:500'],
        ], [
            'disciple_ids.required' => __('messages.disciple_grades.no_selection'),
            'target_grade_id.in' => __('messages.disciple_grades.invalid_target'),
        ]);

        if ($validated['update_mode'] === 'custom' && empty($validated['target_grade_id'])) {
            return back()->withInput()->with('warning', __('messages.disciple_grades.choose_target'));
        }

        $nextGradeMap = $this->nextGradeMap($sequence);
        $disciples = Disciple::active()->visibleTo($user)->whereIn('id', $validated['disciple_ids'])->with('salle:id,ligue_id')->get();
        $locked = GradeGovernance::lockedIds($disciples->pluck('id'));
        $motif = trim((string) ($validated['motif'] ?? ''));
        $date = $validated['date_obtention'] ?? now()->toDateString();
        // Admis à une passation clôturée : la date d'obtention est celle de la session, pas celle du jour.
        $sessionDates = self::sessionDates($disciples->pluck('id'));

        // Une demande à la ligue doit être motivée.
        $needsRequest = $disciples->contains(fn ($d) => !GradeGovernance::canChangeGrade($user, $d, isset($locked[$d->id])));
        if ($needsRequest && $motif === '') {
            return back()->withInput()->with('warning', __('messages.grade_governance.motif_required'));
        }

        $updated = $requested = $skipped = 0;
        $pending = GradeChangeRequest::where('statut', GradeChangeRequest::PENDING)->where('type', GradeChangeRequest::TYPE_GRADE)
            ->whereIn('disciple_id', $disciples->pluck('id'))->pluck('disciple_id')->flip();

        DB::transaction(function () use ($disciples, $validated, $nextGradeMap, $locked, $user, $motif, $date, $sessionDates, $request, $pending, &$updated, &$requested, &$skipped) {
            foreach ($disciples as $disciple) {
                $targetGradeId = $validated['update_mode'] === 'next'
                    ? ($nextGradeMap[$disciple->grade_id ?? 0] ?? null)
                    : (int) $validated['target_grade_id'];

                if (!$targetGradeId || $targetGradeId === (int) $disciple->grade_id) {
                    $skipped++;
                    continue;
                }

                $isLocked = isset($locked[$disciple->id]);
                $gradeDate = $sessionDates[$disciple->id . '-' . $targetGradeId] ?? $date;
                if (!GradeGovernance::canChangeGrade($user, $disciple, $isLocked)) {
                    if (isset($pending[$disciple->id])) {
                        $skipped++; // une demande attend déjà la décision de la ligue
                        continue;
                    }
                    GradeChangeRequest::create([
                        'disciple_id' => $disciple->id, 'type' => GradeChangeRequest::TYPE_GRADE, 'salle_id' => $disciple->salle_id, 'ligue_id' => $disciple->salle?->ligue_id,
                        'current_grade_id' => $disciple->grade_id, 'requested_grade_id' => $targetGradeId,
                        'date_obtention' => $gradeDate, 'motif' => $motif, 'statut' => GradeChangeRequest::PENDING,
                        'requested_by_user_id' => $user->id,
                    ]);
                    $requested++;
                    continue;
                }

                $from = $disciple->grade_id;
                $disciple->update(['grade_id' => $targetGradeId, 'date_obtention_grade' => $gradeDate]);

                // Date d'obtention de CE grade : tableau des grades de la carte de licence.
                DiscipleGradeHistorique::updateOrCreate(
                    ['disciple_id' => $disciple->id, 'grade_id' => $targetGradeId],
                    ['date_obtention' => $gradeDate]
                );
                GradeGovernance::log($disciple, $from, $targetGradeId, $isLocked ? 'DIRECT' : 'SAISIE', $user, ['details' => $motif ?: null]);
                $updated++;
            }
        });

        $message = __('messages.disciple_grades.updated_count', ['count' => $updated]);
        if ($requested > 0) {
            $message .= ' ' . __('messages.grade_governance.requested_count', ['count' => $requested]);
        }
        if ($skipped > 0) {
            $message .= ' ' . __('messages.disciple_grades.skipped_count', ['count' => $skipped]);
        }

        return redirect()
            ->route('admin.disciples.grades.index', $request->only(['search', 'grade_id']))
            ->with('success', $message);
    }

    /**
     * Fiche verrouillée, sans la permission « Modifier les dates » : le maître demande à la ligue
     * de rectifier les dates. Acceptée, la correction lui est ouverte une seule fois.
     */
    public function requestDates(Request $request, Disciple $disciple): RedirectResponse
    {
        $this->authorizeScope($disciple);
        $user = $request->user();
        if (GradeGovernance::canEditDates($user, $disciple)) {
            return redirect()->route('admin.disciples.grades.history', $disciple);
        }
        $motif = trim((string) $request->validate(['motif' => ['nullable', 'string', 'max:500']])['motif'] ?? '');
        if ($motif === '') {
            return back()->with('warning', __('messages.grade_governance.motif_required'));
        }
        $already = GradeChangeRequest::where('disciple_id', $disciple->id)->where('type', GradeChangeRequest::TYPE_DATES)
            ->where('statut', GradeChangeRequest::PENDING)->exists();
        if (!$already) {
            $disciple->loadMissing('salle:id,ligue_id');
            GradeChangeRequest::create([
                'disciple_id' => $disciple->id, 'type' => GradeChangeRequest::TYPE_DATES, 'salle_id' => $disciple->salle_id,
                'ligue_id' => $disciple->salle?->ligue_id, 'current_grade_id' => $disciple->grade_id, 'motif' => $motif,
                'statut' => GradeChangeRequest::PENDING, 'requested_by_user_id' => $user->id,
            ]);
        }

        return back()->with('success', __('messages.grade_governance.dates_requested', ['name' => $disciple->prenom . ' ' . $disciple->nom]));
    }

    /**
     * Historique des dates d'obtention, grade par grade — permet de rattraper
     * les grades obtenus avant l'usage de l'application (aucune trace créée
     * automatiquement pour eux) et de corriger une date. Alimente le tableau
     * des grades imprimé au verso de la carte de licence (planche.blade.php).
     */
    public function history(Disciple $disciple): View
    {
        $this->authorizeScope($disciple);
        abort_unless(GradeGovernance::canEditDates(request()->user(), $disciple), 403, __('messages.grade_governance.dates_forbidden'));
        $disciple->load('grade', 'gradeHistoriques');

        $sequence = $this->gradeSequence(request()->user());
        $dates = $disciple->gradeHistoriques->pluck('date_obtention', 'grade_id');

        // Le premier grade de la séquence (9ème KEUP) correspond à l'entrée du
        // disciple au dojo : pré-remplir avec sa date d'inscription tant qu'aucune
        // date précise n'a été saisie pour ce grade.
        $firstGrade = $sequence->first();
        if ($firstGrade && !$dates->has($firstGrade->id) && $disciple->date_inscription) {
            $dates = $dates->put($firstGrade->id, $disciple->date_inscription);
        }

        return view('admin.disciples.grade-history', [
            'locked' => GradeGovernance::isLocked($disciple),
            // Ouverte par une rectification acceptée (et non par une permission) : à usage unique.
            'oneTime' => GradeGovernance::isLocked($disciple) && !GradeGovernance::canEditLockedDates(request()->user())
                ? GradeGovernance::datesUnlock($disciple) : null,
            'disciple' => $disciple,
            'grades' => $sequence,
            'dates' => $dates,
            'page_title' => __('messages.disciple_grades.history_title'),
        ]);
    }

    public function saveHistory(Request $request, Disciple $disciple): RedirectResponse
    {
        $this->authorizeScope($disciple);
        abort_unless(GradeGovernance::canEditDates($request->user(), $disciple), 403, __('messages.grade_governance.dates_forbidden'));
        $disciple->loadMissing('grade:id,niveau');
        // Seulement les grades déjà atteints : la date d'un grade futur ne fait pas avancer le disciple.
        $sequence = $this->gradeSequence($request->user())
            ->filter(fn ($g) => $disciple->grade && $g->niveau <= $disciple->grade->niveau);
        $before = $disciple->gradeHistoriques()->pluck('date_obtention', 'grade_id')->map(fn ($d) => $d?->format('Y-m-d'));

        $validated = $request->validate([
            'dates' => ['nullable', 'array'],
            'dates.*' => ['nullable', 'date'],
        ]);

        $validGradeIds = $sequence->pluck('id')->all();

        foreach ($validated['dates'] ?? [] as $gradeId => $date) {
            if (!in_array((int) $gradeId, $validGradeIds, true)) {
                continue;
            }

            if (blank($date)) {
                DiscipleGradeHistorique::where('disciple_id', $disciple->id)->where('grade_id', $gradeId)->delete();
                continue;
            }

            DiscipleGradeHistorique::updateOrCreate(
                ['disciple_id' => $disciple->id, 'grade_id' => $gradeId],
                ['date_obtention' => $date]
            );
        }

        // Journal : grade par grade, ancienne → nouvelle date.
        $after = $disciple->gradeHistoriques()->pluck('date_obtention', 'grade_id')->map(fn ($d) => $d?->format('Y-m-d'));
        $names = $sequence->pluck('nom_grade', 'id');
        $changes = $names->keys()->map(function ($id) use ($before, $after, $names) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;

            return $old === $new ? null : $names[$id] . ' : ' . ($old ? date('d/m/Y', strtotime($old)) : '—') . ' → ' . ($new ? date('d/m/Y', strtotime($new)) : '—');
        })->filter();
        // Ouverture par une rectification acceptée : elle se referme une fois les dates enregistrées.
        $oneTime = GradeGovernance::isLocked($disciple) && !GradeGovernance::canEditLockedDates($request->user())
            ? GradeGovernance::datesUnlock($disciple) : null;
        $oneTime?->update(['used_at' => now()]);

        if ($changes->isNotEmpty()) {
            GradeGovernance::log($disciple, $disciple->grade_id, $disciple->grade_id, 'DATES', $request->user(), [
                'details' => mb_substr($changes->implode(' ; '), 0, 1000), 'request_id' => $oneTime?->id,
            ]);
        }

        // Refermée : retour à la liste des grades, la page des dates n'est plus accessible.
        return $oneTime
            ? redirect()->route('admin.disciples.grades.index')->with('success', __('messages.grade_governance.dates_done'))
            : redirect()->route('admin.disciples.grades.history', $disciple)->with('success', __('messages.disciple_grades.history_saved'));
    }

    public function attestation(Disciple $disciple)
    {
        $this->authorizeScope($disciple);
        abort_unless($disciple->grade_id, 404);

        $disciple->load('salle.maitre', 'salle.maitreUser.grade', 'grade');

        $pdf = Pdf::loadView('admin.disciples.grade_attestation_pdf', [
            'disciples' => collect([$disciple]),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('attestation-grade-' . $disciple->id . '.pdf');
    }

    public function attestationsSelection(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'disciple_ids' => ['required', 'array', 'min:1'],
            'disciple_ids.*' => ['integer', 'exists:disciples,id'],
        ], [
            'disciple_ids.required' => __('messages.disciple_grades.no_selection'),
        ]);

        $disciples = Disciple::visibleTo($user)
            ->whereIn('id', $validated['disciple_ids'])
            ->whereNotNull('grade_id')
            ->with('salle.maitre', 'salle.maitreUser.grade', 'grade')
            ->orderBy('prenom')->orderBy('nom')
            ->get();

        abort_if($disciples->isEmpty(), 404);

        $pdf = Pdf::loadView('admin.disciples.grade_attestation_pdf', [
            'disciples' => $disciples,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('attestations-grades-selection.pdf');
    }

    /**
     * Liste des candidats à la passation de grade — un document que le maître
     * peut produire seul (sans session « Passage de grade », qui suppose une
     * ligue/fédération active) : à imprimer, annoter le jour de l'examen
     * interne et conserver, indépendamment de toute validation externe.
     */
    public function candidatesList(Request $request)
    {
        $user = $request->user();
        $sequence = $this->gradeSequence($user);
        $nextGradeMap = $this->nextGradeMap($sequence);

        $validated = $request->validate([
            'disciple_ids' => ['required', 'array', 'min:1'],
            'disciple_ids.*' => ['integer', 'exists:disciples,id'],
        ], [
            'disciple_ids.required' => __('messages.disciple_grades.no_selection'),
        ]);

        $disciples = Disciple::active()
            ->visibleTo($user)
            ->whereIn('id', $validated['disciple_ids'])
            ->with(['grade', 'salle.ligue.federation'])
            ->orderBy('prenom')->orderBy('nom')
            ->get()
            ->sortBy(fn (Disciple $d) => $d->grade?->niveau ?? 0)->values() // par grade : 9e Keup → 1er Keup
            ->map(fn (Disciple $d) => (object) [
                'disciple' => $d,
                'nextGrade' => $sequence->firstWhere('id', $nextGradeMap[$d->grade_id ?? 0] ?? null),
            ]);

        abort_if($disciples->isEmpty(), 404);

        $salle = $disciples->first()->disciple->salle;
        $ligue = $salle?->ligue;
        $federation = $ligue?->federation;

        $pdf = Pdf::loadView('admin.disciples.grade_candidates_list_pdf', [
            'rows' => $disciples,
            'salle' => $salle,
            'ligue' => $ligue,
            'federation' => $federation,
            'official' => LicenceController::OFFICIAL,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('liste-candidats-passage-grade.pdf');
    }

    /**
     * Séquence ordonnée des grades visibles, du plus débutant au plus avancé.
     * `niveau` est un rang unique et croissant sur toute la progression d'une
     * fédération (KEUP puis DAN enchaînés sans se chevaucher — vérifié sur les
     * données réelles : 9e KEUP=1 ... 1er KEUP=9, 1er DAN=10, 2e DAN=11, ...),
     * donc un simple tri par niveau suffit, sans distinction de type_grade.
     */
    private function gradeSequence($user): Collection
    {
        return Grade::visibleTo($user)->orderBy('niveau')->get()->values();
    }

    /** [id_du_grade_actuel => id_du_grade_suivant] ; clé 0 = disciple sans grade → premier grade de la séquence. */
    private function nextGradeMap(Collection $sequence): array
    {
        $map = [0 => $sequence->first()?->id];

        foreach ($sequence as $index => $grade) {
            $map[$grade->id] = $sequence->get($index + 1)?->id;
        }

        return $map;
    }

    /** 403 si le disciple est hors du périmètre de l'utilisateur (même garde que DiscipleController). */
    private function authorizeScope(Disciple $disciple): void
    {
        abort_unless(
            Disciple::visibleTo(request()->user())->whereKey($disciple->getKey())->exists(),
            403,
            __('messages.out_of_scope')
        );
    }
}
