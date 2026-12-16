<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\AuthorizesScope;
use App\Http\Controllers\Controller;
use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\GradePassageCandidate;
use App\Models\GradePassageSession;
use App\Models\Ligue;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GradePassageSessionController extends Controller
{
    use AuthorizesScope;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('permission:PASSAGEGRADES_READ')->only(['index', 'soumission', 'examen', 'show', 'attestation', 'ficheNotation']);
        $this->middleware('permission:PASSAGEGRADES_MANAGE')->only(['configuration']);
        $this->middleware('permission:PASSAGEGRADES_MANAGE')->only(['create', 'store', 'addCandidate', 'addCandidatesBatch', 'edit', 'update', 'pay', 'evaluate', 'saveExamNotes', 'decideBatch', 'finalize', 'reopen', 'removeCandidate', 'destroy']);
    }

    public function index(): View|RedirectResponse
    {
        // Un maître ne voit que l'onglet Soumission (fidèle à showConfigTab/showExamTab).
        if ($this->isMaitre(request()->user())) {
            return redirect()->route('admin.grade-passages.soumission');
        }

        return view('admin.grade-passages.index', [
            'sessions' => GradePassageSession::visibleTo(request()->user())->withCount('candidats')->orderByDesc('date_session')->paginate(15),
            'page_title' => __('messages.grade_passages.title'),
        ]);
    }

    /**
     * Vue Configuration (copie fidèle de PassageGrades.jsx) :
     * création de session & annonce + grille tarifaire (DAN/KEUP).
     */
    public function configuration(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($this->isMaitre($user)) {
            return redirect()->route('admin.grade-passages.soumission');
        }

        $grades = Grade::visibleTo($user)->orderBy('type_grade')->orderBy('niveau')->get(['id', 'nom_grade', 'type_grade', 'ceinture', 'niveau']);

        return view('admin.grade-passages.configuration', array_merge($this->formData(), [
            'session' => new GradePassageSession([
                'date_session' => now()->toDateString(),
                'type_grade' => 'KEUP',
                'type_notation' => 'NOTE',
                'bareme' => 20,
                'frais_participation' => 0,
            ]),
            'tariffs' => \App\Models\GradePassageTariff::visibleTo($user)
                ->with(['grade:id,nom_grade'])
                ->orderBy('type_grade')->orderBy('tarif_label')->get(),
            'danGrades' => $grades->where('type_grade', 'DAN')->values(),
            // Ceintures KEUP distinctes (source des groupes tarifaires KEUP), fidèle à availableKeupBelts.
            'keupBelts' => $grades->where('type_grade', 'KEUP')
                ->pluck('ceinture')
                ->map(fn ($c) => trim((string) $c))
                ->filter()
                ->unique()
                ->values(),
            'page_title' => __('messages.grade_passages.tab_config'),
        ]));
    }

    /**
     * Vue Soumission (copie fidèle de PassageGrades.jsx) : sélecteur de session,
     * panier de candidats éligibles, liste des candidatures avec encaissement.
     */
    public function soumission(Request $request): View
    {
        $user = $request->user();

        $sessions = GradePassageSession::visibleTo($user)
            ->withCount(['candidats' => fn ($q) => $this->onlyOwnSalle($q, $user)])
            ->orderByDesc('date_session')
            ->get();

        $selectedId = $request->integer('session') ?: $sessions->first()?->id;
        $session = $selectedId
            ? GradePassageSession::visibleTo($user)->with(['candidats' => fn ($q) => $this->onlyOwnSalle($q, $user)])->find($selectedId)
            : null;

        $candidates = collect();
        $eligibles = collect();
        $grades = collect();
        $stats = ['candidatures' => 0, 'validees' => 0, 'evaluees' => 0, 'admis' => 0, 'attendus' => 0, 'paye' => 0, 'reste' => 0];

        if ($session) {
            $candidates = $this->byGrade($session->candidats);

            $existingIds = $candidates->where('candidate_type', 'DISCIPLE')->pluck('source_id')->filter()->all();
            $eligibles = Disciple::active()->visibleTo($user)
                ->with(['grade:id,nom_grade,niveau', 'salle:id,nom'])
                ->whereNotIn('id', $existingIds)
                ->orderBy('prenom')->orderBy('nom')
                ->get()
                ->sortBy(fn ($d) => $d->grade?->niveau ?? 0)->values(); // 9e Keup → 1er Keup

            $grades = Grade::visibleTo($user)
                ->where('type_grade', $session->type_grade)
                ->orderBy('niveau')
                ->get(['id', 'nom_grade', 'niveau', 'ceinture']);

            // Frais applicable par grade proposé depuis la grille tarifaire
            // (DAN → tarif par grade ; KEUP → tarif par ceinture), fidèle à Spring/React.
            $tariffs = \App\Models\GradePassageTariff::visibleTo($user)
                ->where('type_grade', $session->type_grade)
                ->where('active', true)
                ->get();

            $feeByGradeId = [];
            foreach ($grades as $g) {
                if ($session->type_grade === 'DAN') {
                    $t = $tariffs->firstWhere('grade_id', $g->id);
                } else {
                    $belt = trim((string) $g->ceinture);
                    $t = $tariffs->first(fn ($x) => trim((string) $x->ceinture_keys) === $belt && $belt !== '');
                }
                if ($t) {
                    $feeByGradeId[$g->id] = (float) $t->montant;
                }
            }

            $stats = [
                'candidatures' => $candidates->count(),
                'validees' => $candidates->where('statut', 'VALIDE')->count(),
                'evaluees' => $candidates->whereNotNull('resultat')->count(),
                'admis' => $candidates->where('resultat', 'ADMIS')->count(),
                'attendus' => (float) $candidates->sum('frais_participation'),
                'paye' => (float) $candidates->sum('montant_paye'),
                'reste' => (float) $candidates->sum(fn ($c) => max(0, (float) $c->frais_participation - (float) $c->montant_paye)),
            ];
        }

        return view('admin.grade-passages.soumission', [
            'sessions' => $sessions,
            'session' => $session,
            'candidates' => $candidates,
            'eligibles' => $eligibles,
            'grades' => $grades,
            'feeByGradeId' => $feeByGradeId ?? [],
            'stats' => $stats,
            // Fiche de notation du maître : ses candidats, ou les disciples qu'il coche.
            'ficheDisciples' => $this->isMaitre($user) ? $this->disciplesForFiche($user) : null,
            'ficheCandidates' => $candidates->where('salle_id', $user->salle_id)->count(),
            'page_title' => __('messages.grade_passages.tab_submission'),
        ]);
    }

    /**
     * Vue Examen (copie fidèle de PassageGrades.jsx) : grille de notation
     * (Forme, Mouvement de base, Poomsae, Attaque-défense, Combat) + moyenne + finalisation.
     */
    public function examen(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($this->isMaitre($user)) {
            return redirect()->route('admin.grade-passages.soumission');
        }

        $sessions = GradePassageSession::visibleTo($user)
            ->withCount('candidats')
            ->orderByDesc('date_session')
            ->get();

        $selectedId = $request->integer('session') ?: $sessions->first()?->id;
        $session = $selectedId
            ? GradePassageSession::visibleTo($user)->with('candidats')->find($selectedId)
            : null;

        $candidates = collect();
        $completion = ['total' => 0, 'evaluated' => 0, 'complete' => false];

        if ($session) {
            // On note les candidats dont le paiement est complet (fidèle au flux React).
            // Seules les candidatures validées (frais soldés) passent l'examen.
            $pending = $session->candidats->where('statut', '!=', 'VALIDE')->count();
            $valides = $session->candidats->where('statut', 'VALIDE');
            $salles = $this->sallesOf($valides);
            [$candidates, $arrangement] = $this->arrange($valides, $request);

            $total = $candidates->count();
            // Évalué : noté, ou admis / ajourné directement (sans notes).
            $evaluated = $candidates->filter(fn ($c) => $c->resultat || $c->moyenne_generale !== null)->count();
            $completion = [
                'total' => $total,
                'evaluated' => $evaluated,
                'complete' => $total > 0 && $evaluated === $total,
            ];
        }

        return view('admin.grade-passages.examen', [
            'sessions' => $sessions,
            'session' => $session,
            'candidates' => $candidates,
            'completion' => $completion,
            'pending' => $pending ?? 0,
            'salles' => $salles ?? collect(),
            'arrangement' => $arrangement ?? $this->arrangement($request),
            'page_title' => __('messages.grade_passages.tab_exam'),
        ]);
    }

    /** Enregistre les 5 notes d'un candidat, calcule la moyenne et le résultat (auto-save AJAX). */
    public function saveExamNotes(Request $request, GradePassageSession $grade_passage, GradePassageCandidate $candidate): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->assertNotFinalised($grade_passage);
        $this->guardCandidate($grade_passage, $candidate);
        $this->assertValidated($candidate);

        $bareme = (int) ($grade_passage->bareme ?: 20);

        $validated = $request->validate([
            'note_forme' => ['nullable', 'numeric', 'min:0', "max:{$bareme}"],
            'note_mouvement_base' => ['nullable', 'numeric', 'min:0', "max:{$bareme}"],
            'note_poomsea' => ['nullable', 'numeric', 'min:0', "max:{$bareme}"],
            'note_attaque_defense' => ['nullable', 'numeric', 'min:0', "max:{$bareme}"],
            'note_combat' => ['nullable', 'numeric', 'min:0', "max:{$bareme}"],
        ]);

        $notes = [
            (float) ($validated['note_forme'] ?? 0),
            (float) ($validated['note_mouvement_base'] ?? 0),
            (float) ($validated['note_poomsea'] ?? 0),
            (float) ($validated['note_attaque_defense'] ?? 0),
            (float) ($validated['note_combat'] ?? 0),
        ];
        $moyenne = round(array_sum($notes) / count($notes), 2);
        $admis = $moyenne >= ($bareme / 2);

        $candidate->update($validated + [
            'moyenne_generale' => $moyenne,
            'note_globale' => $moyenne,
            'resultat' => $admis ? 'ADMIS' : 'AJOURNE',
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'moyenne' => $moyenne,
                'resultat' => $admis ? 'ADMIS' : 'AJOURNE',
                'statut' => $candidate->statut,
            ]);
        }

        return back()->with('success', __('messages.grade_passages.notes_saved'));
    }

    /** Ajout groupé de candidatures depuis le panier de la vue Soumission. */
    public function addCandidatesBatch(Request $request, GradePassageSession $grade_passage): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);

        $validated = $request->validate([
            'candidates' => ['required', 'array', 'min:1'],
            'candidates.*.disciple_id' => ['required', 'exists:disciples,id'],
            'candidates.*.proposed_grade_id' => ['required', 'exists:grades,id'],
            'candidates.*.frais_participation' => ['nullable', 'numeric', 'min:0'],
        ]);

        $added = 0;
        foreach ($validated['candidates'] as $row) {
            $disciple = Disciple::visibleTo($request->user())->with(['grade', 'salle'])->find($row['disciple_id']);
            if (!$disciple) {
                continue;
            }
            if ($grade_passage->candidats()->where('candidate_type', 'DISCIPLE')->where('source_id', $disciple->id)->exists()) {
                continue;
            }
            $proposed = Grade::find($row['proposed_grade_id']);
            $grade_passage->candidats()->create([
                'candidate_type' => 'DISCIPLE',
                'source_id' => $disciple->id,
                'nom' => $disciple->nom,
                'prenom' => $disciple->prenom,
                'sexe' => $disciple->sexe,
                'salle_id' => $disciple->salle?->id,
                'salle_nom' => $disciple->salle?->nom,
                'current_grade_id' => $disciple->grade?->id,
                'current_grade_nom' => $disciple->grade?->nom_grade,
                'proposed_grade_id' => $proposed?->id,
                'proposed_grade_nom' => $proposed?->nom_grade,
                'frais_participation' => $row['frais_participation'] ?? $grade_passage->frais_participation,
                'montant_paye' => 0,
                'statut_paiement' => 'IMPAYE',
                'statut' => 'EN_ATTENTE',
            ])->recomputePayment();
            $added++;
        }

        return back()->with('success', __('messages.grade_passages.candidates_added', ['count' => $added]));
    }

    public function create(): View
    {
        return view('admin.grade-passages.create', array_merge($this->formData(), [
            'session' => new GradePassageSession(['date_session' => now()->toDateString(), 'type_grade' => 'KEUP', 'type_notation' => 'NOTE', 'frais_participation' => 0]),
            'page_title' => __('messages.grade_passages.add'),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);
        $userFederation = $request->user()->scopeContext()['federation_id'];
        if ($userFederation) {
            $data['federation_id'] = $userFederation;
        }

        $session = GradePassageSession::create($data + ['created_by_user_id' => auth()->id()]);

        return redirect()->route('admin.grade-passages.show', $session)
            ->with('success', __('messages.grade_passages.created'));
    }

    public function show(GradePassageSession $grade_passage): View
    {
        abort_unless(
            GradePassageSession::visibleTo(request()->user())->whereKey($grade_passage->getKey())->exists(),
            403
        );

        $grade_passage->load(['candidats' => fn ($q) => $this->onlyOwnSalle($q, request()->user())]);
        $grade_passage->setRelation('candidats', $this->byGrade($grade_passage->candidats));

        return view('admin.grade-passages.show', [
            'session' => $grade_passage,
            'disciples' => Disciple::active()->visibleTo(request()->user())->with('grade:id,nom_grade,niveau')->orderBy('nom')->get(),
            'grades' => Grade::visibleTo(request()->user())->where('type_grade', $grade_passage->type_grade)->orderBy('niveau')->get(['id', 'nom_grade', 'niveau']),
            'page_title' => __('messages.grade_passages.session') . ' — ' . $grade_passage->date_session?->format('d/m/Y'),
        ]);
    }

    public function edit(GradePassageSession $grade_passage): View
    {
        $this->guardScope($grade_passage);

        return view('admin.grade-passages.edit', array_merge($this->formData(), [
            'session' => $grade_passage,
            'page_title' => __('messages.grade_passages.edit'),
        ]));
    }

    public function update(Request $request, GradePassageSession $grade_passage): RedirectResponse
    {
        $this->guardScope($grade_passage);
        $grade_passage->update($this->validateData($request));

        return redirect()->route('admin.grade-passages.show', $grade_passage)
            ->with('success', __('messages.grade_passages.updated'));
    }

    public function destroy(GradePassageSession $grade_passage): RedirectResponse
    {
        $this->guardScope($grade_passage);
        $grade_passage->delete();

        return redirect()->route('admin.grade-passages.index')
            ->with('success', __('messages.grade_passages.deleted'));
    }

    public function addCandidate(Request $request, GradePassageSession $grade_passage): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);

        $validated = $request->validate([
            'disciple_id' => ['required', 'exists:disciples,id'],
            'proposed_grade_id' => ['required', 'exists:grades,id'],
            'frais_participation' => ['nullable', 'numeric', 'min:0'],
        ]);

        $disciple = Disciple::visibleTo($request->user())->with(['grade', 'salle'])->findOrFail($validated['disciple_id']);
        $proposed = Grade::find($validated['proposed_grade_id']);

        if ($grade_passage->candidats()->where('candidate_type', 'DISCIPLE')->where('source_id', $disciple->id)->exists()) {
            return back()->with('warning', __('messages.grade_passages.candidate_exists'));
        }

        $grade_passage->candidats()->create([
            'candidate_type' => 'DISCIPLE',
            'source_id' => $disciple->id,
            'nom' => $disciple->nom,
            'prenom' => $disciple->prenom,
            'sexe' => $disciple->sexe,
            'salle_id' => $disciple->salle?->id,
            'salle_nom' => $disciple->salle?->nom,
            'current_grade_id' => $disciple->grade?->id,
            'current_grade_nom' => $disciple->grade?->nom_grade,
            'proposed_grade_id' => $proposed?->id,
            'proposed_grade_nom' => $proposed?->nom_grade,
            'frais_participation' => $validated['frais_participation'] ?? $grade_passage->frais_participation,
            'montant_paye' => 0,
            'statut_paiement' => 'IMPAYE',
            'statut' => 'EN_ATTENTE',
        ])->recomputePayment();

        return back()->with('success', __('messages.grade_passages.candidate_added'));
    }

    public function removeCandidate(GradePassageSession $grade_passage, GradePassageCandidate $candidate): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);
        $this->guardCandidate($grade_passage, $candidate);
        $candidate->delete();

        return back()->with('success', __('messages.grade_passages.candidate_removed'));
    }

    public function pay(Request $request, GradePassageSession $grade_passage, GradePassageCandidate $candidate): RedirectResponse
    {
        $this->guardScope($grade_passage);
        $this->guardCandidate($grade_passage, $candidate);
        $validated = $request->validate([
            'montant' => ['required', 'numeric', 'min:0.01'],
            'mode_paiement' => ['required', 'string', 'max:40'],
            'reference_paiement' => ['nullable', 'string', 'max:120'],
            'date_paiement' => ['required', 'date'],
        ]);

        $validated['created_by_user_id'] = auth()->id();
        $candidate->paiements()->create($validated);
        $candidate->recomputePayment();

        return back()->with('success', __('messages.cotisations.payment_recorded'));
    }

    public function evaluate(Request $request, GradePassageSession $grade_passage, GradePassageCandidate $candidate): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);
        $this->guardCandidate($grade_passage, $candidate);
        $this->assertValidated($candidate);

        $validated = $request->validate([
            'note_globale' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'resultat' => ['required', Rule::in(['ADMIS', 'AJOURNE'])],
        ]);

        $candidate->update([
            'note_globale' => $validated['note_globale'] ?? null,
            'resultat' => $validated['resultat'],
        ]);

        return back()->with('success', __('messages.grade_passages.evaluated'));
    }

    /**
     * Décision groupée : les candidats cochés (candidatures validées) sont admis — ou ajournés —
     * sans saisir de notes ; les notes déjà saisies sont gardées.
     */
    public function decideBatch(Request $request, GradePassageSession $grade_passage): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);
        $data = $request->validate([
            'candidate_ids' => ['required', 'array', 'min:1'],
            'candidate_ids.*' => ['integer'],
            'resultat' => ['required', Rule::in(['ADMIS', 'AJOURNE'])],
        ], ['candidate_ids.required' => __('messages.grade_passages.batch_none')]);

        $selected = $this->onlyOwnSalle($grade_passage->candidats()->whereIn('id', $data['candidate_ids']), $request->user())->get();
        [$valid, $notValid] = $selected->partition(fn (GradePassageCandidate $c) => $c->statut === 'VALIDE');
        $valid->each->update(['resultat' => $data['resultat']]);

        $message = __($data['resultat'] === 'ADMIS' ? 'messages.grade_passages.batch_admitted' : 'messages.grade_passages.batch_failed', ['count' => $valid->count()]);
        $redirect = back()->with('success', $message);

        return $notValid->isEmpty() ? $redirect
            : $redirect->with('warning', __('messages.grade_passages.batch_skipped', ['count' => $notValid->count()]));
    }

    /**
     * Clôture : les disciples admis passent au grade visé (date de la session, inscrite dans
     * l'historique des grades et donc sur la carte de licence). Jamais de rétrogradation.
     */
    public function finalize(GradePassageSession $grade_passage): RedirectResponse
    {
        $this->assertNotFinalised($grade_passage);

        $promoted = DB::transaction(function () use ($grade_passage) {
            $count = 0;
            $admis = $grade_passage->candidats()->where('resultat', 'ADMIS')->where('candidate_type', 'DISCIPLE')
                ->whereNotNull('source_id')->whereNotNull('proposed_grade_id')->get();
            $levels = Grade::whereIn('id', $admis->pluck('proposed_grade_id'))->pluck('niveau', 'id');

            foreach ($admis as $candidate) {
                $disciple = Disciple::with('grade:id,niveau')->find($candidate->source_id);
                $target = $levels[$candidate->proposed_grade_id] ?? null;
                if (!$disciple || $target === null) {
                    continue;
                }
                $key = ['disciple_id' => $disciple->id, 'grade_id' => $candidate->proposed_grade_id];
                // Session sur deux jours : la date du jour où ce grade a été passé.
                $date = ($grade_passage->dateFor($candidate->proposed_grade_id) ?? now())->toDateString();
                if (!$disciple->grade || $disciple->grade->niveau < $target) {
                    $from = $disciple->grade_id;
                    $disciple->update(['grade_id' => $candidate->proposed_grade_id, 'date_obtention_grade' => $date]);
                    DiscipleGradeHistorique::updateOrCreate($key, ['date_obtention' => $date]);
                    \App\Support\GradeGovernance::log($disciple, $from, $candidate->proposed_grade_id, 'PASSATION', request()->user(), [
                        'session_id' => $grade_passage->id,
                        'details' => trim(($grade_passage->lieu ?? '') . ' ' . \Illuminate\Support\Carbon::parse($date)->format('d/m/Y')),
                    ]);
                    $count++;
                    continue;
                }
                // Déjà à ce grade (ou au-delà, mis à jour à la main) : pas de rétrogradation, mais la
                // date de ce grade est celle de la session (pas celle de la mise à jour manuelle).
                DiscipleGradeHistorique::updateOrCreate($key, ['date_obtention' => $date]);
                if ((int) $disciple->grade_id === (int) $candidate->proposed_grade_id) {
                    $disciple->update(['date_obtention_grade' => $date]);
                }
            }
            $grade_passage->update(['finalisee' => true]);

            return $count;
        });

        return back()->with('success', __('messages.grade_passages.finalized') . ' ' . __('messages.grade_passages.promoted', ['count' => $promoted]));
    }

    /**
     * Rouvre une session finalisée (par exemple clôturée avant de faire passer les candidats) :
     * on complète les résultats puis on finalise de nouveau, ce qui applique les grades.
     */
    public function reopen(GradePassageSession $grade_passage): RedirectResponse
    {
        $this->guardScope($grade_passage);
        $grade_passage->update(['finalisee' => false]);

        return redirect()->route('admin.grade-passages.examen', ['session' => $grade_passage->id])
            ->with('success', __('messages.grade_passages.reopened'));
    }

    public function attestation(GradePassageSession $grade_passage, GradePassageCandidate $candidate)
    {
        $this->guardScope($grade_passage);
        $this->guardCandidate($grade_passage, $candidate);
        abort_unless($candidate->resultat === 'ADMIS', 404);

        $pdf = Pdf::loadView('admin.grade-passages.attestation_pdf', [
            'session' => $grade_passage,
            'candidate' => $candidate,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('attestation-' . $candidate->id . '.pdf');
    }

    /**
     * Fiche de notation à remplir au stylo pendant l'examen : vierge, ou avec les candidats
     * d'une session (?session=…). Mêmes critères que la grille Examen, notés sur le barème.
     * Un maître n'a que les candidats de sa salle, ou ses disciples cochés (?disciples[]=…),
     * avec le grade suivant proposé comme grade visé.
     */
    public function ficheNotation(Request $request)
    {
        $user = $request->user();
        $session = $request->integer('session')
            ? GradePassageSession::visibleTo($user)->with('candidats')->findOrFail($request->integer('session'))
            : null;
        $candidates = $session ? $session->candidats : collect();
        $salle = $this->isMaitre($user) ? $user->salle : null;
        if ($this->isMaitre($user)) {
            $candidates = $candidates->filter(fn ($c) => $salle && (int) $c->salle_id === $salle->id)->values();
        } else {
            $candidates = $candidates->where('statut', 'VALIDE')->values();
        }
        // Même filtre par salle et même ordre de passage que l'écran Examen.
        [$candidates, $arrangement] = $this->arrange($candidates, $request);
        if (!$salle && $arrangement['salle'] !== '') {
            $salle = (object) ['nom' => $candidates->first()?->salle_nom ?: __('messages.grade_passages.order_no_salle')];
        }
        if ($request->has('disciples')) {
            $ids = array_map('intval', (array) $request->query('disciples'));
            $candidates = $this->disciplesForFiche($user)->whereIn('id', $ids)->values();
        }
        $perPage = 14;
        $rows = max($perPage, (int) ceil(($candidates->count() + 3) / $perPage) * $perPage); // quelques lignes libres en plus
        $ligue = ($session?->ligue_id ? \App\Models\Ligue::find($session->ligue_id) : null) ?? $user->ligue ?? $user->salle?->ligue;
        $federation = ($session?->federation_id ? \App\Models\Federation::find($session->federation_id) : null) ?? $ligue?->federation ?? $user->federation;

        $pdf = Pdf::loadView('admin.grade-passages.fiche_notation_pdf', [
            'session' => $session,
            'candidates' => $candidates,
            'salle' => $salle,
            'pages' => intdiv($rows, $perPage),
            'perPage' => $perPage,
            'bareme' => (int) ($session?->bareme ?: 20),
            'ligue' => $ligue,
            'federation' => $federation,
            'grouped' => $arrangement['ordre'] === 'mix',
        ])->setPaper('a4', 'landscape');

        return $pdf->stream($session ? 'fiche-notation-' . $session->date_session?->format('Y-m-d') . '.pdf' : 'fiche-notation-vierge.pdf');
    }

    /** Disciples actifs du périmètre, avec le grade actuel et le grade suivant (même forme qu'un candidat). */
    private function disciplesForFiche($user): \Illuminate\Support\Collection
    {
        $grades = Grade::visibleTo($user)->orderBy('niveau')->get(['id', 'nom_grade', 'niveau', 'federation_id']);

        return Disciple::active()->visibleTo($user)->with(['grade', 'salle:id,nom'])
            ->orderBy('prenom')->orderBy('nom')->get()
            ->sortBy(fn ($d) => $d->grade?->niveau ?? 0)->values() // 9e Keup → 1er Keup
            ->map(fn (Disciple $d) => (object) [
                'id' => $d->id,
                'prenom' => $d->prenom,
                'nom' => $d->nom,
                'salle_nom' => $d->salle?->nom,
                'current_grade_nom' => $d->grade?->nom_grade,
                // Sans grade connu, le grade visé reste à écrire.
                'proposed_grade_nom' => $d->grade
                    ? $grades->first(fn ($g) => $g->federation_id === $d->grade->federation_id && $g->niveau > $d->grade->niveau)?->nom_grade
                    : null,
            ]);
    }

    /** Vrai si l'utilisateur est un maître (ne voit que l'onglet Soumission). */
    /**
     * Une session réunit les candidats de toutes les salles de la ligue : un maître ne voit
     * (et ne manipule) que ceux de sa salle.
     */
    private function onlyOwnSalle($query, $user)
    {
        return $this->isMaitre($user) ? $query->where('salle_id', $user->salle_id ?? 0) : $query;
    }

    /** Notes et résultat : seulement pour une candidature validée (frais de passage soldés). */
    private function assertValidated(GradePassageCandidate $candidate): void
    {
        abort_unless($candidate->statut === 'VALIDE', 422, __('messages.grade_passages.not_validated'));
    }

    private function guardCandidate(GradePassageSession $session, GradePassageCandidate $candidate): void
    {
        abort_unless((int) $candidate->session_id === (int) $session->id, 404);
        $user = request()->user();
        abort_if($this->isMaitre($user) && (int) $candidate->salle_id !== (int) $user->salle_id, 403, __('messages.out_of_scope'));
    }

    /**
     * Candidats rangés par grade visé, du 9e Keup au 1er Keup (puis les DAN : « niveau »
     * croît sur toute la progression), puis par salle (feuilles d'examen) et par nom.
     */
    private function byGrade($candidates, bool $bySalle = false)
    {
        $level = $this->levelOf($candidates);

        return $candidates->sortBy(fn ($c) => [
            $level($c),
            $bySalle ? mb_strtolower((string) $c->salle_nom) : '',
            mb_strtolower((string) $c->prenom),
            mb_strtolower((string) $c->nom),
        ])->values();
    }

    /** Niveau du grade visé ; à défaut, celui qui suit le grade actuel ; sans grade : 0 (vers le 9e Keup). */
    private function levelOf($candidates): \Closure
    {
        $levels = Grade::whereIn('id', $candidates->pluck('proposed_grade_id')->merge($candidates->pluck('current_grade_id'))->filter()->unique())
            ->pluck('niveau', 'id');

        return fn ($c) => $levels[$c->proposed_grade_id] ?? (isset($levels[$c->current_grade_id]) ? $levels[$c->current_grade_id] + 1 : 0);
    }

    /** Choix de l'écran Examen : ?salle= (id, 0 = sans salle), ?ordre=grade|salle|mix, ?par= (taille des groupes). */
    private function arrangement(Request $request): array
    {
        $ordre = in_array($request->query('ordre'), ['grade', 'salle', 'mix'], true) ? $request->query('ordre') : 'grade';

        return [
            'salle' => (string) $request->query('salle', ''),
            'ordre' => $ordre,
            'par' => max(1, min(50, $request->integer('par') ?: 3)),
        ];
    }

    /** Salles présentes parmi les candidats : [id (0 = sans salle) => nom]. */
    private function sallesOf($candidates)
    {
        return $candidates->mapWithKeys(fn ($c) => [(int) $c->salle_id => $c->salle_nom ?: __('messages.grade_passages.order_no_salle')])
            ->sort();
    }

    /**
     * Filtre par salle et ordre de passage. Le grade passe toujours en premier : tous les
     * candidats au 9e Keup, puis au 8e… ; à l'intérieur de chaque grade :
     *   grade : par salle puis par nom (ordre par défaut) ;
     *   salle : salle par salle ;
     *   mix   : les salles alternent par groupes de « par » candidats (3 de la salle A,
     *           3 de la salle B…, puis les 3 suivants de A…) ; les groupes sont numérotés.
     * Chaque candidat reçoit passage_label (titre de sa section à l'écran) et, en mode mixé,
     * passage_group (numéro du groupe, aussi sur la fiche imprimée).
     */
    private function arrange($candidates, Request $request): array
    {
        $opts = $this->arrangement($request);
        if ($opts['salle'] !== '') {
            $candidates = $candidates->filter(fn ($c) => (string) (int) $c->salle_id === $opts['salle']);
        }
        $level = $this->levelOf($candidates);
        $noSalle = __('messages.grade_passages.order_no_salle');
        $gradeName = fn ($c) => $c->proposed_grade_nom ?: '—';

        $ordered = collect();
        $group = 0;
        // groupBy garde l'ordre d'apparition : les blocs de grade restent du 9e au 1er Keup.
        foreach ($this->byGrade($candidates, true)->groupBy($level) as $block) {
            if ($opts['ordre'] === 'grade') {
                $block->each(function ($c) use ($gradeName, $ordered) {
                    $c->passage_label = $gradeName($c);
                    $ordered->push($c);
                });
                continue;
            }

            $bySalle = $block->groupBy(fn ($c) => mb_strtolower((string) $c->salle_nom))->sortKeys()->values();
            if ($opts['ordre'] === 'salle') {
                $bySalle->flatten(1)->each(function ($c) use ($gradeName, $noSalle, $ordered) {
                    $c->passage_label = $gradeName($c) . ' — ' . ($c->salle_nom ?: $noSalle);
                    $ordered->push($c);
                });
                continue;
            }

            $chunks = $bySalle->map(fn ($list) => $list->chunk($opts['par'])->values());
            $rounds = $chunks->max(fn ($c) => $c->count()) ?? 0;
            for ($round = 0; $round < $rounds; $round++) {
                foreach ($chunks as $salleChunks) {
                    if ($chunk = $salleChunks->get($round)) {
                        $group++;
                        $chunk->each(function ($c) use ($group, $gradeName, $noSalle, $ordered) {
                            $c->passage_group = $group;
                            $c->passage_label = __('messages.grade_passages.order_group', [
                                'n' => $group, 'grade' => $gradeName($c), 'salle' => $c->salle_nom ?: $noSalle,
                            ]);
                            $ordered->push($c);
                        });
                    }
                }
            }
        }

        return [$ordered, $opts];
    }

    private function isMaitre($user): bool
    {
        return ($user->role->value ?? $user->role) === 'maitre';
    }

    private function assertNotFinalised(GradePassageSession $session): void
    {
        $this->guardScope($session);
        abort_if($session->finalisee, 422, __('messages.grade_passages.finalized_locked'));
    }

    private function formData(): array
    {
        return [
            'federations' => Federation::visibleTo(request()->user())->orderBy('nom')->get(['id', 'nom']),
            'ligues' => Ligue::visibleTo(request()->user())->orderBy('nom')->get(['id', 'nom']),
            'jour2Grades' => Grade::visibleTo(request()->user())->orderBy('type_grade')->orderBy('niveau')->get(['id', 'nom_grade', 'type_grade', 'niveau']),
        ];
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'date_session' => ['required', 'date'],
            'date_session_2' => ['nullable', 'date', 'after:date_session', 'required_with:jour2_grade_id'],
            'jour2_grade_id' => ['nullable', 'integer', 'exists:grades,id', 'required_with:date_session_2'],
            'lieu' => ['required', 'string', 'max:180'],
            'type_grade' => ['required', Rule::in(['KEUP', 'DAN'])],
            'frais_participation' => ['nullable', 'numeric', 'min:0'],
            'type_notation' => ['required', Rule::in(['NOTE', 'ADMIS'])],
            'bareme' => ['nullable', Rule::in([20, 100])],
            'federation_id' => ['nullable', 'exists:federations,id'],
            'ligue_id' => ['nullable', 'exists:ligues,id'],
            'annonce' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
