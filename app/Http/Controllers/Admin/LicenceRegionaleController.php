<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CeintureNoireManuelle;
use App\Models\Disciple;
use App\Models\LicencePaiement;
use App\Models\LicenceTarif;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\SelectionNationale;
use App\Models\Signature;
use App\Support\DiscipleDuplicates;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Licences régionales payantes : la ligue fixe son tarif de l'année, encaisse la licence
 * par groupe de disciples (une salle, la salle d'attente « SANS SALLE », ou une sélection),
 * et remet un reçu groupé. Les ceintures noires du registre (sans fiche disciple) la paient
 * aussi, au même tarif et sur le même reçu. La carte régionale d'un disciple ne s'imprime qu'une fois payée
 * (cf. LicenceController::disciples).
 */
class LicenceRegionaleController extends Controller
{
    public const MODES = ['ESPECES', 'MOBILE_MONEY', 'VIREMENT', 'CHEQUE'];

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('permission:COTISATION_MANAGE');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $ligues = Ligue::visibleTo($user)->orderBy('nom')->get(['id', 'nom']);
        $ligue = $this->ligue($request, $ligues);
        $annee = $this->annee($request);
        $tarif = LicenceTarif::montantFor($ligue->id, $annee);

        $salles = Salle::where('ligue_id', $ligue->id)->orderBy('nom')->get(['id', 'nom']);
        // « SANS SALLE » en tête : les pratiquants sans club se paient aussi en groupe.
        $salles = $salles->sortBy(fn ($s) => $s->isSansSalle() ? 0 : 1)->values();
        $salleId = $request->integer('salle') ?: null;
        $ids = $this->parseIds($request->query('ids'));

        $all = Disciple::visibleTo($user)->whereNull('archived_at')
            ->whereHas('salle', fn ($q) => $q->where('ligue_id', $ligue->id))
            ->with(['salle:id,nom', 'grade:id,nom_grade'])
            ->orderBy('prenom')->orderBy('nom')
            ->get(['id', 'prenom', 'nom', 'nom_complet', 'sexe', 'date_naissance', 'telephone', 'nmle', 'photo', 'salle_id', 'grade_id']);

        $allCn = $this->ceinturesNoires($user, $ligue)
            ->with(['salle:id,nom', 'grade:id,nom_grade'])
            ->orderBy('prenom')->orderBy('nom')->get();

        $payments = LicencePaiement::where('ligue_id', $ligue->id)->where('annee', $annee)
            ->orderBy('id')->get(['id', 'disciple_id', 'ceinture_noire_id', 'reference', 'date_paiement', 'montant']);
        $paid = $payments->whereNotNull('disciple_id')->groupBy('disciple_id');
        $paidCn = $payments->whereNotNull('ceinture_noire_id')->groupBy('ceinture_noire_id');

        $perSalle = $all->groupBy('salle_id')->map(fn ($list) => [
            'total' => $list->count(),
            'paid' => $list->filter(fn ($d) => $paid->has($d->id))->count(),
        ]);
        foreach ($allCn->groupBy('salle_id') as $sid => $list) {
            $row = $perSalle->get($sid, ['total' => 0, 'paid' => 0]);
            $perSalle->put($sid, [
                'total' => $row['total'] + $list->count(),
                'paid' => $row['paid'] + $list->filter(fn ($m) => $paidCn->has($m->id))->count(),
            ]);
        }
        $cnIds = $this->parseIds($request->query('cn_ids'));
        $selected = !empty($ids) || !empty($cnIds);

        $statut = $request->query('statut');
        $text = trim((string) $request->query('q'));
        $key = $text !== '' ? DiscipleDuplicates::nameKey($text, '') : '';
        // Mêmes filtres pour les disciples et pour les ceintures noires du registre.
        $filter = fn ($list, array $only, $paidOf) => $list
            ->when($selected, fn ($l) => $l->whereIn('id', $only))
            ->when($salleId && !$selected, fn ($l) => $l->where('salle_id', $salleId))
            ->when($statut === 'payes', fn ($l) => $l->filter(fn ($p) => $paidOf->has($p->id)))
            ->when($statut === 'impayes', fn ($l) => $l->reject(fn ($p) => $paidOf->has($p->id)))
            ->when($key !== '', fn ($l) => $l->filter(fn ($p) => str_contains(DiscipleDuplicates::nameKey($p->prenom, $p->nom), $key)
                || str_contains((string) $p->nmle, $text) || str_contains((string) $p->telephone, $text)))
            ->values();
        $disciples = $filter($all, $ids, $paid);
        $ceinturesNoires = $filter($allCn, $cnIds, $paidCn);

        $receipts = LicencePaiement::where('ligue_id', $ligue->id)->where('annee', $annee)
            ->selectRaw('reference, COUNT(*) AS nombre, SUM(montant) AS total, MAX(date_paiement) AS date_paiement, MIN(salle_nom) AS salle_min, MAX(salle_nom) AS salle_max, MAX(mode_paiement) AS mode_paiement')
            ->groupBy('reference')->orderByDesc('reference')->limit(30)->get();

        return view('admin.licences-regionales.index', [
            'ligues' => $ligues,
            'ligue' => $ligue,
            'annee' => $annee,
            'tarif' => $tarif,
            'salles' => $salles,
            'salleId' => $salleId,
            'ids' => $ids,
            'cnIds' => $cnIds,
            'selected' => $selected,
            'perSalle' => $perSalle,
            'disciples' => $disciples,
            'ceinturesNoires' => $ceinturesNoires,
            'paid' => $paid,
            'paidCn' => $paidCn,
            'duplicateIds' => DiscipleDuplicates::clusterIds($all),
            'totals' => [
                'total' => $all->count() + $allCn->count(),
                'paid' => $all->filter(fn ($d) => $paid->has($d->id))->count() + $allCn->filter(fn ($m) => $paidCn->has($m->id))->count(),
            ],
            'receipts' => $receipts,
            'modes' => self::MODES,
            'page_title' => __('messages.licences_regionales.title'),
        ]);
    }

    public function saveTarif(Request $request): RedirectResponse
    {
        $ligue = $this->ligue($request, Ligue::visibleTo($request->user())->get(['id', 'nom']));
        $data = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'montant' => ['required', 'numeric', 'min:1'],
        ]);

        LicenceTarif::updateOrCreate(['ligue_id' => $ligue->id, 'annee' => $data['annee']], ['montant' => $data['montant']]);
        ActivityLog::log(action: 'update', subject: 'LicenceTarif', subjectId: $ligue->id,
            description: 'Tarif de la licence régionale ' . $data['annee'] . ' (' . $ligue->nom . ') : ' . $data['montant']);

        return back()->with('success', __('messages.licences_regionales.tarif_saved', [
            'annee' => $data['annee'], 'montant' => number_format((float) $data['montant'], 0, ',', ' '),
        ]));
    }

    /** Paiement groupé : un reçu pour tous les disciples cochés (pas encore payés cette année). */
    public function pay(Request $request): RedirectResponse
    {
        $user = $request->user();
        $ligue = $this->ligue($request, Ligue::visibleTo($user)->get(['id', 'nom']));
        $data = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'ids' => ['required_without:cn_ids', 'array'],
            'ids.*' => ['integer'],
            'cn_ids' => ['required_without:ids', 'array'],
            'cn_ids.*' => ['integer'],
            'mode_paiement' => ['required', 'in:' . implode(',', self::MODES)],
            'date_paiement' => ['required', 'date'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ], [
            'ids.required_without' => __('messages.licences_regionales.none_checked'),
            'cn_ids.required_without' => __('messages.licences_regionales.none_checked'),
        ]);

        $annee = (int) $data['annee'];
        $montant = LicenceTarif::montantFor($ligue->id, $annee);
        if (!$montant) {
            return back()->with('error', __('messages.licences_regionales.no_tarif', ['annee' => $annee]));
        }

        $reference = DB::transaction(function () use ($user, $ligue, $annee, $montant, $data) {
            // Verrou sur la ligue : deux postes qui encaissent en même temps n'obtiennent
            // ni le même numéro de reçu ni deux paiements pour le même disciple.
            Ligue::whereKey($ligue->id)->lockForUpdate()->first();

            $ids = $data['ids'] ?? [];
            $cnIds = $data['cn_ids'] ?? [];
            $disciples = empty($ids) ? collect() : Disciple::visibleTo($user)->whereNull('archived_at')
                ->whereIn('id', $ids)
                ->whereHas('salle', fn ($q) => $q->where('ligue_id', $ligue->id))
                ->whereNotIn('id', LicencePaiement::paidDiscipleIds($ligue->id, $annee, $ids))
                ->with('salle:id,nom')->get();
            $ceinturesNoires = empty($cnIds) ? collect() : $this->ceinturesNoires($user, $ligue)
                ->whereIn('id', $cnIds)
                ->whereNotIn('id', LicencePaiement::paidCeintureNoireIds($ligue->id, $annee, $cnIds))
                ->with('salle:id,nom')->get();
            if ($disciples->isEmpty() && $ceinturesNoires->isEmpty()) {
                return null;
            }

            $reference = LicencePaiement::nextReference($ligue->id, $annee);
            $people = $disciples->map(fn ($d) => ['disciple_id' => $d->id, 'ceinture_noire_id' => null, 'p' => $d])
                ->concat($ceinturesNoires->map(fn ($m) => ['disciple_id' => null, 'ceinture_noire_id' => $m->id, 'p' => $m]));
            foreach ($people as $row) {
                $d = $row['p'];
                LicencePaiement::create([
                    'reference' => $reference,
                    'disciple_id' => $row['disciple_id'],
                    'ceinture_noire_id' => $row['ceinture_noire_id'],
                    'ligue_id' => $ligue->id,
                    'annee' => $annee,
                    'salle_id' => $d->salle_id,
                    'salle_nom' => $d->salle?->nom,
                    'montant' => $montant,
                    'mode_paiement' => $data['mode_paiement'],
                    'reference_paiement' => $data['reference_paiement'] ?? null,
                    'date_paiement' => $data['date_paiement'],
                    'created_by_user_id' => $user->id,
                ]);
            }
            ActivityLog::log(action: 'create', subject: 'LicencePaiement', subjectId: null,
                description: 'Reçu ' . $reference . ' : licence régionale ' . $annee . ' payée pour ' . $disciples->count() . ' disciple(s) et ' . $ceinturesNoires->count() . ' ceinture(s) noire(s)');

            return $reference;
        });

        if (!$reference) {
            return back()->with('error', __('messages.licences_regionales.nothing_to_pay'));
        }
        $count = LicencePaiement::where('reference', $reference)->count();

        // Encaissé depuis une sélection nationale de la ligue : retour à cette sélection.
        $selection = $request->integer('selection')
            ? SelectionNationale::where('ligue_id', $ligue->id)->find($request->integer('selection')) : null;
        $back = $selection ? redirect()->route('admin.selections.show', $selection)
            : redirect()->route('admin.licences-regionales.index', array_filter([
                'ligue' => $request->input('ligue'), 'annee' => $annee, 'salle' => $request->input('salle'),
            ]));

        return $back->with('success', __('messages.licences_regionales.paid', [
            'count' => $count, 'total' => number_format($count * $montant, 0, ',', ' '), 'reference' => $reference,
        ]))->with('licenceReceipt', route('admin.licences-regionales.receipt', $reference));
    }

    /** Reçu groupé (PDF A4) : la liste des disciples payés ensemble. */
    public function receipt(Request $request, string $reference)
    {
        $paiements = LicencePaiement::visibleTo($request->user())->where('reference', $reference)
            ->with(['disciple:id,prenom,nom,nom_complet,nmle', 'ceintureNoire:id,prenom,nom,nmle', 'ligue.federation', 'createdBy:id,name'])
            ->orderBy('salle_nom')->get()
            ->sortBy(fn ($p) => [$p->salle_nom, $p->personName()])->values();
        abort_if($paiements->isEmpty(), 404);

        $first = $paiements->first();
        $signature = Signature::whereNotNull('signature_data')->where('ligue_id', $first->ligue_id)
            ->where('role', 'ligue')->latest('id')->first();

        $pdf = Pdf::loadView('admin.licences-regionales.receipt_pdf', [
            'paiements' => $paiements,
            'first' => $first,
            'ligue' => $first->ligue,
            'total' => $paiements->sum('montant'),
            'salles' => $paiements->pluck('salle_nom')->filter()->unique()->values(),
            'signature' => $signature,
            'official' => LicenceController::OFFICIAL,
        ])->setPaper('a4');

        return $pdf->stream('recu-licences-' . $reference . '.pdf');
    }

    /** Annule un reçu saisi par erreur : ses disciples redeviennent « non payés ». */
    public function destroy(Request $request, string $reference): RedirectResponse
    {
        $query = LicencePaiement::visibleTo($request->user())->where('reference', $reference);
        $count = (clone $query)->count();
        abort_if($count === 0, 404);
        $query->delete();
        ActivityLog::log(action: 'delete', subject: 'LicencePaiement', subjectId: null,
            description: 'Reçu de licences régionales ' . $reference . ' annulé (' . $count . ' disciple(s))');

        return back()->with('success', __('messages.licences_regionales.cancelled', ['reference' => $reference, 'count' => $count]));
    }

    /** Ceintures noires du registre de la ligue (actives) : rattachées à la ligue ou à l'une de ses salles. */
    private function ceinturesNoires($user, Ligue $ligue)
    {
        return CeintureNoireManuelle::visibleTo($user)->whereNull('archived_at')
            ->where(fn ($q) => $q->where('ligue_id', $ligue->id)
                ->orWhereHas('salle', fn ($s) => $s->where('ligue_id', $ligue->id)));
    }

    /** Ligue concernée : celle du compte ligue ; fédération et superadmin choisissent (?ligue=). */
    private function ligue(Request $request, $ligues): Ligue
    {
        $own = $request->user()->scopeContext()['ligue_id'] ?? null;
        $id = $own ?: ($request->integer('ligue') ?: $ligues->first()?->id);
        $ligue = $id ? $ligues->firstWhere('id', (int) $id) : null;
        abort_unless($ligue, 403, __('messages.licences_regionales.no_ligue'));

        return $ligue;
    }

    private function annee(Request $request): int
    {
        $annee = $request->integer('annee') ?: now()->year;

        return max(2000, min(2100, $annee));
    }

    private function parseIds(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return collect($parts)->map(fn ($v) => (int) trim((string) $v))->filter()->unique()->values()->all();
    }
}
