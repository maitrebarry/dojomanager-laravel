<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Disciple;
use App\Models\LicencePaiement;
use App\Support\DiscipleDuplicates;
use App\Support\DiscipleMerge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Doublons de la circonscription : fiches de disciples qui semblent être la même personne
 * (même prénom et nom, naissance compatible), même dans deux salles différentes. La ligue
 * choisit la fiche à garder et fusionne les autres dedans (cf. DiscipleMerge).
 */
class DiscipleDoublonController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('permission:DISCIPLE_READ');
        $this->middleware('permission:DISCIPLE_UPDATE')->only('merge');
    }

    public function index(Request $request): View
    {
        $clusters = DiscipleDuplicates::clusters($this->disciples($request)->get());

        // Ce qui est rattaché à chaque fiche, pour choisir la plus complète.
        $ids = $clusters->flatten(1)->pluck('id')->all();
        $licences = LicencePaiement::whereIn('disciple_id', $ids)->get(['disciple_id', 'annee'])->groupBy('disciple_id');
        $counts = Disciple::whereIn('id', $ids)->withCount(['cotisations', 'gradeHistoriques'])->get(['id'])->keyBy('id');

        return view('admin.pratiquants.doublons', [
            'clusters' => $clusters,
            'licences' => $licences,
            'counts' => $counts,
            'page_title' => __('messages.doublons.title'),
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keep' => ['required', 'integer'],
            'ids' => ['required', 'array', 'min:2'],
            'ids.*' => ['integer'],
        ]);
        abort_unless(in_array($data['keep'], $data['ids'], true), 422);

        $fiches = $this->disciples($request)->whereIn('id', $data['ids'])->get();
        abort_unless($fiches->count() === count(array_unique($data['ids'])), 404);

        // Seulement de vrais doublons : même nom et naissances compatibles deux à deux.
        $sameName = $fiches->map(fn ($d) => DiscipleDuplicates::nameKey($d->prenom, $d->nom))->unique()->count() === 1;
        $sameBirth = $fiches->every(fn ($a) => $fiches->every(fn ($b) => DiscipleDuplicates::sameBirth($a->date_naissance, $b->date_naissance)));
        if (!$sameName || !$sameBirth) {
            return back()->with('error', __('messages.doublons.not_same'));
        }

        $keep = $fiches->firstWhere('id', $data['keep']);
        $others = $fiches->reject(fn ($d) => $d->id === $keep->id)->values();
        $result = DiscipleMerge::merge($keep, $others);

        ActivityLog::log(action: 'update', subject: 'Disciple', subjectId: $keep->id,
            description: 'Doublons fusionnés dans ' . $keep->full_name . ' (' . ($keep->nmle ?: '#' . $keep->id) . ') : fiches '
                . $others->map(fn ($d) => '#' . $d->id . ($d->nmle ? ' ' . $d->nmle : ''))->implode(', ') . ' archivées');

        $message = __('messages.doublons.merged', ['name' => $keep->full_name, 'count' => $result['merged']]);
        if ($result['double_licences']) {
            $message .= ' ' . __('messages.doublons.double_licence', ['annees' => implode(', ', array_keys($result['double_licences']))]);
        }

        return back()->with($result['double_licences'] ? 'warning' : 'success', $message);
    }

    private function disciples(Request $request)
    {
        return Disciple::visibleTo($request->user())->whereNull('archived_at')
            ->with(['salle:id,nom', 'grade:id,nom_grade,niveau']);
    }
}
