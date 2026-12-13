<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Grade;
use App\Models\Ligue;
use App\Models\Salle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Salles mères de la ligue : désignation, responsable (maître de la salle mère, avec son compte)
 * et salles affiliées. Le responsable s'enregistre via PratiquantSaisieController::storeMaitre,
 * le rattachement d'une salle via PratiquantSaisieController::setMere.
 */
class SalleMereController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:federation,ligue');
        $this->middleware('permission:SALLE_UPDATE')->only(['designate', 'undesignate', 'attach', 'detach']);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $ligues = Ligue::visibleTo($user)->orderBy('nom')->get(['id', 'nom']);
        $ligueId = $request->integer('ligue') ?: ($ligues->count() === 1 ? $ligues->first()->id : null);

        $salles = Salle::visibleTo($user)
            ->when($ligueId, fn ($q, $id) => $q->where('ligue_id', $id))
            ->where('nom', '!=', Salle::SANS_SALLE)
            ->with(['ligue:id,nom', 'maitre', 'maitreUser.grade', 'salleMere:id,nom'])
            ->withCount(['disciples' => fn ($q) => $q->whereNull('archived_at'), 'sallesDerivees'])
            ->orderBy('nom')->get();

        $meres = $salles->filter(fn (Salle $s) => $s->est_mere || $s->salles_derivees_count > 0)->values()
            ->each(function (Salle $mere) use ($salles) {
                $ids = $mere->descendantIds();
                $mere->affiliees = $salles->where('salle_mere_id', $mere->id)->values();
                $mere->total_disciples = $salles->whereIn('id', $ids)->sum('disciples_count');
                // Salles qu'on peut lui rattacher : même ligue, sans créer de boucle.
                $ancestors = $this->ancestorIds($mere, $salles);
                $mere->attachables = $salles->where('ligue_id', $mere->ligue_id)
                    ->reject(fn (Salle $s) => in_array($s->id, $ids, true) || in_array($s->id, $ancestors, true))
                    ->values();
            })
            ->sortBy(fn (Salle $s) => [$s->ligue?->nom, $s->nom])->values();

        return view('admin.salles-meres.index', [
            'meres' => $meres,
            'candidates' => $salles->reject(fn (Salle $s) => $s->est_mere || $s->salles_derivees_count > 0)->values(),
            'ligues' => $ligues,
            'ligueId' => $ligueId,
            'grades' => Grade::where('type_grade', 'DAN')->orderBy('niveau')->get(['id', 'nom_grade']),
            'canEdit' => $user->hasPermission('SALLE_UPDATE') && !$user->isReadOnly(),
            'canMaitre' => $user->hasPermission('MAITRE_CREATE') && $user->hasPermission('DISCIPLE_READ') && !$user->isReadOnly(),
            'canAccount' => $user->hasPermission('UTILISATEUR_CREATE'),
            'page_title' => __('messages.salles_meres.title'),
        ]);
    }

    /** Désigne une salle comme salle mère (avant même qu'une salle y soit rattachée). */
    public function designate(Request $request): RedirectResponse
    {
        $data = $request->validate(['salle_id' => ['required', 'integer']]);
        $salle = Salle::visibleTo($request->user())->findOrFail($data['salle_id']);
        $salle->update(['est_mere' => true]);
        ActivityLog::log(action: 'update', subject: 'Salle', subjectId: $salle->id, description: "Salle désignée salle mère : {$salle->nom}");

        return back()->with('success', __('messages.salles_meres.designated', ['salle' => $salle->nom]));
    }

    /** Retire le statut de salle mère, seulement si plus aucune salle n'y est rattachée. */
    public function undesignate(Request $request, Salle $salle): RedirectResponse
    {
        abort_unless(Salle::visibleTo($request->user())->whereKey($salle->id)->exists(), 403);
        if ($salle->sallesDerivees()->exists()) {
            throw ValidationException::withMessages(['salle' => __('messages.salles_meres.still_affiliated', ['salle' => $salle->nom])]);
        }
        $salle->update(['est_mere' => false]);

        return back()->with('success', __('messages.salles_meres.undesignated', ['salle' => $salle->nom]));
    }

    /** Rattache une salle de la même ligue à la salle mère. */
    public function attach(Request $request, Salle $salle): RedirectResponse
    {
        $visible = Salle::visibleTo($request->user());
        abort_unless((clone $visible)->whereKey($salle->id)->exists(), 403);
        $data = $request->validate(['salle_id' => ['required', 'integer']]);
        $affiliee = $visible->findOrFail($data['salle_id']);

        if ((int) $affiliee->ligue_id !== (int) $salle->ligue_id) {
            throw ValidationException::withMessages(['salle_id' => __('messages.salles_meres.other_ligue')]);
        }
        if (in_array($salle->id, $affiliee->descendantIds(), true)) {
            throw ValidationException::withMessages(['salle_id' => __('messages.salles.mere_cycle')]);
        }
        $affiliee->update(['salle_mere_id' => $salle->id]);
        $salle->update(['est_mere' => true]);
        ActivityLog::log(action: 'update', subject: 'Salle', subjectId: $affiliee->id, description: "Salle {$affiliee->nom} rattachée à la salle mère {$salle->nom}");

        return back()->with('success', __('messages.salles.mere_saved', ['salle' => $affiliee->nom, 'mere' => $salle->nom]));
    }

    /** Détache une salle affiliée de sa salle mère. */
    public function detach(Request $request, Salle $salle): RedirectResponse
    {
        abort_unless(Salle::visibleTo($request->user())->whereKey($salle->id)->exists(), 403);
        $salle->update(['salle_mere_id' => null]);

        return back()->with('success', __('messages.salles.mere_removed', ['salle' => $salle->nom]));
    }

    /** Salles au-dessus de $salle (sa mère, la mère de sa mère…). */
    private function ancestorIds(Salle $salle, $salles): array
    {
        $ids = [];
        $current = $salle;
        while ($current?->salle_mere_id && !in_array($current->salle_mere_id, $ids, true)) {
            $ids[] = $current->salle_mere_id;
            $current = $salles->firstWhere('id', $current->salle_mere_id) ?? Salle::find($current->salle_mere_id);
        }

        return $ids;
    }
}
