<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\AuthorizesScope;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Combat;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Services\Competition\CategoryAssigner;
use App\Services\Competition\DailyReport;
use App\Services\Competition\DrawService;
use App\Services\Competition\LiveState;
use App\Services\Competition\FightOrder;
use App\Support\Discipline;
use App\Support\Duration;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catégories d'une compétition et tirage au sort : tirer, refaire, valider
 * (verrouiller), déverrouiller, et imprimer tableaux et ordre des combats.
 */
class CompetitionDrawController extends Controller
{
    use AuthorizesScope;

    public function __construct(private DrawService $draws)
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('permission:COMPETITION_MANAGE')->only(['presets', 'storeCategory', 'destroyCategory', 'groupDurations', 'updateGroup']);
        $this->middleware('permission:COMPETITION_MANAGE,COMBAT_MANAGE')->except(['presets', 'storeCategory', 'destroyCategory', 'groupDurations', 'updateGroup']);
    }

    /* -------------------- Catégories -------------------- */

    /**
     * Groupes standard cochés / décochés (ex. Seniors garçons) : un groupe coché est
     * ajouté avec ses catégories de poids, un groupe déjà présent et décoché est retiré
     * (ses athlètes deviennent « non classés ») sauf s'il a un tirage validé.
     */
    public function presets(Request $request, Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $data = $request->validate(['groupes' => ['nullable', 'array'], 'groupes.*' => ['string']]);
        $checked = $data['groupes'] ?? [];

        $profile = $competition->profile();
        $existing = CompetitionController::groups($competition->load('categories'));
        $order = (int) $competition->categories()->max('ordre');
        $created = 0;
        foreach (Discipline::presetRows($profile, $checked) as $row) {
            if (isset($existing[CompetitionCategory::makeGroupKey($row['groupe'], $row['sexe'])])) {
                continue; // groupe déjà présent : on ne le double pas
            }
            $competition->categories()->create($row + ['ordre' => ++$order]);
            $created++;
        }

        // Groupes standard présents mais décochés : retirés.
        $removed = [];
        $locked = [];
        foreach ($profile['presets'] ?? [] as $groupe => $preset) {
            foreach (['M', 'F'] as $sexe) {
                $key = CompetitionCategory::makeGroupKey($groupe, $sexe);
                if (empty($preset[$sexe]) || !isset($existing[$key]) || in_array($key, $checked, true)) {
                    continue;
                }
                $categories = $competition->categories->filter(fn ($c) => $c->groupKey() === $key);
                if ($categories->contains('tirage_valide', true)) {
                    $locked[] = $existing[$key];
                    continue;
                }
                $categories->each->delete();
                $removed[] = $existing[$key];
                ActivityLog::log(action: 'delete', subject: 'Competition', subjectId: $competition->id,
                    description: 'Groupe retiré : ' . $existing[$key] . ' — ' . $competition->nom);
            }
        }

        $messages = [];
        if ($created) {
            $messages[] = __('messages.competitions.categories_created', ['count' => $created]);
        }
        if ($removed) {
            $messages[] = __('messages.competitions.groups_removed', ['groups' => implode(', ', $removed)]);
        }
        $response = $this->afterCategoriesChange($competition, $messages ? implode(' ', $messages) : __('messages.competitions.groups_unchanged'));

        return $locked ? $response->with('error', __('messages.competitions.groups_locked', ['groups' => implode(', ', $locked)])) : $response;
    }

    /** Catégorie libre (ex. Minimes garçons -30 kg), selon le règlement de la fédération. */
    public function storeCategory(Request $request, Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $data = $request->validate([
            'groupe' => ['required', 'string', 'max:80'],
            'sexe' => ['nullable', Rule::in(['M', 'F'])],
            'age_min' => ['nullable', 'integer', 'min:3', 'max:99'],
            'age_max' => ['nullable', 'integer', 'min:3', 'max:99', 'gte:age_min'],
            'poids_max' => ['nullable', 'numeric', 'min:10', 'max:200'],
        ]);
        $data['groupe'] = trim($data['groupe']);

        $competition->categories()->create($data + ['ordre' => (int) $competition->categories()->max('ordre') + 1]);

        return $this->afterCategoriesChange($competition, __('messages.competitions.category_created'));
    }

    /** Durée des manches par groupe (durees[« Cadets|M »] = « 1:00 ») ; vide = durée de la compétition. */
    public function groupDurations(Request $request, Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $data = $request->validate(['durees' => ['required', 'array'], 'durees.*' => ['nullable', 'string', 'max:10']]);

        $groups = CompetitionController::groups($competition->load('categories'));
        foreach ($data['durees'] as $key => $value) {
            if (!isset($groups[$key])) {
                continue;
            }
            $value = trim((string) $value);
            $seconds = Duration::parse($value);
            if ($value !== '' && ($seconds === null || $seconds > 1200)) {
                throw ValidationException::withMessages(['durees' => __('messages.competitions.duration_invalid') . ' (' . $groups[$key] . ')']);
            }
            [$groupe, $sexe] = explode('|', $key);
            $competition->categories()->where('groupe', $groupe)
                ->when($sexe === '', fn ($q) => $q->whereNull('sexe'), fn ($q) => $q->where('sexe', $sexe))
                ->update(['manche_s' => $value === '' ? null : $seconds]);
        }

        return redirect()->route('admin.competitions.show', [$competition, 'tab' => 'categories'])
            ->with('success', __('messages.competitions.group_durations_saved'));
    }

    /**
     * Modifie un groupe (ex. Cadets garçons) : nom, âges et limites de poids
     * (« -33 -37 -41 … +65 »). Les catégories gardées conservent leur tirage s'il
     * reste juste ; les athlètes du groupe sont reclassés et les tirages provisoires
     * touchés sont refaits. Refusé si un tirage du groupe est validé.
     */
    public function updateGroup(Request $request, Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $data = $request->validate([
            'key' => ['required', 'string'],
            'groupe' => ['required', 'string', 'max:80'],
            'age_min' => ['nullable', 'integer', 'min:3', 'max:99'],
            'age_max' => ['nullable', 'integer', 'min:3', 'max:99', 'gte:age_min'],
            'poids' => ['required', 'string', 'max:500'],
        ]);
        $categories = $competition->categories()->get()->filter(fn ($c) => $c->groupKey() === $data['key']);
        abort_if($categories->isEmpty(), 404);
        if ($categories->contains('tirage_valide', true)) {
            throw ValidationException::withMessages(['poids' => __('messages.competitions.group_locked')]);
        }
        $limits = self::parseWeightLimits($data['poids']);
        if ($limits === null) {
            throw ValidationException::withMessages(['poids' => __('messages.competitions.group_weights_invalid')]);
        }
        $sexe = $categories->first()->sexe;
        $data['age_min'] = isset($data['age_min']) ? (int) $data['age_min'] : null;
        $data['age_max'] = isset($data['age_max']) ? (int) $data['age_max'] : null;
        $groupe = trim($data['groupe']);
        $newKey = CompetitionCategory::makeGroupKey($groupe, $sexe);
        if ($newKey !== $data['key'] && $competition->categories()->get()->contains(fn ($c) => $c->groupKey() === $newKey)) {
            throw ValidationException::withMessages(['groupe' => __('messages.competitions.group_exists')]);
        }

        $grams = fn ($kg) => $kg === null ? null : (int) round((float) $kg * 1000);
        $manche = $categories->first()->manche_s;
        $order = (int) $competition->categories()->max('ordre');
        $kept = collect();
        foreach ($limits as $max) {
            $category = $categories->first(fn ($c) => $grams($c->poids_max) === $grams($max) && !$kept->contains($c->id));
            if ($category) {
                $category->update(['groupe' => $groupe, 'age_min' => $data['age_min'], 'age_max' => $data['age_max']]);
            } else {
                $category = $competition->categories()->create(['groupe' => $groupe, 'sexe' => $sexe, 'age_min' => $data['age_min'], 'age_max' => $data['age_max'], 'poids_max' => $max, 'manche_s' => $manche, 'ordre' => ++$order]);
            }
            $kept->push($category->id);
        }
        $removed = $categories->reject(fn ($c) => $kept->contains($c->id));
        $removed->each->delete(); // leurs athlètes deviennent « non classés », puis sont reclassés

        // Athlètes du groupe : renommage du groupe gardé à l'import, puis reclassement par poids.
        $competition->athletes()->where('groupe', $data['key'])->update(['groupe' => $newKey]);
        $assigner = new CategoryAssigner($competition->fresh());
        $moved = 0;
        $competition->athletes()->with('category')->whereIn('category_id', $kept)->whereNotNull('poids')->get()
            ->each(function ($athlete) use ($assigner, $newKey, &$moved) {
                $new = $assigner->categoryFor($athlete, $newKey);
                if ($new?->id !== $athlete->category_id) {
                    $this->draws->beforeChange($athlete->category);
                    $this->draws->beforeChange($new);
                    $athlete->update(['category_id' => $new?->id]);
                    $moved++;
                }
            });
        $this->log('update', $categories->first(), 'Groupe modifié : ' . $groupe . ' (' . $data['poids'] . ')');

        $message = __('messages.competitions.group_updated', ['group' => $groupe, 'count' => count($limits)]);
        if ($moved) {
            $message .= ' ' . __('messages.competitions.group_moved', ['count' => $moved]);
        }

        return $this->afterCategoriesChange($competition, $message);
    }

    /**
     * « -33 -37 -41 +41 », « 33; 37; 41; + » ou « 45 49 53,5 » → [33.0, 37.0, 41.0, null]
     * (null = catégorie sans limite, « + » ou « +41 »). Null si la liste est invalide.
     */
    public static function parseWeightLimits(string $text): ?array
    {
        if (!preg_match_all('/(\+)?\s*(\d+(?:[.,]\d+)?)?/', $text, $matches, PREG_SET_ORDER)) {
            return null;
        }
        $limits = [];
        $open = false;
        foreach ($matches as $m) {
            if (($m[1] ?? '') === '+') {
                $open = true;
                continue;
            }
            if (($m[2] ?? '') !== '') {
                $kg = (float) str_replace(',', '.', $m[2]);
                if ($kg < 10 || $kg > 200) {
                    return null;
                }
                $limits[(string) $kg] = $kg;
            }
        }
        if (preg_match('/[^\d\s.,;+\-\/kgKG]/', $text)) {
            return null;
        }
        sort($limits);
        $limits = array_values($limits);
        if ($open) {
            $limits[] = null;
        }

        return $limits ?: null;
    }

    public function destroyCategory(Competition $competition, CompetitionCategory $category): RedirectResponse
    {
        $this->guardScope($competition);
        abort_if($category->tirage_valide, 422, __('messages.competitions.draw_locked_change'));
        $category->delete(); // ses athlètes redeviennent « non classés »

        return $this->afterCategoriesChange($competition, __('messages.competitions.category_deleted'));
    }

    /* -------------------- Tirage -------------------- */

    public function draw(Competition $competition, CompetitionCategory $category): RedirectResponse
    {
        $this->guardScope($competition);
        $this->draws->draw($category);
        $this->log('draw', $category, 'Tirage effectué');

        return $this->backToDraw($competition, $category, __('messages.competitions.drawn'));
    }

    /** Tire toutes les catégories qui ont au moins 2 athlètes et pas encore de tirage validé. */
    public function drawAll(Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $count = 0;
        foreach ($competition->categories()->withCount('athletes')->get() as $category) {
            if (!$category->tirage_valide && $category->athletes_count >= 2) {
                $this->draws->draw($category);
                $this->log('draw', $category, 'Tirage effectué (toutes catégories)');
                $count++;
            }
        }

        return $this->backToDraw($competition, null, __('messages.competitions.drawn_all', ['count' => $count]));
    }

    public function validateDraw(Competition $competition, CompetitionCategory $category): RedirectResponse
    {
        $this->guardScope($competition);
        abort_unless($category->tirage_at, 422, __('messages.competitions.no_draw'));
        $category->update(['tirage_valide' => true]);
        $this->log('validate_draw', $category, 'Tirage validé');

        return $this->backToDraw($competition, $category, __('messages.competitions.draw_validated'));
    }

    public function unlock(Competition $competition, CompetitionCategory $category): RedirectResponse
    {
        $this->guardScope($competition);
        abort_if($this->draws->hasResults($category), 422, __('messages.competitions.unlock_results'));
        $category->update(['tirage_valide' => false]);
        $this->log('unlock_draw', $category, 'Tirage déverrouillé');

        return $this->backToDraw($competition, $category, __('messages.competitions.draw_unlocked'));
    }

    public function cancel(Competition $competition, CompetitionCategory $category): RedirectResponse
    {
        $this->guardScope($competition);
        $this->draws->cancel($category);
        $this->log('cancel_draw', $category, 'Tirage supprimé');

        return $this->backToDraw($competition, $category, __('messages.competitions.draw_deleted'));
    }

    /* -------------------- Résultats -------------------- */

    /** Vainqueur d'un combat (bleu ou rouge) et score facultatif ; il passe au combat suivant. */
    public function result(Request $request, Competition $competition, Combat $combat): RedirectResponse|JsonResponse
    {
        $this->guardScope($competition);
        $profile = $competition->profile();
        $data = $request->validate([
            'vainqueur' => ['nullable', Rule::in(['1', '2'])],
            'score' => ['nullable', 'string', 'max:40'],
            'decision' => ['nullable', Rule::in(array_keys($profile['decisions']))],
            'manches' => ['nullable', 'array', 'max:9'],
            'manches.*.1' => ['nullable', 'integer', 'min:0', 'max:99'],
            'manches.*.2' => ['nullable', 'integer', 'min:0', 'max:99'],
            'manches.*.gagnant' => ['nullable', Rule::in(['1', '2'])],
            'manches.*.decision' => ['nullable', Rule::in(array_keys($profile['round_decisions']))],
        ]);
        $decision = ($data['decision'] ?? 'points') ?: 'points';

        // Notes par manche : points de chaque coin ; le vainqueur de chaque manche, puis du
        // combat (premier à « rounds_to_win » manches), en sont déduits.
        $manches = $this->roundsFromNotes($data['manches'] ?? [], $profile);
        if ($manches && $decision === 'points') {
            $wins = [1 => 0, 2 => 0];
            foreach ($manches as $m) {
                $wins[$m[2]]++;
            }
            $roundWinner = $wins[1] > $wins[2] ? 1 : 2;
            if (!empty($data['vainqueur']) && (int) $data['vainqueur'] !== $roundWinner) {
                throw ValidationException::withMessages(['vainqueur' => __('messages.competitions.rounds_mismatch', ['score' => $wins[1] . '-' . $wins[2]])]);
            }
            $data['vainqueur'] = (string) $roundWinner;
            $data['score'] = $wins[1] . '-' . $wins[2];
        }

        if ($decision !== 'points') {
            // Gam-jeom, arrêt, abandon, forfait, disqualification : le vainqueur est désigné
            // (le score au moment de l'arrêt est facultatif et peut le donner perdant).
            $winner = (int) ($data['vainqueur'] ?? 0);
            if (!$winner) {
                throw ValidationException::withMessages(['vainqueur' => __('messages.competitions.winner_missing_decision', ['decision' => $profile['decisions'][$decision]['label']])]);
            }
        } else {
            // Sans bouton cliqué (score + Entrée), le vainqueur est déduit du score chiffré.
            $winner = (int) ($data['vainqueur'] ?? 0) ?: $this->winnerFromScore($data['score'] ?? null);
            if (!$winner) {
                $this->checkScore($data['score'] ?? null, 1, $profile); // « 2-2 » : message d'égalité
                throw ValidationException::withMessages(['vainqueur' => __('messages.competitions.winner_missing')]);
            }
            $this->checkScore($data['score'] ?? null, $winner, $profile);
        }

        $this->draws->recordResult($combat, $winner === 1 ? $combat->athlete1_id : $combat->athlete2_id, $data['score'] ?? null, $decision, $manches);

        return $this->fightResponse($request, $competition, $combat->category, __('messages.competitions.result_saved', ['numero' => $combat->numero]));
    }

    /**
     * Notes par manche en cours (combat pas encore gagné), envoyées à chaque frappe : gardées
     * sur le combat pour que les autres postes les voient. Renvoie l'empreinte de la catégorie
     * avant et après, pour que le poste qui écrit ne recharge pas sa propre carte.
     */
    public function roundsDraft(Request $request, Competition $competition, Combat $combat): JsonResponse
    {
        $this->guardScope($competition);
        $profile = $competition->profile();
        $data = $request->validate([
            'manches' => ['nullable', 'array', 'max:9'],
            'manches.*.1' => ['nullable', 'integer', 'min:0', 'max:99'],
            'manches.*.2' => ['nullable', 'integer', 'min:0', 'max:99'],
            'manches.*.gagnant' => ['nullable', Rule::in(['1', '2'])],
            'manches.*.decision' => ['nullable', Rule::in(array_keys($profile['round_decisions']))],
        ]);
        $before = LiveState::versions($competition)[$combat->category_id] ?? null;
        if ($combat->vainqueur_athlete_id || $combat->exempt) {
            return response()->json(['ignored' => true, 'before' => $before, 'version' => $before]);
        }

        $rounds = [];
        foreach ($data['manches'] ?? [] as $n => $m) {
            $row = array_filter([
                '1' => $m[1] ?? null, '2' => $m[2] ?? null, 'gagnant' => $m['gagnant'] ?? null,
                'decision' => ($m['decision'] ?? 'points') === 'points' ? null : $m['decision'],
            ], fn ($v) => $v !== null && $v !== '');
            if ($row) {
                $rounds[(int) $n] = $row;
            }
        }
        $combat->manches_saisie = $rounds ?: null;
        if ($combat->isDirty('manches_saisie')) {
            $combat->save();
        }

        return response()->json(['before' => $before, 'version' => LiveState::versions($competition)[$combat->category_id] ?? null]);
    }

    /**
     * Manches saisies note par note → [[points coin 1, points coin 2, vainqueur], …].
     * Égalité dans une manche : le vainqueur de la manche est demandé. Le combat doit être
     * gagné (premier à « rounds_to_win » manches), sans manche jouée après.
     */
    private function roundsFromNotes(array $input, array $profile): array
    {
        $toWin = $profile['rounds_to_win'] ?? null;
        $rounds = [];
        foreach ($input as $index => $m) {
            $a = $m[1] ?? null;
            $b = $m[2] ?? null;
            $decision = ($m['decision'] ?? 'points') ?: 'points';
            $hasPoints = !($a === null || $a === '') || !($b === null || $b === '');
            if (!$hasPoints && $decision === 'points') {
                continue; // manche non jouée
            }
            $n = count($rounds) + 1;
            if ($decision !== 'points') {
                // Manche gagnée autrement qu'aux points (écart, point en or, gam-jeom…) : vainqueur
                // désigné, points facultatifs (score au moment de l'arrêt).
                $winner = (int) ($m['gagnant'] ?? 0);
                if (!$winner) {
                    throw ValidationException::withMessages(['manches' => __('messages.competitions.round_decision_winner', ['n' => $n, 'decision' => $profile['round_decisions'][$decision]['label']])]);
                }
                $rounds[] = [($a === null || $a === '') ? null : (int) $a, ($b === null || $b === '') ? null : (int) $b, $winner, $decision];
                continue;
            }
            if ($a === null || $a === '' || $b === null || $b === '') {
                throw ValidationException::withMessages(['manches' => __('messages.competitions.round_incomplete', ['n' => $n])]);
            }
            $winner = (int) $a > (int) $b ? 1 : ((int) $b > (int) $a ? 2 : (int) ($m['gagnant'] ?? 0));
            if (!$winner) {
                throw ValidationException::withMessages(['manches' => __('messages.competitions.round_tie', ['n' => $n])]);
            }
            $rounds[] = [(int) $a, (int) $b, $winner];
        }
        if (!$rounds || !$toWin) {
            return $rounds;
        }
        $wins = [1 => 0, 2 => 0];
        foreach ($rounds as $i => $r) {
            if (max($wins) >= $toWin) {
                throw ValidationException::withMessages(['manches' => __('messages.competitions.round_after_win', ['n' => $i])]);
            }
            $wins[$r[2]]++;
        }
        if (max($wins) < $toWin) {
            throw ValidationException::withMessages(['manches' => __('messages.competitions.rounds_unfinished', ['rounds' => $toWin, 'score' => $wins[1] . '-' . $wins[2]])]);
        }

        return $rounds;
    }

    /** Coin vainqueur d'après un score chiffré (« 2-1 » → 1), ou 0 si le score n'en dit rien. */
    private function winnerFromScore(?string $score): int
    {
        if (!preg_match('/^\s*(\d+)\s*[-–:\/]\s*(\d+)\s*$/u', (string) $score, $m) || (int) $m[1] === (int) $m[2]) {
            return 0;
        }

        return (int) $m[1] > (int) $m[2] ? 1 : 2;
    }

    /**
     * Après un résultat : saisi sans rechargement, on renvoie la carte de la catégorie et
     * le tableau des médailles à jour ; sinon, retour classique à l'onglet Tirage.
     */
    private function fightResponse(Request $request, Competition $competition, CompetitionCategory $category, string $message): RedirectResponse|JsonResponse
    {
        if (!$request->expectsJson()) {
            return $this->backToDraw($competition, $category, $message);
        }

        return response()->json(['message' => $message] + $this->cardPayload($competition, $category));
    }

    /** Empreintes des catégories, interrogées régulièrement par l'onglet Tirage (saisie à plusieurs postes). */
    public function liveState(Competition $competition): JsonResponse
    {
        $this->guardScope($competition);

        return response()->json(['versions' => LiveState::versions($competition)]);
    }

    /** Carte d'une catégorie modifiée sur un autre poste, et médailles à jour. */
    public function card(Competition $competition, CompetitionCategory $category): JsonResponse
    {
        $this->guardScope($competition);

        return response()->json($this->cardPayload($competition, $category));
    }

    private function cardPayload(Competition $competition, CompetitionCategory $category): array
    {
        $competition->load([
            'categories' => fn ($q) => $q->withCount('athletes'),
            'categories.combats.athlete1',
            'categories.combats.athlete2',
            'categories.combats.vainqueurAthlete',
            'categories.athletes',
        ]);
        $podiums = $competition->categories->mapWithKeys(fn ($c) => [$c->id => $this->draws->podium($c)]);
        $card = $competition->categories->firstWhere('id', $category->id);

        return [
            'category' => $category->id,
            'version' => LiveState::versions($competition)[$category->id] ?? null,
            'card' => view('admin.competitions.tabs._category_card', [
                'competition' => $competition,
                'c' => $card,
                'podium' => $podiums[$category->id],
                'categoryLabels' => CompetitionController::categoryLabels($competition),
            ])->render(),
            'medals' => view('admin.competitions.tabs._medals', ['medals' => CompetitionController::medals($podiums)])->render(),
        ];
    }

    /**
     * Un score chiffré s'écrit coin du haut - coin du bas (en taekwondo Bleu-Rouge : « 2-1 »
     * = victoire du bleu) : il doit désigner le même vainqueur que le bouton cliqué, et ne
     * peut pas être à égalité. Un score en texte (« KO », « Ippon »…) n'est pas contrôlé.
     */
    private function checkScore(?string $score, int $winner, array $profile): void
    {
        if (!preg_match('/^\s*(\d+)\s*[-–:\/]\s*(\d+)\s*$/u', (string) $score, $m)) {
            return;
        }
        [$first, $second] = [(int) $m[1], (int) $m[2]];
        [$one, $two] = [$profile['corners'][1]['short'], $profile['corners'][2]['short']];

        if ($first === $second) {
            throw ValidationException::withMessages(['score' => __('messages.competitions.score_tie', ['score' => trim($score)])]);
        }
        // Combat en manches (taekwondo : le premier à 2 manches gagne, 3 manches au plus) :
        // seuls 2-0, 2-1, 1-2 et 0-2 sont possibles.
        $toWin = $profile['rounds_to_win'] ?? null;
        if ($toWin && (max($first, $second) !== $toWin || min($first, $second) >= $toWin)) {
            throw ValidationException::withMessages(['score' => __('messages.competitions.score_rounds', [
                'score' => trim($score),
                'rounds' => $toWin,
                'examples' => implode(', ', array_merge(
                    array_map(fn ($l) => $toWin . '-' . $l, range(0, $toWin - 1)),
                    array_map(fn ($l) => $l . '-' . $toWin, range($toWin - 1, 0))
                )),
            ])]);
        }

        $scoreWinner = $first > $second ? 1 : 2;
        if ($scoreWinner !== $winner) {
            throw ValidationException::withMessages(['score' => __('messages.competitions.score_mismatch', [
                'score' => trim($score),
                'side' => $scoreWinner === 1 ? $one : $two,
                'order' => $one . '-' . $two,
            ])]);
        }
    }

    public function clearResult(Request $request, Competition $competition, Combat $combat): RedirectResponse|JsonResponse
    {
        $this->guardScope($competition);
        $this->draws->clearResult($combat);

        return $this->fightResponse($request, $competition, $combat->category, __('messages.competitions.result_cleared', ['numero' => $combat->numero]));
    }

    /**
     * Chrono d'arbitrage (page plein écran, pensée pour un téléphone) : durées par défaut de
     * la discipline, et liste des combats prêts pour afficher les noms des combattants.
     * Tout le décompte et les signaux sonores se font dans le navigateur.
     */
    public function chrono(Competition $competition)
    {
        $this->guardScope($competition);
        $competition->load(['categories.combats.athlete1', 'categories.combats.athlete2']);
        $labels = CompetitionController::categoryLabels($competition);

        $fights = FightOrder::for($competition)
            ->filter(fn ($i) => $i['combat']->isReady())
            ->map(fn ($i) => [
                'id' => $i['combat']->id,
                'label' => $i['order'] . ' · ' . $labels[$i['category_id']] . ' · ' . $i['stage'],
                'one' => $i['combat']->athlete1->fullName(),
                'two' => $i['combat']->athlete2->fullName(),
                'round' => $competition->categories->firstWhere('id', $i['category_id'])->roundSeconds(),
            ])->values();

        return view('admin.competitions.chrono', [
            'competition' => $competition,
            'profile' => $competition->profile(),
            'chrono' => $competition->chronoSettings(),
            'fights' => $fights,
        ]);
    }

    /**
     * Rapport journalier imprimable (?date=AAAA-MM-JJ, ?lang=fr|ar, ?aires=n). Page HTML
     * pensée pour l'impression : le navigateur assemble correctement l'arabe, ce que le
     * générateur de PDF ne sait pas faire.
     */
    public function report(Request $request, Competition $competition)
    {
        $this->guardScope($competition);
        $lang = $request->query('lang') === 'ar' ? 'ar' : 'fr';
        try {
            $day = Carbon::parse($request->query('date', now()->toDateString()))->startOfDay();
        } catch (\Throwable) {
            $day = now()->startOfDay();
        }
        $aires = min(10, max(1, $request->integer('aires', 1)));
        // Horaires (« 9h », « 14:00 », « 14h30 ») et rythme annoncé (« 4 » = 4 min par combat).
        $hour = function (?string $value): ?string {
            if (!preg_match('/^\s*(\d{1,2})\s*(?:[h:.]\s*(\d{2})?)?\s*$/i', (string) $value, $m) || (int) $m[1] > 23) {
                return null;
            }

            return sprintf('%02d:%02d', $m[1], min(59, (int) ($m[2] ?? 0)));
        };
        $pace = \App\Support\Duration::parse($request->query('rythme'));
        $options = [
            'start' => $hour($request->query('debut')),
            'end' => $hour($request->query('fin')),
            'pace' => $pace && $pace >= 30 && $pace <= 3600 ? $pace : null,
        ];

        return view('admin.competitions.rapport', [
            'competition' => $competition,
            'report' => DailyReport::build($competition, $day, $aires, $options),
            'options' => $options,
            'lang' => $lang,
            'profile' => $competition->profile(),
        ]);
    }

    /**
     * Palmarès : lauréats de chaque catégorie (Seniors d'abord), y compris les athlètes seuls
     * dans leur catégorie (vainqueurs sans adversaire), catégories encore en cours, puis
     * médailles par club.
     */
    public function palmaresPdf(Competition $competition)
    {
        $this->guardScope($competition);
        $competition->load(['categories.combats', 'categories.athletes']);
        $labels = CompetitionController::categoryLabels($competition);

        $rows = $competition->categories->filter(fn ($c) => $c->athletes->isNotEmpty())->map(function ($c) use ($labels) {
            $podium = $this->draws->podium($c);
            $left = $c->combats->reject(fn ($f) => $f->exempt || $f->vainqueur_athlete_id)->count();

            return [
                'group' => $c->groupLabel(),
                'label' => $labels[$c->id],
                'podium' => $podium,
                'single' => $c->athletes->count() === 1,
                'status' => $podium['complete'] ? null
                    : ($c->tirage_at ? __('messages.competitions.palmares_running', ['count' => $left]) : __('messages.competitions.palmares_not_drawn')),
            ];
        })->values();
        abort_if($rows->isEmpty(), 404, __('messages.competitions.no_athletes'));
        $podiums = $rows->pluck('podium');

        return Pdf::loadView('admin.competitions.pdf.palmares', [
            'competition' => $competition,
            'rows' => $rows,
            'medals' => CompetitionController::medals($podiums),
            'finished' => $rows->filter(fn ($r) => $r['podium']['complete'])->count(),
        ])->setPaper('a4', 'portrait')->stream('palmares-' . $competition->id . '.pdf');
    }

    /** Réglage de l'ordre de passage : ordre des groupes et enchaînement (tour par tour / groupe par groupe). */
    public function orderSettings(Request $request, Competition $competition): RedirectResponse
    {
        $this->guardScope($competition);
        $competition->load('categories');
        $known = $competition->groupOrder();
        $data = $request->validate([
            'groupes' => ['nullable', 'array'],
            'groupes.*' => ['string', Rule::in($known)],
            'mode' => ['required', Rule::in(['tour', 'groupe'])],
        ]);
        // Un groupe choisi deux fois ne compte qu'une fois ; les oubliés suivent dans l'ordre par défaut.
        $order = array_values(array_unique(array_merge($data['groupes'] ?? [], $known)));
        $competition->update(['ordre_groupes' => $order, 'ordre_mode' => $data['mode']]);
        ActivityLog::log(action: 'update', subject: 'Competition', subjectId: $competition->id,
            description: 'Ordre de passage : ' . implode(' → ', $order) . ' (' . $data['mode'] . ') — ' . $competition->nom);

        return redirect()->route('admin.competitions.show', [$competition, 'tab' => 'synthese', 'aires' => $request->integer('aires', 1)])
            ->with('success', __('messages.competitions.order_saved', ['order' => implode(' → ', $order)]));
    }

    /** Ordre de passage de tous les combats (une section par aire de combat si ?aires=n). */
    public function orderPdf(Request $request, Competition $competition)
    {
        $this->guardScope($competition);
        $competition->load(['categories.combats.athlete1', 'categories.combats.athlete2', 'categories.combats.vainqueurAthlete']);
        $aires = min(10, max(1, $request->integer('aires', 1)));
        $order = FightOrder::for($competition, $aires);
        abort_if($order->isEmpty(), 404, __('messages.competitions.no_draw'));
        // ?restants=1 : sans les combats joués ; chacun garde son numéro de passage et son aire.
        $remaining = $request->boolean('restants');
        if ($remaining) {
            $order = $order->reject(fn ($f) => $f['combat']->vainqueur_athlete_id)->values();
            abort_if($order->isEmpty(), 404, __('messages.competitions.all_played'));
        }

        return Pdf::loadView('admin.competitions.pdf.ordre', [
            'competition' => $competition,
            'order' => $order,
            'remaining' => $remaining,
            'aires' => $aires,
            'labels' => CompetitionController::categoryLabels($competition),
            'profile' => $competition->profile(),
        ])->setPaper('a4', 'portrait')->stream('ordre-de-passage-' . $competition->id . '.pdf');
    }

    /** Tableaux de tirage en PDF : une catégorie (?category=id) ou toutes celles tirées. */
    public function bracketsPdf(Request $request, Competition $competition)
    {
        $this->guardScope($competition);
        $categories = $this->drawnCategories($request, $competition, false);

        // En fin de document, les catégories sans tableau, pour montrer qu'elles ne sont pas
        // oubliées : athlète seul (vainqueur sans combat) ou tirage pas encore fait.
        $others = $competition->sortedCategories()
            ->when($request->filled('category'), fn ($c) => $c->where('id', $request->integer('category')))
            ->filter(fn ($c) => !$c->tirage_at && $c->athletes->isNotEmpty())
            // Combats restants : un athlète seul n'a rien à jouer.
            ->reject(fn ($c) => $request->boolean('restants') && $c->athletes->count() < 2)
            ->values();
        abort_if($categories->isEmpty() && $others->isEmpty(), 404, __($request->boolean('restants') ? 'messages.competitions.all_played' : 'messages.competitions.no_draw'));

        return Pdf::loadView('admin.competitions.pdf.tableaux', [
            'competition' => $competition,
            'categories' => $categories,
            'singles' => $others->filter(fn ($c) => $c->athletes->count() === 1)->values(),
            'pending' => $others->filter(fn ($c) => $c->athletes->count() >= 2)->values(),
            'labels' => CompetitionController::categoryLabels($competition),
        ])->setPaper('a4', 'landscape')->stream('tirage-' . $competition->id . '.pdf');
    }

    /** Ordre des combats : liste à appeler, avec colonnes vides pour le vainqueur et le score. */
    public function fightsPdf(Request $request, Competition $competition)
    {
        $this->guardScope($competition);
        $categories = $this->drawnCategories($request, $competition);

        return Pdf::loadView('admin.competitions.pdf.combats', [
            'competition' => $competition,
            'categories' => $categories,
            'remaining' => $request->boolean('restants'),
            'labels' => CompetitionController::categoryLabels($competition),
        ])->setPaper('a4', 'portrait')->stream('combats-' . $competition->id . '.pdf');
    }

    private function drawnCategories(Request $request, Competition $competition, bool $required = true)
    {
        $competition->load(['categories.combats.athlete1', 'categories.combats.athlete2', 'categories.combats.vainqueurAthlete', 'categories.athletes']);

        // Dans l'ordre des groupes choisi pour l'ordre de passage (ex. Cadets d'abord).
        $categories = $competition->sortedCategories()
            ->when($request->filled('category'), fn ($c) => $c->where('id', $request->integer('category')))
            ->filter(fn ($c) => $c->tirage_at && $c->athletes->isNotEmpty())
            ->values();
        abort_if($required && $categories->isEmpty(), 404, __('messages.competitions.no_draw'));

        // ?restants=1 : seulement les catégories qui ont encore un combat à jouer.
        if ($request->boolean('restants') && $categories->isNotEmpty()) {
            $categories = $categories->filter(fn ($c) => $c->combats->contains(fn ($f) => !$f->exempt && !$f->vainqueur_athlete_id))->values();
            abort_if($required && $categories->isEmpty(), 404, __('messages.competitions.all_played'));
        }

        return $categories;
    }

    private function afterCategoriesChange(Competition $competition, string $message): RedirectResponse
    {
        // Les athlètes en attente d'une catégorie y sont rangés dès qu'elle existe.
        $assigned = (new CategoryAssigner($competition->fresh()))->assignUnclassified($this->draws);
        $warnings = $assigned ? [__('messages.competitions.assigned', ['count' => $assigned])] : [];
        if ($redraw = $this->draws->redrawCanceled()) {
            $warnings[] = $redraw;
        }
        $redirect = redirect()->route('admin.competitions.show', [$competition, 'tab' => 'categories'])->with('success', $message);

        return $warnings ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
    }

    private function backToDraw(Competition $competition, ?CompetitionCategory $category, string $message): RedirectResponse
    {
        $url = route('admin.competitions.show', [$competition, 'tab' => 'tirage']) . ($category ? '#categorie-' . $category->id : '');

        return redirect()->to($url)->with('success', $message);
    }

    private function log(string $action, CompetitionCategory $category, string $description): void
    {
        ActivityLog::log(
            action: $action,
            subject: 'CompetitionCategory',
            subjectId: $category->id,
            description: $description . ' — ' . $category->competition->nom . ' / ' . (CompetitionController::categoryLabels($category->competition->load('categories'))[$category->id] ?? $category->groupe)
        );
    }
}
