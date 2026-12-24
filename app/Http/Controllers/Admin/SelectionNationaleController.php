<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Competition;
use App\Models\CompetitionAthlete;
use App\Models\Disciple;
use App\Models\Grade;
use App\Models\LicencePaiement;
use App\Models\LicenceTarif;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\SelectionAthlete;
use App\Models\SelectionDelegue;
use App\Models\SelectionNationale;
use App\Services\Competition\KnownAthletes;
use App\Services\Competition\Prospection;
use App\Support\Discipline;
use App\Support\SelectionFiche;
use App\Support\ImageCarte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sélection nationale : la ligue choisit les combattants qui la représenteront à la
 * compétition nationale de la fédération, d'après les combats de ses compétitions
 * (prospection) ou par ajout manuel, puis envoie sa liste. La fédération la consulte,
 * la renvoie pour correction ou inscrit les athlètes dans sa compétition nationale.
 */
class SelectionNationaleController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:ligue,federation');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $selections = SelectionNationale::visibleTo($user)
            ->with(['ligue', 'competition'])
            ->withCount([
                'athletes',
                'delegues',
                'athletes as titulaires_count' => fn ($q) => $q->where('statut', 'titulaire'),
            ])
            // La fédération ne voit que les listes envoyées par ses ligues.
            ->when($this->isFederation($user), fn ($q) => $q->where('statut', '!=', 'brouillon'))
            ->orderByDesc('created_at')
            ->get();

        return view('admin.selections.index', [
            'selections' => $selections,
            'canCreate' => $this->canCreate($user),
            'ligues' => $user->isSuperAdmin() ? Ligue::orderBy('nom')->get(['id', 'nom', 'federation_id']) : collect(),
            'nationales' => $this->nationalCompetitions($user->scopeContext()['federation_id'], $user),
            'page_title' => __('messages.selections.title'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canCreate($user), 403);
        $context = $user->scopeContext();
        $data = $this->validateInfos($request);

        $ligue = $context['ligue_id'] ? Ligue::find($context['ligue_id']) : null;
        if (! $ligue && $user->isSuperAdmin()) {
            $ligue = Ligue::find($request->validate(['ligue_id' => ['required', 'integer', 'exists:ligues,id']])['ligue_id']);
        }
        abort_unless($ligue, 403);
        $this->checkNational($data['competition_id'] ?? null, $ligue->federation_id);

        $selection = SelectionNationale::create($data + [
            'ligue_id' => $ligue->id,
            'federation_id' => $ligue->federation_id,
            'statut' => 'brouillon',
            'created_by_user_id' => $user->id,
        ]);

        ActivityLog::log(action: 'create', subject: 'SelectionNationale', subjectId: $selection->id, description: 'Sélection nationale « ' . $selection->titre . ' » — ' . $ligue->nom);

        return redirect()->route('admin.selections.show', $selection)->with('success', __('messages.selections.created'));
    }

    public function show(Request $request, SelectionNationale $selection): View
    {
        $user = $request->user();
        $this->guard($selection, $user);
        $candidates = $this->canEdit($selection, $user) ? $this->athleteCandidates($selection) : collect();
        $completed = $this->completeFromKnown($selection, $candidates);
        $selection->load(['ligue', 'competition', 'athletes.salle', 'athletes.grade', 'athletes.sourceCompetition',
            'athletes.disciple:id,photo,date_obtention_grade', 'athletes.user:id,avatar', 'athletes.ceintureNoire:id,photo_path,date_obtention_grade',
            'delegues.grade', 'delegues.disciple:id,photo', 'delegues.user:id,avatar']);
        $profile = Discipline::forFederation($selection->federation);

        return view('admin.selections.show', [
            'selection' => $selection,
            'groups' => $this->grouped($selection, $profile),
            'forms' => $profile['forms'],
            'delegation' => $this->delegation($selection),
            'canEdit' => $this->canEdit($selection, $user),
            'isFederation' => $this->isFederation($user) || $user->isSuperAdmin(),
            'isLigue' => $this->isLigueOf($selection, $user),
            'salles' => Salle::where('ligue_id', $selection->ligue_id)->where('nom', '!=', Salle::SANS_SALLE)->orderBy('nom')->get(['id', 'nom']),
            'grades' => Grade::where(fn ($q) => $q->whereNull('federation_id')->orWhere('federation_id', $selection->federation_id))
                ->orderBy('type_grade')->orderByDesc('niveau')->get(['id', 'nom_grade', 'type_grade', 'niveau']),
            'candidates' => $candidates->values(),
            'completed' => $completed,
            'cards' => $this->isLigueOf($selection, $user) ? $this->cardLinks($selection) : null,
            'licences' => $this->licencePayments($selection, $user),
            // Ordre de mission : la ligue le remplit (même après l'envoi de la sélection).
            'mission' => $this->isLigueOf($selection, $user) && ! $user->isReadOnly() ? $selection->ordreMission() : null,
            'people' => $this->canEdit($selection, $user) ? $this->delegationCandidates($selection)->values() : collect(),
            'presets' => $profile['presets'] ?? [],
            'nationales' => $this->nationalCompetitions($selection->federation_id, $user),
            'sources' => $this->sourceCompetitions($selection, $user),
            'page_title' => $selection->titre,
        ]);
    }

    public function update(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        $data = $this->validateInfos($request);
        $this->checkNational($data['competition_id'] ?? null, $selection->federation_id);
        $selection->update($data);

        return back()->with('success', __('messages.selections.updated'));
    }

    public function destroy(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        $titre = $selection->titre;
        $selection->delete();
        ActivityLog::log(action: 'delete', subject: 'SelectionNationale', subjectId: $selection->id, description: 'Sélection nationale supprimée : ' . $titre);

        return redirect()->route('admin.selections.index')->with('success', __('messages.selections.deleted'));
    }

    /** Prospection : classement des athlètes de chaque catégorie d'une compétition de la ligue. */
    public function prospection(Request $request, SelectionNationale $selection): View|RedirectResponse
    {
        $user = $request->user();
        $this->guardEdit($selection, $user);
        $sources = $this->sourceCompetitions($selection, $user);
        if ($sources->isEmpty()) {
            return redirect()->route('admin.selections.show', $selection)->with('error', __('messages.selections.no_source'));
        }
        $competition = $sources->firstWhere('id', $request->integer('competition_id')) ?? $sources->first();
        $selection->load('athletes');

        return view('admin.selections.prospection', [
            'selection' => $selection,
            'sources' => $sources,
            'competition' => $competition,
            'categories' => Prospection::for($competition),
            'taken' => $selection->athletes->pluck('source_athlete_id')->filter()->flip(),
            'takenPeople' => $selection->athletes->where('epreuve', 'combat')->map(fn ($a) => $a->personKey())->values()->all(),
            'page_title' => __('messages.selections.prospection'),
        ]);
    }

    /** Ajoute les athlètes cochés à la prospection, avec leur résultat et leur pesée. */
    public function addFromCombats(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $user = $request->user();
        $this->guardEdit($selection, $user);
        $data = $request->validate([
            'competition_id' => ['required', 'integer'],
            'athletes' => ['required', 'array', 'min:1'],
            'athletes.*' => ['integer'],
            'statut' => ['nullable', Rule::in(['titulaire', 'remplacant'])],
        ], ['athletes.required' => __('messages.selections.none_checked')]);

        $competition = $this->sourceCompetitions($selection, $user)->firstWhere('id', (int) $data['competition_id']);
        abort_unless($competition, 403);

        $rows = collect(Prospection::for($competition))->flatMap(fn ($c) => collect($c['rows'])->map(fn ($r) => $r + ['cat' => $c]))
            ->keyBy(fn ($r) => $r['athlete']->id);
        $existing = $selection->athletes()->where('epreuve', 'combat')->get();
        $added = 0;
        $skipped = 0;
        $year = $competition->referenceYear();

        foreach ($data['athletes'] as $id) {
            $row = $rows->get((int) $id);
            if (! $row) {
                continue;
            }
            $a = $row['athlete'];
            $birthYear = $a->date_naissance?->year ?? ($a->age ? $year - $a->age : null);
            if ($this->alreadyIn($existing, $a->disciple_id, $a->prenom, $a->nom, $birthYear)) {
                $skipped++;
                continue;
            }
            $disciple = $a->disciple_id ? Disciple::with('salle')->find($a->disciple_id) : null;
            $medal = __('messages.selections.result_' . $row['resultat']);
            $created = $selection->athletes()->create([
                'disciple_id' => $disciple?->id,
                'source' => 'combat',
                'epreuve' => 'combat',
                'source_competition_id' => $competition->id,
                'source_athlete_id' => $a->id,
                'resultat' => $row['resultat'],
                'victoires' => $row['victoires'],
                'resultat_libelle' => $medal . ' · ' . $row['cat']['label'] . ' · ' . $competition->nom,
                'prenom' => $a->prenom,
                'nom' => $a->nom,
                'sexe' => $a->sexe ?: ($disciple?->sexe ?? $row['cat']['sexe']),
                // Seul l'âge déclaré est connu : né « vers » le 1er janvier de cette année.
                'date_naissance' => $a->date_naissance ?? $disciple?->date_naissance ?? ($birthYear ? "{$birthYear}-01-01" : null),
                'poids' => $a->poids,
                'groupe' => $row['cat']['groupe'],
                'categorie' => $row['cat']['weight'],
                'salle_id' => $disciple?->salle && ! $disciple->salle->isSansSalle() ? $disciple->salle_id : null,
                'club' => $a->club ?: $disciple?->salle?->nom,
                'grade_id' => $disciple?->grade_id,
                'numero_licence' => $disciple?->nmle,
                'telephone' => $disciple?->telephone,
                'statut' => $data['statut'] ?? 'titulaire',
            ]);
            $existing->push($created);
            $added++;
        }

        ActivityLog::log(action: 'update', subject: 'SelectionNationale', subjectId: $selection->id, description: $added . ' athlète(s) retenu(s) par prospection — ' . $competition->nom);

        $message = trim(implode(' ', array_filter([
            $added ? __('messages.selections.added', ['count' => $added]) : null,
            $skipped ? __('messages.selections.already', ['count' => $skipped]) : null,
        ])));

        return redirect()->route('admin.selections.show', $selection)->with($added ? 'success' : 'error', $message ?: __('messages.selections.none_checked'));
    }

    /** Ajout manuel (éventuellement à partir d'un disciple de la ligue). */
    public function storeAthlete(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        $data = $this->validateAthlete($request, $selection);
        $year = isset($data['date_naissance']) ? (int) substr($data['date_naissance'], 0, 4) : null;
        if ($this->alreadyIn($this->sameEvent($selection->athletes(), $data)->get(), $data['disciple_id'] ?? null, $data['prenom'], $data['nom'], $year)) {
            throw ValidationException::withMessages(['nom' => __('messages.selections.duplicate', ['name' => $data['prenom'] . ' ' . mb_strtoupper($data['nom'])])]);
        }
        $athlete = $selection->athletes()->create($data + ['source' => 'manuel']);
        $this->saveFiche($request, $athlete);
        $warning = $this->teamWarning($selection, $athlete);

        return redirect()->route('admin.selections.show', [$selection, '#a' . $athlete->id])
            ->with('success', __('messages.selections.athlete_added', ['name' => $athlete->fullName()]))
            ->with('warning', $warning);
    }

    public function updateAthlete(Request $request, SelectionNationale $selection, SelectionAthlete $athlete): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        abort_unless($athlete->selection_id === $selection->id, 404);
        $data = $this->validateAthlete($request, $selection);
        $year = isset($data['date_naissance']) ? (int) substr($data['date_naissance'], 0, 4) : null;
        $others = $this->sameEvent($selection->athletes()->whereKeyNot($athlete->id), $data)->get();
        if ($this->alreadyIn($others, $data['disciple_id'] ?? $athlete->disciple_id, $data['prenom'], $data['nom'], $year)) {
            throw ValidationException::withMessages(['nom' => __('messages.selections.duplicate', ['name' => $data['prenom'] . ' ' . mb_strtoupper($data['nom'])])]);
        }
        $athlete->update($data);
        $this->saveFiche($request, $athlete);

        return redirect()->route('admin.selections.show', [$selection, '#a' . $athlete->id])
            ->with('success', __('messages.selections.athlete_updated', ['name' => $athlete->fullName()]));
    }

    public function destroyAthlete(Request $request, SelectionNationale $selection, SelectionAthlete $athlete): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        abort_unless($athlete->selection_id === $selection->id, 404);
        $name = $athlete->fullName();
        $athlete->delete();

        return back()->with('success', __('messages.selections.athlete_removed', ['name' => $name]));
    }

    /** Ajoute un membre de la délégation (chef de délégation, coach, arbitre…). */
    public function storeDelegue(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        $data = $this->validateDelegue($request, $selection);
        $delegue = $selection->delegues()->create($data);
        $this->saveFiche($request, $delegue);

        return redirect()->route('admin.selections.show', [$selection, '#delegation'])
            ->with('success', __('messages.selections.delegue_added', ['name' => $delegue->fullName()]));
    }

    public function updateDelegue(Request $request, SelectionNationale $selection, SelectionDelegue $delegue): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        abort_unless($delegue->selection_id === $selection->id, 404);
        $delegue->update($this->validateDelegue($request, $selection));
        $this->saveFiche($request, $delegue);

        return redirect()->route('admin.selections.show', [$selection, '#delegation'])
            ->with('success', __('messages.selections.delegue_updated', ['name' => $delegue->fullName()]));
    }

    public function destroyDelegue(Request $request, SelectionNationale $selection, SelectionDelegue $delegue): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        abort_unless($delegue->selection_id === $selection->id, 404);
        $name = $delegue->fullName();
        $delegue->delete();

        return redirect()->route('admin.selections.show', [$selection, '#delegation'])
            ->with('success', __('messages.selections.delegue_removed', ['name' => $name]));
    }

    /** La ligue envoie sa liste à la fédération (plus modifiable ensuite, sauf renvoi). */
    public function send(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $this->guardEdit($selection, $request->user());
        if (! $selection->athletes()->exists()) {
            return back()->with('error', __('messages.selections.empty'));
        }
        $selection->update(['statut' => 'envoyee', 'envoyee_at' => now()]);
        ActivityLog::log(action: 'update', subject: 'SelectionNationale', subjectId: $selection->id, description: 'Sélection nationale envoyée à la fédération : ' . $selection->titre);

        return back()->with('success', __('messages.selections.sent'));
    }

    /** Remise en brouillon : la ligue la reprend, ou la fédération la renvoie pour correction. */
    public function reopen(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $user = $request->user();
        $this->guard($selection, $user);
        abort_unless($selection->statut === 'envoyee' && ! $user->isReadOnly(), 403);
        $selection->update(['statut' => 'brouillon', 'envoyee_at' => null]);
        ActivityLog::log(action: 'update', subject: 'SelectionNationale', subjectId: $selection->id, description: 'Sélection nationale remise en brouillon : ' . $selection->titre);

        return back()->with('success', __('messages.selections.reopened'));
    }

    /**
     * La fédération inscrit les athlètes dans sa compétition nationale : chacun y arrive avec
     * sa ligue comme club et son groupe d'âge, prêt pour la pesée et le tirage.
     */
    public function register(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $user = $request->user();
        $this->guard($selection, $user);
        abort_unless(($this->isFederation($user) || $user->isSuperAdmin()) && $selection->statut === 'envoyee', 403);
        $data = $request->validate([
            'competition_id' => ['required', 'integer'],
            'remplacants' => ['nullable', 'boolean'],
        ]);
        $competition = $this->nationalCompetitions($selection->federation_id, $user)->firstWhere('id', (int) $data['competition_id']);
        if (! $competition) {
            throw ValidationException::withMessages(['competition_id' => __('messages.selections.national_invalid')]);
        }

        $competition->load('categories');
        $groups = CompetitionController::groups($competition);
        $club = $selection->ligue->nom;
        $added = 0;
        $already = 0;

        DB::transaction(function () use ($selection, $competition, $groups, $club, $data, &$added, &$already) {
            $year = $competition->referenceYear();
            $current = $competition->allAthletes()->get()->map(fn ($a) => [
                'key' => KnownAthletes::nameKey($a->prenom, $a->nom),
                'year' => $a->date_naissance?->year ?? ($a->age ? $year - $a->age : null),
                'disciple' => $a->disciple_id,
            ]);
            // Combattants seulement : le module de compétition tient les tableaux de combat.
            $athletes = $selection->athletes()->where('epreuve', 'combat')
                ->when(empty($data['remplacants']), fn ($q) => $q->where('statut', 'titulaire'))->get();
            foreach ($athletes as $a) {
                $person = $a->personKey();
                if ($current->contains(fn ($c) => ($a->disciple_id && $c['disciple'] === $a->disciple_id) || KnownAthletes::samePerson($c, $person))) {
                    $already++;
                    continue;
                }
                $key = $a->groupe ? $a->groupe . '|' . ($a->sexe ?? '') : null;
                CompetitionAthlete::create([
                    'competition_id' => $competition->id,
                    'disciple_id' => $a->disciple_id,
                    'prenom' => $a->prenom,
                    'nom' => $a->nom,
                    'sexe' => in_array($a->sexe, ['M', 'F'], true) ? $a->sexe : null,
                    'date_naissance' => $a->date_naissance,
                    'club' => $club,
                    'groupe' => $key && isset($groups[$key]) ? $key : null,
                ]);
                $current->push($person + ['disciple' => $a->disciple_id]);
                $added++;
            }
            $selection->update(['statut' => 'inscrite', 'inscrite_at' => now(), 'competition_id' => $competition->id]);
        });

        ActivityLog::log(action: 'update', subject: 'SelectionNationale', subjectId: $selection->id, description: $added . ' athlète(s) de ' . $club . ' inscrit(s) à ' . $competition->nom);

        return back()->with('success', trim(__('messages.selections.registered', ['count' => $added, 'competition' => $competition->nom])
            . ($already ? ' ' . __('messages.selections.registered_already', ['count' => $already]) : '')));
    }

    /** Liste officielle des sélectionnés (PDF), signée par le président de la ligue. */
    public function pdf(Request $request, SelectionNationale $selection)
    {
        $this->guard($selection, $request->user());
        $selection->load(['ligue.federation', 'competition', 'athletes.salle', 'athletes.grade', 'delegues.grade']);
        $profile = Discipline::forFederation($selection->federation);

        // Par défaut, la liste à imprimer ; « ?version=federation » : le document complet envoyé à la fédération.
        $full = $request->query('version') === 'federation';
        $pdf = Pdf::loadView('admin.selections.pdf', [
            'full' => $full,
            'selection' => $selection,
            'groups' => $this->grouped($selection, $profile),
            'forms' => $profile['forms'],
            'delegation' => $this->delegation($selection),
            'official' => LicenceController::OFFICIAL,
            'signature' => ImageCarte::fromPath($selection->ligue->signature_president, ImageCarte::SIGNATURE),
            'cachet' => ImageCarte::fromPath($selection->ligue->cachet, ImageCarte::SIGNATURE),
            'president' => $selection->ligue->presidentName(),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('selection-' . \Illuminate\Support\Str::slug($selection->ligue->nom . '-' . $selection->titre) . ($full ? '-federation' : '') . '.pdf');
    }

    // ---------------------------------------------------------------------------------

    /**
     * Athlètes rangés par épreuve puis par catégorie : en combat, groupes d'âge (aînés
     * d'abord), garçons puis filles, poids croissant ; en formes, groupe d'âge, individuel
     * puis paire puis équipe, garçons puis filles, chaque paire / équipe ensemble.
     *
     * @return array{combat: \Illuminate\Support\Collection, forme: \Illuminate\Support\Collection}
     */
    private function grouped(SelectionNationale $selection, array $profile): array
    {
        $ageRank = collect($profile['presets'] ?? [])->map(fn ($p) => -($p['age_min'] ?? $p['age_max'] ?? 0))->all();
        $formRank = array_flip(array_keys(($profile['forms']['individuel'] ?? []) + ($profile['forms']['collectif'] ?? [])));
        $typeRank = array_flip(SelectionAthlete::FORME_TYPES);
        $sexRank = fn ($a) => $a->sexe === 'M' ? 0 : ($a->sexe === 'F' ? 1 : 2);
        $formsLabel = $profile['forms']['label'] ?? 'Poomsae';
        $none = __('messages.selections.no_category');

        $combat = $selection->athletes->where('epreuve', '!=', 'forme')
            ->sortBy(fn ($a) => [
                $a->groupe ? ($ageRank[$a->groupe] ?? 0) : 1, (string) $a->groupe, $sexRank($a),
                $a->weightSort(), $a->statut === 'titulaire' ? 0 : 1, $a->nom, $a->prenom,
            ])
            ->groupBy(fn ($a) => $a->categoryLabel() ?: $none);

        $forme = $selection->athletes->where('epreuve', 'forme')
            ->sortBy(fn ($a) => [
                $typeRank[$a->forme_type] ?? 9, $a->groupe ? ($formRank[$a->groupe] ?? 50) : 99, (string) $a->groupe,
                $a->forme_type === 'paire' ? 0 : $sexRank($a), (string) $a->equipe, $a->statut === 'titulaire' ? 0 : 1, $sexRank($a), $a->nom, $a->prenom,
            ])
            ->groupBy(fn ($a) => $a->categoryLabel($formsLabel));

        return ['combat' => $combat, 'forme' => $forme];
    }

    /** Même épreuve (et même type de forme) : une personne peut faire combat ET poomsae, individuel ET paire. */
    private function sameEvent($query, array $data)
    {
        return $query->where('epreuve', $data['epreuve'])
            ->when($data['epreuve'] === 'forme', fn ($q) => $q->where('forme_type', $data['forme_type']));
    }

    /** Paire / équipe incomplète ou trop nombreuse, ou paire qui n'est pas mixte : avertissement. */
    private function teamWarning(SelectionNationale $selection, SelectionAthlete $athlete): ?string
    {
        if (! $athlete->isForme() || ! isset(SelectionAthlete::FORME_SIZE[$athlete->forme_type]) || ! $athlete->equipe) {
            return null;
        }
        $members = $selection->athletes()->where('epreuve', 'forme')->where('forme_type', $athlete->forme_type)
            ->where('equipe', $athlete->equipe)->where('groupe', $athlete->groupe)->where('statut', 'titulaire')->get();
        $size = SelectionAthlete::FORME_SIZE[$athlete->forme_type];
        if ($members->count() > $size) {
            return __('messages.selections.team_too_many', ['equipe' => $athlete->equipe, 'count' => $size]);
        }

        return null;
    }

    /** Délégation rangée par fonction (chef de délégation d'abord), puis par nom. */
    private function delegation(SelectionNationale $selection)
    {
        return $selection->delegues->sortBy(fn ($d) => [$d->fonctionRank(), $d->nom, $d->prenom])->values();
    }

    private function validateDelegue(Request $request, SelectionNationale $selection): array
    {
        $data = $request->validate([
            'personne' => ['nullable', 'string', 'max:20'],
            'fonction' => ['required', Rule::in(SelectionDelegue::FONCTIONS)],
            'fonction_precision' => ['nullable', 'string', 'max:80'],
            'prenom' => ['required', 'string', 'max:120'],
            'nom' => ['required', 'string', 'max:120'],
            'sexe' => ['nullable', Rule::in(['M', 'F'])],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'numero_licence' => ['nullable', 'string', 'max:50'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'observations' => ['nullable', 'string', 'max:255'],
            'photo_file' => ['nullable', 'image', 'max:5120'],
        ]);
        unset($data['photo_file']);

        // Personne choisie (bureau, maître ou disciple de la ligue) : vérifiée ici, jamais crue sur parole.
        $key = $data['personne'] ?? null;
        unset($data['personne']);
        $data += ['origine' => null, 'user_id' => null, 'maitre_id' => null, 'disciple_id' => null, 'qualite' => null, 'grade_libelle' => null];
        if ($key) {
            $person = $this->delegationCandidates($selection)->get($key);
            if (! $person) {
                throw ValidationException::withMessages(['personne' => __('messages.selections.person_invalid')]);
            }
            $data['origine'] = $person['kind'];
            $data['user_id'] = $person['user_id'];
            $data['maitre_id'] = $person['maitre_id'];
            $data['disciple_id'] = $person['disciple_id'];
            $data['qualite'] = $person['qualite'];
            $data['grade_id'] ??= $person['grade_id'];
            $data['grade_libelle'] = $data['grade_id'] ? null : $person['grade_libelle'];
            $data['numero_licence'] ??= $person['numero_licence'];
            $data['telephone'] ??= $person['telephone'];
        }

        return $data;
    }

    /**
     * Personnes proposées pour la délégation : membres du bureau de la ligue, maîtres des
     * salles de la ligue (compte maître, sinon fiche maître), puis disciples. Clés « u:id »
     * (compte), « m:id » (fiche maître) et « d:id » (disciple).
     *
     * @return \Illuminate\Support\Collection<string, array>
     */
    private function delegationCandidates(SelectionNationale $selection)
    {
        $people = collect();
        $add = function (string $key, string $kind, string $fullName, array $extra) use ($people) {
            [$prenom, $nom] = self::splitFullName($fullName);
            $people->put($key, $extra + ['key' => $key, 'kind' => $kind, 'prenom' => $prenom, 'nom' => $nom,
                'user_id' => null, 'maitre_id' => null, 'disciple_id' => null, 'sexe' => null,
                'grade_id' => null, 'grade_libelle' => null, 'numero_licence' => null, 'telephone' => null]);
        };

        // Bureau de la ligue (comptes de la ligue actifs).
        \App\Models\User::where('role', 'ligue')->where('ligue_id', $selection->ligue_id)->where('status', 'active')
            ->get(['id', 'name', 'phone', 'grade_id', 'fonction', 'matricule'])
            ->each(fn ($u) => $add('u:' . $u->id, 'bureau', (string) $u->name, [
                'user_id' => $u->id, 'grade_id' => $u->grade_id, 'telephone' => $u->phone, 'numero_licence' => $u->matricule,
                'qualite' => \App\Shared\Enums\UserRole::fonctionLabel($u->fonction) ?: __('messages.selections.ligue_member'),
            ]));

        // Maîtres des salles de la ligue : un maître de plusieurs salles n'apparaît qu'une fois.
        $salles = Salle::with(['maitre', 'maitreUser'])->where('ligue_id', $selection->ligue_id)
            ->where('nom', '!=', Salle::SANS_SALLE)->orderBy('nom')->get();
        foreach ($salles as $salle) {
            $u = $salle->maitreUser;
            $m = $salle->maitre;
            $key = $u ? 'u:' . $u->id : ($m ? 'm:' . $m->id : null);
            if (! $key) {
                continue;
            }
            if ($people->has($key)) {
                $p = $people->get($key);
                $p['qualite'] .= ', ' . $salle->nom;
                $people->put($key, $p);
                continue;
            }
            $add($key, 'maitre', (string) ($u?->name ?: $m->nom_complet), [
                'user_id' => $u?->id, 'maitre_id' => $u ? null : $m->id,
                'grade_id' => $u?->grade_id, 'grade_libelle' => $u?->grade_id ? null : $m?->grade,
                'telephone' => $u?->phone ?: $m?->telephone, 'numero_licence' => $u?->matricule,
                'qualite' => __('messages.selections.maitre_of', ['salle' => $salle->nom]),
            ]);
        }

        // Disciples de la ligue.
        foreach ($this->disciplesOf($selection) as $d) {
            $people->put('d:' . $d->id, [
                'key' => 'd:' . $d->id, 'kind' => 'disciple', 'prenom' => $d->prenom, 'nom' => $d->nom,
                'user_id' => null, 'maitre_id' => null, 'disciple_id' => $d->id,
                'sexe' => in_array($d->sexe, ['M', 'F'], true) ? $d->sexe : null,
                'grade_id' => $d->grade_id, 'grade_libelle' => null, 'numero_licence' => $d->nmle, 'telephone' => $d->telephone,
                'qualite' => $d->salle?->nom,
            ]);
        }

        return $people;
    }

    /** Photo déposée (sur la fiche d'origine) et cases vides de la fiche complétées. */
    private function saveFiche(Request $request, SelectionAthlete|SelectionDelegue $person): void
    {
        $person->refresh();
        if ($request->hasFile('photo_file')) {
            SelectionFiche::storePhoto($person, $request->file('photo_file'));
            $person->refresh();
        }
        SelectionFiche::completeFiche($person);
    }

    /**
     * Cartes de licence régionale des sélectionnés et de la délégation : liens vers l'atelier des
     * cartes (disciples, comptes, ceintures noires), et personnes sans fiche (pas de carte).
     */
    private function cardLinks(SelectionNationale $selection): array
    {
        $athletes = $selection->athletes()->get();
        $delegues = $selection->delegues()->get();
        $url = function ($people) {
            $ids = fn ($f) => $people->pluck($f)->filter()->unique()->implode(',');
            $query = array_filter(['ids' => $ids('disciple_id'), 'user_ids' => $ids('user_id'), 'manuelle_ids' => $ids('ceinture_noire_id')]);

            return $query ? route('admin.licences.atelier', $query) : null;
        };

        return [
            'all' => $url($athletes->concat($delegues)),
            'athletes' => $url($athletes),
            'delegation' => $url($delegues),
            'count' => $athletes->filter->hasFiche()->count() + $delegues->filter(fn ($d) => $d->disciple_id || $d->user_id)->count(),
            'athletes_without' => $athletes->reject->hasFiche()->values(),
            'delegues_without' => $delegues->reject(fn ($d) => $d->disciple_id || $d->user_id)->values(),
        ];
    }

    /**
     * Paiement groupé des licences régionales de l'année depuis la sélection (même encaissement
     * et même reçu que « Licences régionales ») : disciples retenus et de la délégation, une
     * seule fois chacun, et ceintures noires du registre retenues (même licence, même tarif).
     * Les comptes n'ont pas de licence à payer. Null pour qui n'encaisse pas.
     */
    private function licencePayments(SelectionNationale $selection, $user): ?array
    {
        if (! $this->isLigueOf($selection, $user) || $user->isReadOnly() || ! $user->hasPermission('COTISATION_MANAGE')) {
            return null;
        }
        $annee = now()->year;
        $athletes = $selection->athletes()->whereNotNull('disciple_id')->pluck('disciple_id')->flip();
        $delegues = $selection->delegues()->whereNotNull('disciple_id')->pluck('disciple_id')->flip();
        $people = Disciple::visibleTo($user)->whereNull('archived_at')
            ->whereIn('id', $athletes->keys()->merge($delegues->keys())->unique())
            ->whereHas('salle', fn ($q) => $q->where('ligue_id', $selection->ligue_id))
            ->with('salle:id,nom')->orderBy('nom')->orderBy('prenom')
            ->get(['id', 'prenom', 'nom', 'nmle', 'salle_id']);
        $paid = LicencePaiement::where('ligue_id', $selection->ligue_id)->where('annee', $annee)
            ->whereIn('disciple_id', $people->pluck('id'))->get(['disciple_id', 'reference'])->keyBy('disciple_id');

        // Ceintures noires du registre retenues comme athlètes (sans fiche disciple).
        $cnIds = $selection->athletes()->whereNull('disciple_id')->whereNotNull('ceinture_noire_id')->pluck('ceinture_noire_id')->unique();
        $ceintures = $cnIds->isEmpty() ? collect() : \App\Models\CeintureNoireManuelle::visibleTo($user)->whereNull('archived_at')
            ->whereIn('id', $cnIds)
            ->where(fn ($q) => $q->where('ligue_id', $selection->ligue_id)->orWhereHas('salle', fn ($s) => $s->where('ligue_id', $selection->ligue_id)))
            ->with('salle:id,nom')->orderBy('nom')->orderBy('prenom')->get(['id', 'prenom', 'nom', 'nmle', 'salle_id']);
        $paidCn = $ceintures->isEmpty() ? collect() : LicencePaiement::where('ligue_id', $selection->ligue_id)->where('annee', $annee)
            ->whereIn('ceinture_noire_id', $ceintures->pluck('id'))->get(['ceinture_noire_id', 'reference'])->keyBy('ceinture_noire_id');

        return [
            'annee' => $annee,
            'tarif' => (float) LicenceTarif::montantFor($selection->ligue_id, $annee),
            'people' => $people->map(fn ($d) => [
                'id' => $d->id, 'field' => 'ids', 'name' => $d->prenom . ' ' . mb_strtoupper($d->nom), 'nmle' => $d->nmle, 'salle' => $d->salle?->nom,
                'group' => $athletes->has($d->id) ? 'athlete' : 'delegation', 'black_belt' => false,
                'reference' => $paid->get($d->id)?->reference,
            ])->concat($ceintures->map(fn ($m) => [
                'id' => $m->id, 'field' => 'cn_ids', 'name' => $m->prenom . ' ' . mb_strtoupper($m->nom), 'nmle' => $m->nmle, 'salle' => $m->salle?->nom,
                'group' => 'athlete', 'black_belt' => true,
                'reference' => $paidCn->get($m->id)?->reference,
            ]))->values(),
            'unpaid' => $people->count() - $paid->count() + $ceintures->count() - $paidCn->count(),
        ];
    }

    /**
     * Combattants retenus sans fiche (venus des compétitions ou saisis à la main) : une fiche
     * disciple est créée dans leur salle (d'après leur club, sinon « SANS SALLE »), avec un
     * matricule de la ligue, pour pouvoir imprimer leur carte de licence. Une personne déjà
     * disciple de la ligue est seulement reliée.
     */
    public function createFiches(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $user = $request->user();
        $this->guard($selection, $user);
        abort_unless($this->isLigueOf($selection, $user) && ! $user->isReadOnly(), 403);
        $ligue = $selection->ligue;
        $disciples = $this->disciplesOf($selection);
        $salles = Salle::where('ligue_id', $ligue->id)->where('nom', '!=', Salle::SANS_SALLE)->get(['id', 'nom']);
        $created = 0;
        $linked = 0;

        DB::transaction(function () use ($selection, $ligue, $disciples, $salles, &$created, &$linked) {
            foreach ($selection->athletes()->get()->reject->hasFiche() as $athlete) {
                $person = $athlete->personKey();
                $disciple = $disciples->first(fn ($d) => KnownAthletes::samePerson(['key' => KnownAthletes::nameKey($d->prenom, $d->nom), 'year' => $d->date_naissance?->year], $person));
                if ($disciple) {
                    $linked++;
                } else {
                    $clubKey = KnownAthletes::clubKey($athlete->club);
                    $salleId = $athlete->salle_id
                        ?? ($clubKey !== '' ? $salles->first(fn ($s) => KnownAthletes::clubKey($s->nom) === $clubKey)?->id : null)
                        ?? Salle::sansSalleFor($ligue->id)->id;
                    $disciple = Disciple::create([
                        'prenom' => $athlete->prenom,
                        'nom' => $athlete->nom,
                        'nom_complet' => trim($athlete->prenom . ' ' . $athlete->nom),
                        'sexe' => $athlete->sexe,
                        'date_naissance' => $athlete->date_naissance,
                        'telephone' => $athlete->telephone,
                        'grade_id' => $athlete->grade_id,
                        'date_inscription' => now()->toDateString(),
                        'salle_id' => $salleId,
                        'nmle' => \App\Support\MatriculeGenerator::nextForLigue($ligue),
                        'photo' => $athlete->photo,
                    ]);
                    $disciples->push($disciple);
                    $created++;
                }
                if ($athlete->photo && ! $disciple->photo) {
                    $disciple->update(['photo' => $athlete->photo]);
                }
                if ($athlete->photo && $disciple->photo === $athlete->photo) {
                    $athlete->photo = null; // la photo appartient désormais à la fiche
                }
                $athlete->disciple_id = $disciple->id;
                $athlete->numero_licence ??= $disciple->nmle;
                $athlete->salle_id ??= Salle::whereKey($disciple->salle_id)->where('nom', '!=', Salle::SANS_SALLE)->value('id');
                $athlete->save();

                // Ses inscriptions aux compétitions de la ligue sont reliées à la fiche.
                CompetitionAthlete::whereNull('disciple_id')
                    ->whereHas('competition', fn ($q) => $q->where('ligue_id', $ligue->id))
                    ->with('competition:id,date_competition')->get()
                    ->filter(fn ($a) => KnownAthletes::samePerson(['key' => KnownAthletes::nameKey($a->prenom, $a->nom), 'year' => KnownAthletes::birthYear($a)], $person))
                    ->each(fn ($a) => $a->forceFill(['disciple_id' => $disciple->id])->saveQuietly());
            }
        });

        return back()->with('success', __('messages.selections.fiches_done', ['created' => $created, 'linked' => $linked]));
    }

    /**
     * Athlètes déjà dans la sélection : leurs cases vides sont complétées d'après la même
     * personne enregistrée ailleurs (disciple, ceinture noire, combattant d'une compétition de
     * la ligue). Rien de ce qui est déjà saisi n'est remplacé ; une personne reconnue sans
     * ambiguïté seulement. Renvoie le nombre d'athlètes complétés.
     */
    private function completeFromKnown(SelectionNationale $selection, $candidates): int
    {
        if ($candidates->isEmpty()) {
            return 0;
        }
        $completed = 0;
        foreach ($selection->athletes()->get() as $athlete) {
            $person = $athlete->disciple_id ? $candidates->get('d:' . $athlete->disciple_id)
                : ($athlete->ceinture_noire_id ? $candidates->get('c:' . $athlete->ceinture_noire_id)
                : ($athlete->user_id ? $candidates->get('u:' . $athlete->user_id) : null));
            if (! $person) {
                $matches = $candidates->filter(fn ($c) => KnownAthletes::samePerson($athlete->personKey(),
                    ['key' => KnownAthletes::nameKey($c['prenom'], $c['nom']), 'year' => $c['date_naissance'] ? (int) substr($c['date_naissance'], 0, 4) : null]));
                $person = $matches->count() === 1 ? $matches->first() : null;
            }
            if (! $person) {
                continue;
            }
            $fields = ['sexe', 'date_naissance', 'salle_id', 'grade_id', 'numero_licence', 'telephone', 'disciple_id', 'user_id', 'ceinture_noire_id'];
            if (! $athlete->isForme()) {
                $fields[] = 'poids';
            }
            foreach ($fields as $field) {
                if (blank($athlete->{$field}) && filled($person[$field] ?? null)) {
                    $athlete->{$field} = $person[$field];
                }
            }
            if (blank($athlete->club)) {
                $athlete->club = $person['club'] ?? ($athlete->salle_id ? Salle::whereKey($athlete->salle_id)->value('nom') : null);
            }
            if ($athlete->isDirty()) {
                $athlete->save();
                $completed++;
            }
        }

        return $completed;
    }

    /**
     * Personnes proposées dans l'ajout manuel d'un athlète, une seule fois chacune : disciples
     * de la ligue, ceintures noires saisies à la main, comptes ceinture noire (maîtres, bureau)
     * et combattants des compétitions de la ligue sans fiche disciple. Clés « d:id », « c:id »,
     * « u:id » et « a:id ». Le dernier poids et la dernière catégorie de compétition sont repris.
     *
     * @return \Illuminate\Support\Collection<string, array>
     */
    private function athleteCandidates(SelectionNationale $selection)
    {
        $people = collect();
        $known = collect(); // [key, year] des personnes déjà proposées
        $same = function (string $prenom, string $nom, ?int $year) use ($known) {
            $person = ['key' => KnownAthletes::nameKey($prenom, $nom), 'year' => $year];

            return $known->contains(fn ($k) => KnownAthletes::samePerson($k, $person));
        };
        $add = function (string $key, string $kind, array $data) use ($people, $known) {
            $data += ['sexe' => null, 'date_naissance' => null, 'salle_id' => null, 'salle' => null, 'club' => null,
                'grade_id' => null, 'numero_licence' => null, 'telephone' => null, 'poids' => null, 'groupe' => null,
                'disciple_id' => null, 'user_id' => null, 'ceinture_noire_id' => null, 'last' => null];
            $data['sexe'] = in_array($data['sexe'], ['M', 'F'], true) ? $data['sexe'] : null;
            $people->put($key, ['key' => $key, 'kind' => $kind] + $data);
            $known->push(['key' => KnownAthletes::nameKey($data['prenom'], $data['nom']), 'year' => $data['date_naissance'] ? (int) substr($data['date_naissance'], 0, 4) : null]);
        };

        // Inscriptions aux compétitions de la ligue, les plus récentes d'abord.
        $inscriptions = CompetitionAthlete::with('competition:id,nom,date_competition')
            ->whereHas('competition', fn ($q) => $q->where('ligue_id', $selection->ligue_id))
            ->get()
            ->sortByDesc(fn ($a) => [$a->competition?->date_competition?->toDateString(), $a->competition_id, $a->id])
            ->values();
        $lastOf = fn ($a) => $a ? ['poids' => $a->poids !== null ? round((float) $a->poids, 2) : null, 'groupe' => $a->groupe,
            'last' => $a->competition?->nom . ($a->poids !== null ? ' · ' . rtrim(rtrim(number_format((float) $a->poids, 1, '.', ''), '0'), '.') . ' kg' : '')] : [];
        $byDisciple = $inscriptions->whereNotNull('disciple_id')->unique('disciple_id')->keyBy('disciple_id');

        $disciples = $this->disciplesOf($selection);
        foreach ($disciples as $d) {
            $add('d:' . $d->id, 'disciple', [
                'prenom' => $d->prenom, 'nom' => $d->nom, 'sexe' => $d->sexe, 'date_naissance' => $d->date_naissance?->toDateString(),
                'salle_id' => $d->salle && ! $d->salle->isSansSalle() ? $d->salle_id : null, 'salle' => $d->salle?->nom,
                'grade_id' => $d->grade_id, 'numero_licence' => $d->nmle, 'telephone' => $d->telephone, 'disciple_id' => $d->id,
            ] + $lastOf($byDisciple->get($d->id)));
        }

        // Ceintures noires saisies à la main dans la ligue (pas encore fusionnées avec un disciple).
        \App\Models\CeintureNoireManuelle::active()->with('salle:id,nom,ligue_id')->where('ligue_id', $selection->ligue_id)
            ->orderBy('nom')->get()
            ->each(function ($c) use ($add, $same) {
                if ($same((string) $c->prenom, (string) $c->nom, $c->date_naissance?->year)) {
                    return;
                }
                $add('c:' . $c->id, 'ceinture_noire', [
                    'prenom' => (string) $c->prenom, 'nom' => (string) $c->nom, 'sexe' => $c->sexe, 'date_naissance' => $c->date_naissance?->toDateString(),
                    'salle_id' => $c->salle && $c->salle->ligue_id === $c->ligue_id && ! $c->salle->isSansSalle() ? $c->salle_id : null,
                    'salle' => $c->salle?->nom, 'grade_id' => $c->grade_id, 'numero_licence' => $c->nmle, 'telephone' => $c->telephone,
                    'ceinture_noire_id' => $c->id,
                ]);
            });

        // Comptes ceinture noire de la ligue (maîtres, bureau) qui ne sont pas déjà disciples.
        \App\Models\User::with('salle:id,nom')->whereIn('role', ['maitre', 'ligue'])->where('status', 'active')
            ->where(fn ($q) => $q->where('ligue_id', $selection->ligue_id)->orWhereHas('salle', fn ($s) => $s->where('ligue_id', $selection->ligue_id)))
            ->whereHas('grade', fn ($q) => $q->where('type_grade', 'DAN'))
            ->get(['id', 'name', 'phone', 'grade_id', 'salle_id', 'date_naissance', 'matricule', 'disciple_id'])
            ->each(function ($u) use ($add, $same, $people) {
                if ($u->disciple_id && $people->has('d:' . $u->disciple_id)) {
                    return;
                }
                [$prenom, $nom] = self::splitFullName((string) $u->name);
                $birth = $u->date_naissance ? \Illuminate\Support\Carbon::parse($u->date_naissance) : null;
                if ($same($prenom, $nom, $birth?->year)) {
                    return;
                }
                $add('u:' . $u->id, 'ceinture_noire', [
                    'prenom' => $prenom, 'nom' => $nom, 'date_naissance' => $birth?->toDateString(),
                    'salle_id' => $u->salle && ! $u->salle->isSansSalle() ? $u->salle_id : null, 'salle' => $u->salle?->nom,
                    'grade_id' => $u->grade_id, 'numero_licence' => $u->matricule, 'telephone' => $u->phone,
                    'user_id' => $u->id,
                ]);
            });

        // Combattants des compétitions de la ligue sans fiche disciple : la plus récente inscription.
        foreach ($inscriptions->whereNull('disciple_id') as $a) {
            $year = $a->date_naissance?->year ?? ($a->age && $a->competition ? $a->competition->referenceYear() - $a->age : null);
            if ($same((string) $a->prenom, (string) $a->nom, $year)) {
                continue;
            }
            $add('a:' . $a->id, 'athlete', [
                'prenom' => (string) $a->prenom, 'nom' => (string) $a->nom, 'sexe' => $a->sexe,
                // Seule l'année est parfois connue (âge déclaré) : né « vers » le 1er janvier.
                'date_naissance' => $a->date_naissance?->toDateString() ?? ($year ? "{$year}-01-01" : null),
                'salle' => $a->club, 'club' => $a->club,
            ] + $lastOf($a));
        }

        return $people;
    }

    /**
     * « Ousmane DJIRÉ » → [Ousmane, DJIRÉ] ; « Mohamed Lamine DOUMBIA » → [Mohamed Lamine, DOUMBIA] :
     * les derniers mots en majuscules forment le nom, sinon le dernier mot.
     */
    public static function splitFullName(string $name): array
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        if (count($words) < 2) {
            return [$words[0] ?? '', ''];
        }
        $nom = [];
        while (count($words) > 1 && mb_strtoupper(end($words)) === end($words) && preg_match('/\p{L}/u', end($words))) {
            array_unshift($nom, array_pop($words));
        }
        if (! $nom) {
            $nom[] = array_pop($words);
        }

        return [implode(' ', $words), implode(' ', $nom)];
    }

    private function alreadyIn($athletes, ?int $discipleId, string $prenom, string $nom, ?int $year): bool
    {
        $person = ['key' => KnownAthletes::nameKey($prenom, $nom), 'year' => $year];

        return $athletes->contains(fn ($a) => ($discipleId && $a->disciple_id === $discipleId) || KnownAthletes::samePerson($a->personKey(), $person));
    }

    private function validateInfos(Request $request): array
    {
        return $request->validate([
            'titre' => ['required', 'string', 'max:180'],
            'competition_id' => ['nullable', 'integer'],
            'date_competition' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_competition'],
            'lieu' => ['nullable', 'string', 'max:180'],
            'observations' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function validateAthlete(Request $request, SelectionNationale $selection): array
    {
        $data = $request->validate([
            'disciple_id' => ['nullable', 'integer'],
            'personne' => ['nullable', 'string', 'max:20'],
            'epreuve' => ['required', Rule::in(SelectionAthlete::EPREUVES)],
            'forme_type' => ['nullable', 'required_if:epreuve,forme', Rule::in(SelectionAthlete::FORME_TYPES)],
            'equipe' => ['nullable', 'string', 'max:60'],
            'prenom' => ['required', 'string', 'max:120'],
            'nom' => ['required', 'string', 'max:120'],
            'sexe' => ['required', Rule::in(['M', 'F'])],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'lieu_naissance' => ['nullable', 'string', 'max:120'],
            'poids' => ['nullable', 'numeric', 'min:10', 'max:250'],
            'groupe' => ['nullable', 'string', 'max:60'],
            'categorie' => ['nullable', 'string', 'max:40'],
            'salle_id' => ['nullable', 'integer', Rule::exists('salles', 'id')->where('ligue_id', $selection->ligue_id)],
            'club' => ['nullable', 'string', 'max:150'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'date_obtention_grade' => ['nullable', 'date', 'before_or_equal:today'],
            'numero_licence' => ['nullable', 'string', 'max:50'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'statut' => ['required', Rule::in(['titulaire', 'remplacant'])],
            'observations' => ['nullable', 'string', 'max:255'],
            'photo_file' => ['nullable', 'image', 'max:5120'],
        ]);
        unset($data['photo_file']);

        // Personne choisie (disciple, ceinture noire, combattant déjà inscrit) : vérifiée ici,
        // ses infos complètent les champs laissés vides.
        $key = $data['personne'] ?? null;
        unset($data['personne']);
        if ($key) {
            $person = $this->athleteCandidates($selection)->get($key);
            if (! $person) {
                throw ValidationException::withMessages(['personne' => __('messages.selections.person_invalid')]);
            }
            foreach (['disciple_id', 'user_id', 'ceinture_noire_id'] as $link) {
                if ($person[$link]) {
                    $data[$link] = $person[$link];
                }
            }
            foreach (['salle_id', 'grade_id', 'numero_licence', 'telephone', 'date_naissance', 'club'] as $field) {
                $data[$field] ??= $person[$field];
            }
        }

        // Disciple choisi : il doit être de la ligue ; ses infos complètent les champs vides.
        if (! empty($data['disciple_id'])) {
            $disciple = Disciple::with('salle')->whereKey($data['disciple_id'])
                ->whereHas('salle', fn ($q) => $q->where('ligue_id', $selection->ligue_id))->first();
            if (! $disciple) {
                throw ValidationException::withMessages(['disciple_id' => __('messages.selections.disciple_invalid')]);
            }
            $data['salle_id'] ??= $disciple->salle && ! $disciple->salle->isSansSalle() ? $disciple->salle_id : null;
            $data['grade_id'] ??= $disciple->grade_id;
            $data['numero_licence'] ??= $disciple->nmle;
            $data['telephone'] ??= $disciple->telephone;
            $data['date_naissance'] ??= $disciple->date_naissance?->toDateString();
        }
        if (! empty($data['salle_id']) && empty($data['club'])) {
            $data['club'] = Salle::whereKey($data['salle_id'])->value('nom');
        }
        // Formes : pas de catégorie de poids ; combat : pas de type ni d'équipe.
        if ($data['epreuve'] === 'forme') {
            $data['categorie'] = null;
            if (($data['forme_type'] ?? null) === 'individuel') {
                $data['equipe'] = null;
            }
        } else {
            $data['forme_type'] = null;
            $data['equipe'] = null;
        }

        return $data;
    }

    /** Compétitions de la ligue (ses tournois de sélection) dont on peut prospecter les combats. */
    private function sourceCompetitions(SelectionNationale $selection, $user)
    {
        return Competition::visibleTo($user)->where('ligue_id', $selection->ligue_id)
            ->withCount('athletes')->orderByDesc('date_competition')->orderByDesc('id')->get();
    }

    /** Compétitions nationales : celles de la fédération, sans ligue. */
    private function nationalCompetitions(?int $federationId, $user)
    {
        if (! $federationId) {
            return collect();
        }

        return Competition::where('federation_id', $federationId)->whereNull('ligue_id')
            ->orderByDesc('date_competition')->get(['id', 'nom', 'date_competition', 'date_fin', 'lieu']);
    }

    private function checkNational(?int $competitionId, ?int $federationId): void
    {
        if ($competitionId && ! Competition::whereKey($competitionId)->where('federation_id', $federationId)->whereNull('ligue_id')->exists()) {
            throw ValidationException::withMessages(['competition_id' => __('messages.selections.national_invalid')]);
        }
    }

    /** Disciples de la ligue (choix rapide dans l'ajout manuel), sans les archivés. */
    private function disciplesOf(SelectionNationale $selection)
    {
        return Disciple::with('salle:id,nom')
            ->whereHas('salle', fn ($q) => $q->where('ligue_id', $selection->ligue_id))
            ->whereNull('archived_at')
            ->orderBy('nom')->orderBy('prenom')
            ->get(['id', 'prenom', 'nom', 'sexe', 'date_naissance', 'salle_id', 'grade_id', 'nmle', 'telephone']);
    }

    private function role($user): string
    {
        return $user->role instanceof \App\Shared\Enums\UserRole ? $user->role->value : (string) $user->role;
    }

    private function isFederation($user): bool
    {
        return ! $user->isSuperAdmin() && $this->role($user) === 'federation';
    }

    private function isLigueOf(SelectionNationale $selection, $user): bool
    {
        return $user->isSuperAdmin() || ($this->role($user) === 'ligue' && (int) $user->scopeContext()['ligue_id'] === (int) $selection->ligue_id);
    }

    private function canCreate($user): bool
    {
        return $user->isSuperAdmin() || ($this->role($user) === 'ligue' && ! $user->isReadOnly() && $user->scopeContext()['ligue_id']);
    }

    private function canEdit(SelectionNationale $selection, $user): bool
    {
        return $selection->isEditable() && $this->isLigueOf($selection, $user) && ! $user->isReadOnly();
    }

    private function guard(SelectionNationale $selection, $user): void
    {
        abort_unless(SelectionNationale::visibleTo($user)->whereKey($selection->id)->exists(), 403, __('messages.out_of_scope'));
        // Un brouillon reste à la ligue.
        abort_if($this->isFederation($user) && $selection->statut === 'brouillon', 403, __('messages.out_of_scope'));
    }

    private function guardEdit(SelectionNationale $selection, $user): void
    {
        $this->guard($selection, $user);
        abort_unless($this->canEdit($selection, $user), 403, __('messages.selections.locked'));
    }
}
