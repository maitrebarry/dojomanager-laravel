<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CarteSallePaiement;
use App\Models\CarteSalleTarif;
use App\Models\Disciple;
use App\Models\Salle;
use App\Models\Signature;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Paiement des cartes de licence de la salle (comme les licences régionales, côté ligue) :
 * le maître fixe le tarif de l'année, encaisse par groupe de disciples avec un reçu groupé.
 * Une fois un tarif fixé, la carte de la salle ne s'imprime qu'une fois payée
 * (cf. LicenceController) ; sans tarif, elle reste gratuite.
 */
class CarteSalleController extends Controller
{
    public const MODES = LicenceRegionaleController::MODES;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:maitre');
    }

    public function index(Request $request): View
    {
        $salle = $this->salle($request);
        $annee = $this->annee($request);
        $tarif = CarteSalleTarif::montantFor($salle->id, $annee);
        $ids = $this->parseIds($request->query('ids'));

        $all = Disciple::active()->where('salle_id', $salle->id)
            ->with('grade:id,nom_grade')->orderBy('prenom')->orderBy('nom')
            ->get(['id', 'prenom', 'nom', 'nmle', 'date_naissance', 'telephone', 'grade_id', 'salle_id']);

        $paid = CarteSallePaiement::where('salle_id', $salle->id)->where('annee', $annee)
            ->orderBy('id')->get(['id', 'disciple_id', 'reference', 'date_paiement', 'montant'])
            ->groupBy('disciple_id');

        $statut = $request->query('statut');
        $text = mb_strtolower(trim((string) $request->query('q')));
        $disciples = $all
            ->when(!empty($ids), fn ($list) => $list->whereIn('id', $ids))
            ->when($statut === 'payes', fn ($list) => $list->filter(fn ($d) => $paid->has($d->id)))
            ->when($statut === 'impayes', fn ($list) => $list->reject(fn ($d) => $paid->has($d->id)))
            ->when($text !== '', fn ($list) => $list->filter(fn ($d) => str_contains(mb_strtolower($d->prenom . ' ' . $d->nom . ' ' . $d->nmle . ' ' . $d->telephone), $text)))
            ->values();

        $receipts = CarteSallePaiement::where('salle_id', $salle->id)->where('annee', $annee)
            ->selectRaw('reference, COUNT(*) AS nombre, SUM(montant) AS total, MAX(date_paiement) AS date_paiement, MAX(mode_paiement) AS mode_paiement')
            ->groupBy('reference')->orderByDesc('reference')->limit(30)->get();

        return view('admin.cartes-salle.index', [
            'salle' => $salle,
            'annee' => $annee,
            'tarif' => $tarif,
            'ids' => $ids,
            'disciples' => $disciples,
            'paid' => $paid,
            'totals' => ['total' => $all->count(), 'paid' => $all->filter(fn ($d) => $paid->has($d->id))->count()],
            'receipts' => $receipts,
            'modes' => self::MODES,
            'page_title' => __('messages.cartes_salle.title'),
        ]);
    }

    public function saveTarif(Request $request): RedirectResponse
    {
        $salle = $this->salle($request);
        $data = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'montant' => ['required', 'numeric', 'min:1'],
        ]);

        CarteSalleTarif::updateOrCreate(['salle_id' => $salle->id, 'annee' => $data['annee']], ['montant' => $data['montant']]);
        ActivityLog::log(action: 'update', subject: 'CarteSalleTarif', subjectId: $salle->id,
            description: 'Tarif de la carte de licence ' . $data['annee'] . ' (' . $salle->nom . ') : ' . $data['montant']);

        return back()->with('success', __('messages.cartes_salle.tarif_saved', [
            'annee' => $data['annee'], 'montant' => number_format((float) $data['montant'], 0, ',', ' '),
        ]));
    }

    /** Paiement groupé : un reçu pour tous les disciples cochés (pas encore payés cette année). */
    public function pay(Request $request): RedirectResponse
    {
        $user = $request->user();
        $salle = $this->salle($request);
        $data = $request->validate([
            'annee' => ['required', 'integer', 'min:2000', 'max:2100'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'mode_paiement' => ['required', 'in:' . implode(',', self::MODES)],
            'date_paiement' => ['required', 'date'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ], ['ids.required' => __('messages.cartes_salle.none_checked')]);

        $annee = (int) $data['annee'];
        $montant = CarteSalleTarif::montantFor($salle->id, $annee);
        if (!$montant) {
            return back()->with('error', __('messages.cartes_salle.no_tarif', ['annee' => $annee]));
        }

        $reference = DB::transaction(function () use ($user, $salle, $annee, $montant, $data) {
            // Verrou sur la salle : ni deux reçus au même numéro, ni deux paiements pour un disciple.
            Salle::whereKey($salle->id)->lockForUpdate()->first();

            $disciples = Disciple::active()->where('salle_id', $salle->id)->whereIn('id', $data['ids'])
                ->whereNotIn('id', CarteSallePaiement::paidDiscipleIds($salle->id, $annee, $data['ids']))->get(['id']);
            if ($disciples->isEmpty()) {
                return null;
            }

            $reference = CarteSallePaiement::nextReference($salle->id, $annee);
            foreach ($disciples as $d) {
                CarteSallePaiement::create([
                    'reference' => $reference, 'disciple_id' => $d->id, 'salle_id' => $salle->id, 'annee' => $annee,
                    'montant' => $montant, 'mode_paiement' => $data['mode_paiement'],
                    'reference_paiement' => $data['reference_paiement'] ?? null, 'date_paiement' => $data['date_paiement'],
                    'created_by_user_id' => $user->id,
                ]);
            }
            ActivityLog::log(action: 'create', subject: 'CarteSallePaiement', subjectId: null,
                description: 'Reçu ' . $reference . ' : carte de licence ' . $annee . ' payée pour ' . $disciples->count() . ' disciple(s)');

            return $reference;
        });

        if (!$reference) {
            return back()->with('error', __('messages.cartes_salle.nothing_to_pay'));
        }
        $count = CarteSallePaiement::where('reference', $reference)->count();

        return redirect()->route('admin.cartes-salle.index', ['annee' => $annee])
            ->with('success', __('messages.cartes_salle.paid', [
                'count' => $count, 'total' => number_format($count * $montant, 0, ',', ' '), 'reference' => $reference,
            ]))->with('carteReceipt', route('admin.cartes-salle.receipt', $reference));
    }

    /** Reçu groupé (PDF A4). */
    public function receipt(Request $request, string $reference)
    {
        $salle = $this->salle($request);
        $paiements = CarteSallePaiement::where('salle_id', $salle->id)->where('reference', $reference)
            ->with(['disciple:id,prenom,nom,nmle', 'createdBy:id,name'])->get()
            ->sortBy(fn ($p) => [$p->disciple?->prenom, $p->disciple?->nom])->values();
        abort_if($paiements->isEmpty(), 404);

        $pdf = Pdf::loadView('admin.cartes-salle.receipt_pdf', [
            'paiements' => $paiements,
            'first' => $paiements->first(),
            'salle' => $salle->load('ligue.federation'),
            'total' => $paiements->sum('montant'),
            'signature' => Signature::whereNotNull('signature_data')->where('salle_id', $salle->id)->latest('id')->first(),
            'official' => LicenceController::OFFICIAL,
        ])->setPaper('a4');

        return $pdf->stream('recu-cartes-' . $reference . '.pdf');
    }

    /** Annule un reçu saisi par erreur : ses disciples redeviennent « non payés ». */
    public function destroy(Request $request, string $reference): RedirectResponse
    {
        $salle = $this->salle($request);
        $query = CarteSallePaiement::where('salle_id', $salle->id)->where('reference', $reference);
        $count = (clone $query)->count();
        abort_if($count === 0, 404);
        $query->delete();
        ActivityLog::log(action: 'delete', subject: 'CarteSallePaiement', subjectId: null,
            description: 'Reçu de cartes de licence ' . $reference . ' annulé (' . $count . ' disciple(s))');

        return back()->with('success', __('messages.cartes_salle.cancelled', ['reference' => $reference, 'count' => $count]));
    }

    private function salle(Request $request): Salle
    {
        $salle = $request->user()->salle;
        abort_unless($salle, 403, __('messages.cartes_salle.no_salle'));

        return $salle;
    }

    private function annee(Request $request): int
    {
        return max(2000, min(2100, $request->integer('annee') ?: now()->year));
    }

    private function parseIds(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return collect($parts)->map(fn ($v) => (int) trim((string) $v))->filter()->unique()->values()->all();
    }
}
