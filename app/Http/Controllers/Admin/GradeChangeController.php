<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DiscipleGradeHistorique;
use App\Models\GradeChange;
use App\Models\GradeChangeRequest;
use App\Support\GradeGovernance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Changements de grade, côté ligue / fédération : les demandes des maîtres à accepter ou
 * refuser (président de la ligue ou permission GRADES_VALIDER), et le journal de tous les
 * changements de grade et de dates (passation, demande, saisie…).
 */
class GradeChangeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:federation,ligue');
        $this->middleware('permission:DISCIPLE_READ');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $source = in_array($request->query('source'), GradeChange::SOURCES, true) ? $request->query('source') : null;

        return view('admin.grade-changes.index', [
            'pending' => GradeChangeRequest::visibleTo($user)->where('statut', GradeChangeRequest::PENDING)
                ->with(['disciple:id,prenom,nom,grade_id', 'disciple.grade:id,nom_grade', 'salle:id,nom', 'currentGrade:id,nom_grade', 'requestedGrade:id,nom_grade', 'requestedBy:id,name'])
                ->oldest()->get(),
            'decided' => GradeChangeRequest::visibleTo($user)->where('statut', '!=', GradeChangeRequest::PENDING)
                ->with(['disciple:id,prenom,nom', 'salle:id,nom', 'requestedGrade:id,nom_grade', 'decidedBy:id,name'])
                ->latest('decided_at')->limit(30)->get(),
            'journal' => GradeChange::visibleTo($user)->when($source, fn ($q, $s) => $q->where('source', $s))
                ->with(['disciple:id,prenom,nom,grade_id', 'salle:id,nom', 'fromGrade:id,nom_grade', 'toGrade:id,nom_grade', 'user:id,name'])
                ->latest()->paginate(40)->withQueryString(),
            'source' => $source,
            'canDecide' => GradeGovernance::canDecide($user),
            'page_title' => __('messages.grade_governance.title'),
        ]);
    }

    /** Demande acceptée : le disciple passe au grade demandé, à la date indiquée. */
    public function accept(Request $request, GradeChangeRequest $demande): RedirectResponse
    {
        $this->guard($request, $demande);
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']]);
        $disciple = $demande->disciple;
        abort_unless($disciple, 404);

        // Rectification des dates : on ouvre la correction au maître (une fois), le grade ne bouge pas.
        if ($demande->isDates()) {
            $demande->update([
                'statut' => GradeChangeRequest::ACCEPTED, 'decided_by_user_id' => $request->user()->id,
                'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null,
            ]);

            return back()->with('success', __('messages.grade_governance.dates_accepted', ['name' => $disciple->prenom . ' ' . $disciple->nom]));
        }

        DB::transaction(function () use ($demande, $disciple, $data, $request) {
            $from = $disciple->grade_id;
            $date = $demande->date_obtention->toDateString();
            $disciple->update(['grade_id' => $demande->requested_grade_id, 'date_obtention_grade' => $date]);
            DiscipleGradeHistorique::updateOrCreate(
                ['disciple_id' => $disciple->id, 'grade_id' => $demande->requested_grade_id],
                ['date_obtention' => $date]
            );
            $demande->update([
                'statut' => GradeChangeRequest::ACCEPTED, 'decided_by_user_id' => $request->user()->id,
                'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null,
            ]);
            GradeGovernance::log($disciple, $from, $demande->requested_grade_id, 'DEMANDE', $request->user(), [
                'request_id' => $demande->id, 'details' => $demande->motif,
            ]);
        });

        return back()->with('success', __('messages.grade_governance.accepted', ['name' => $disciple->prenom . ' ' . $disciple->nom]));
    }

    public function refuse(Request $request, GradeChangeRequest $demande): RedirectResponse
    {
        $this->guard($request, $demande);
        $data = $request->validate(['decision_note' => ['required', 'string', 'max:500']], [
            'decision_note.required' => __('messages.grade_governance.refuse_note_required'),
        ]);
        $demande->update([
            'statut' => GradeChangeRequest::REFUSED, 'decided_by_user_id' => $request->user()->id,
            'decided_at' => now(), 'decision_note' => $data['decision_note'],
        ]);

        return back()->with('success', __('messages.grade_governance.refused'));
    }

    /**
     * Annule un changement de grade du journal (ex. demande acceptée par erreur) : le disciple
     * retrouve le grade précédent, la date du grade annulé est retirée. Motif obligatoire, journalisé.
     */
    public function revert(Request $request, GradeChange $change): RedirectResponse
    {
        abort_unless(GradeGovernance::canDecide($request->user()), 403, __('messages.grade_governance.decide_forbidden'));
        abort_unless(GradeChange::visibleTo($request->user())->whereKey($change->id)->exists(), 403, __('messages.out_of_scope'));
        $motif = trim((string) ($request->validate(['motif' => ['nullable', 'string', 'max:500']])['motif'] ?? ''));
        if ($motif === '') {
            return back()->with('warning', __('messages.grade_governance.revert_motif_required'));
        }
        $disciple = $change->disciple;
        if (!$this->revertable($change) || !$disciple) {
            return back()->with('error', __('messages.grade_governance.revert_impossible'));
        }

        DB::transaction(function () use ($change, $disciple, $motif, $request) {
            DiscipleGradeHistorique::where('disciple_id', $disciple->id)->where('grade_id', $change->to_grade_id)->delete();
            $previousDate = $change->from_grade_id
                ? DiscipleGradeHistorique::where('disciple_id', $disciple->id)->where('grade_id', $change->from_grade_id)->value('date_obtention')
                : null;
            $disciple->update(['grade_id' => $change->from_grade_id, 'date_obtention_grade' => $previousDate]);
            $change->update(['reverted_at' => now()]);
            if ($change->request_id) {
                GradeChangeRequest::whereKey($change->request_id)->update(['statut' => GradeChangeRequest::CANCELLED]);
            }
            GradeGovernance::log($disciple, $change->to_grade_id, $change->from_grade_id, 'DIRECT', $request->user(), [
                'details' => __('messages.grade_governance.revert_details', ['motif' => $motif]),
            ]);
        });

        return back()->with('success', __('messages.grade_governance.reverted', ['name' => $disciple->prenom . ' ' . $disciple->nom]));
    }

    /** Annulable : changement de grade, pas déjà annulé, et le disciple est toujours à ce grade. */
    public static function revertable(GradeChange $change): bool
    {
        return $change->source !== 'DATES' && !$change->reverted_at && $change->to_grade_id
            && (int) $change->disciple?->grade_id === (int) $change->to_grade_id;
    }

    private function guard(Request $request, GradeChangeRequest $demande): void
    {
        abort_unless(GradeGovernance::canDecide($request->user()), 403, __('messages.grade_governance.decide_forbidden'));
        abort_unless(GradeChangeRequest::visibleTo($request->user())->whereKey($demande->id)->exists(), 403, __('messages.out_of_scope'));
        abort_unless($demande->statut === GradeChangeRequest::PENDING, 422, __('messages.grade_governance.already_decided'));
    }
}
