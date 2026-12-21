<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Courrier;
use App\Models\Ligue;
use App\Support\ImageCarte;
use App\Support\LettreModeles;
use App\Support\RegistreCourrier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Courrier de la ligue : la ligue rédige ses lettres à partir d'un modèle (demande d'audience,
 * de soutien, invitation, remerciement, lettre libre), puis les imprime signées par son président
 * (signature et cachet de la ligue). Numéro automatique du registre des documents sortants.
 */
class CourrierController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
    }

    public function index(Request $request): View
    {
        $ligue = $this->ligue($request);

        return view('admin.courriers.index', [
            'ligue' => $ligue,
            'courriers' => Courrier::where('ligue_id', $ligue->id)->orderByDesc('date_courrier')->orderByDesc('id')->get(),
            'modeles' => LettreModeles::all($ligue),
            'canEdit' => ! $request->user()->isReadOnly(),
            'page_title' => __('messages.courriers.title'),
        ]);
    }

    public function create(Request $request): View
    {
        $ligue = $this->ligue($request);
        $this->guardEdit($request);
        $modeles = LettreModeles::all($ligue);
        $key = array_key_exists((string) $request->query('modele'), $modeles) ? $request->query('modele') : 'libre';
        $m = $modeles[$key];

        return view('admin.courriers.form', [
            'ligue' => $ligue,
            'courrier' => new Courrier([
                'modele' => $key, 'expediteur' => LettreModeles::expediteur($ligue), 'destinataire' => $m['destinataire'],
                'objet' => $m['objet'], 'corps' => $m['corps'], 'ampliations' => $m['ampliations'],
                'fait_a' => LettreModeles::title($ligue->region), 'date_courrier' => now(),
            ]),
            'modeleLabel' => $m['label'],
            'nextNumero' => RegistreCourrier::next($ligue, now()->year),
            'page_title' => __('messages.courriers.new') . ' · ' . $m['label'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ligue = $this->ligue($request);
        $this->guardEdit($request);
        $data = $this->validated($request, $ligue);

        $courrier = DB::transaction(function () use ($ligue, $data, $request) {
            Ligue::whereKey($ligue->id)->lockForUpdate()->first(); // deux postes : pas le même numéro
            $numero = RegistreCourrier::next($ligue, (int) substr($data['date_courrier'], 0, 4));

            return Courrier::create($data + ['ligue_id' => $ligue->id, 'numero' => $numero, 'created_by_user_id' => $request->user()->id]);
        });
        ActivityLog::log(action: 'create', subject: 'Courrier', subjectId: $courrier->id,
            description: 'Lettre ' . $courrier->numero . ' : ' . $courrier->objet);

        return redirect()->route('admin.courriers.index')
            ->with('success', __('messages.courriers.saved', ['numero' => $courrier->numero]))
            ->with('courrierPdf', route('admin.courriers.pdf', $courrier));
    }

    public function edit(Request $request, Courrier $courrier): View
    {
        $ligue = $this->ligue($request);
        $this->guardEdit($request);
        abort_unless($courrier->ligue_id === $ligue->id, 404);

        return view('admin.courriers.form', [
            'ligue' => $ligue,
            'courrier' => $courrier,
            'modeleLabel' => LettreModeles::all($ligue)[$courrier->modele]['label'] ?? '',
            'nextNumero' => $courrier->numero,
            'page_title' => __('messages.courriers.edit') . ' · ' . $courrier->numero,
        ]);
    }

    public function update(Request $request, Courrier $courrier): RedirectResponse
    {
        $ligue = $this->ligue($request);
        $this->guardEdit($request);
        abort_unless($courrier->ligue_id === $ligue->id, 404);
        $courrier->update($this->validated($request, $ligue)); // le numéro ne change pas

        return redirect()->route('admin.courriers.index')
            ->with('success', __('messages.courriers.saved', ['numero' => $courrier->numero]))
            ->with('courrierPdf', route('admin.courriers.pdf', $courrier));
    }

    public function destroy(Request $request, Courrier $courrier): RedirectResponse
    {
        $ligue = $this->ligue($request);
        $this->guardEdit($request);
        abort_unless($courrier->ligue_id === $ligue->id, 404);
        $courrier->delete();
        ActivityLog::log(action: 'delete', subject: 'Courrier', subjectId: $courrier->id,
            description: 'Lettre ' . $courrier->numero . ' supprimée');

        return back()->with('success', __('messages.courriers.deleted', ['numero' => $courrier->numero]));
    }

    public function pdf(Request $request, Courrier $courrier)
    {
        abort_unless(Courrier::visibleTo($request->user())->whereKey($courrier->id)->exists(), 403, __('messages.out_of_scope'));
        $ligue = $courrier->ligue()->with('federation')->first();

        $pdf = Pdf::loadView('admin.courriers.pdf', [
            'courrier' => $courrier,
            'ligue' => $ligue,
            'president' => $ligue->presidentName(),
            'official' => LicenceController::OFFICIAL,
            'signature' => ImageCarte::fromPath($ligue->signature_president, ImageCarte::SIGNATURE),
            'cachet' => ImageCarte::fromPath($ligue->cachet, ImageCarte::SIGNATURE),
        ])->setPaper('a4');

        return $pdf->stream('lettre-' . \Illuminate\Support\Str::slug($courrier->numero . '-' . $courrier->objet) . '.pdf');
    }

    private function validated(Request $request, Ligue $ligue): array
    {
        return $request->validate([
            'modele' => ['required', Rule::in(array_keys(LettreModeles::all($ligue)))],
            'expediteur' => ['required', 'string', 'max:255'],
            'destinataire' => ['required', 'string', 'max:500'],
            'objet' => ['required', 'string', 'max:255'],
            'references' => ['nullable', 'string', 'max:1000'],
            'pieces_jointes' => ['nullable', 'string', 'max:1000'],
            'corps' => ['required', 'string', 'max:20000'],
            'ampliations' => ['nullable', 'string', 'max:1000'],
            'fait_a' => ['nullable', 'string', 'max:80'],
            'date_courrier' => ['required', 'date'],
        ]);
    }

    /** Le courrier est celui de la ligue du compte (compte ligue) ; le superadmin choisit (?ligue=). */
    private function ligue(Request $request): Ligue
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role->value ?? $user->role));
        $own = $role === 'ligue' ? ($user->scopeContext()['ligue_id'] ?? null) : null;
        $id = $own ?: ($user->isSuperAdmin() ? ($request->integer('ligue') ?: Ligue::orderBy('id')->value('id')) : null);
        $ligue = $id ? Ligue::find($id) : null;
        abort_unless($ligue, 403, __('messages.out_of_scope'));

        return $ligue;
    }

    private function guardEdit(Request $request): void
    {
        abort_if($request->user()->isReadOnly(), 403);
    }
}
