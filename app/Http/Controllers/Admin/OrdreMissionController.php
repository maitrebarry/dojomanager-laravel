<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SelectionNationale;
use App\Models\User;
use App\Support\Discipline;
use App\Support\ImageCarte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ordre de mission de la délégation d'une sélection nationale : la ligue le remplit (numéro,
 * objet, destination, dates, références des lettres reçues, prise en charge…), puis l'imprime
 * signé par son président, avec la liste nominative des sélectionnés et de l'encadrement jointe.
 */
class OrdreMissionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
    }

    /** Enregistre l'ordre de mission puis ouvre le PDF. */
    public function save(Request $request, SelectionNationale $selection): RedirectResponse
    {
        $user = $request->user();
        $this->guard($selection, $user);
        abort_unless($this->isLigueOf($selection, $user) && ! $user->isReadOnly(), 403);

        $data = $request->validate([
            'references' => ['nullable', 'string', 'max:1000'],
            'objet' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:180'],
            'date_depart' => ['required', 'date'],
            'date_retour' => ['required', 'date', 'after_or_equal:date_depart'],
            'chef' => ['nullable', 'string', 'max:160'],
            'transport' => ['nullable', 'string', 'max:160'],
            'prise_en_charge' => ['nullable', 'string', 'max:500'],
            'fait_a' => ['nullable', 'string', 'max:80'],
            'date_signature' => ['required', 'date'],
        ]);
        // Numéro automatique : attribué au premier enregistrement, puis gardé.
        \Illuminate\Support\Facades\DB::transaction(function () use ($selection, $data) {
            \App\Models\Ligue::whereKey($selection->ligue_id)->lockForUpdate()->first(); // deux postes : pas le même numéro
            $numero = $selection->fresh()->ordre_mission['numero'] ?? null;
            $data['numero'] = $numero ?: SelectionNationale::nextMissionNumero($selection->ligue, (int) substr($data['date_signature'], 0, 4));
            $selection->update(['ordre_mission' => $data]);
        });
        ActivityLog::log(action: 'update', subject: 'SelectionNationale', subjectId: $selection->id,
            description: 'Ordre de mission de la sélection « ' . $selection->titre . ' » enregistré');

        return redirect()->route('admin.selections.mission', $selection);
    }

    /** PDF : l'ordre de mission (page 1) et la liste nominative jointe. */
    public function pdf(Request $request, SelectionNationale $selection)
    {
        $this->guard($selection, $request->user());
        $selection->load(['ligue.federation', 'competition', 'athletes.salle', 'delegues']);
        $profile = Discipline::forFederation($selection->federation);
        $ligue = $selection->ligue;

        $delegation = $selection->delegues->sortBy(fn ($d) => [$d->fonctionRank(), $d->nom, $d->prenom])->values();
        // Athlètes : combat puis formes, titulaires puis remplaçants, par catégorie.
        $athletes = $selection->athletes
            ->sortBy(fn ($a) => [$a->isForme() ? 1 : 0, $a->statut === 'remplacant' ? 1 : 0, (string) $a->groupe, (string) $a->sexe, $a->weightSort(), $a->nom])
            ->values();

        // Président de la ligue : son nom sous la signature.
        $president = $ligue->presidentName();

        $pdf = Pdf::loadView('admin.selections.ordre-mission', [
            'selection' => $selection,
            'ligue' => $ligue,
            'mission' => $selection->ordreMission(),
            'delegation' => $delegation,
            'athletes' => $athletes,
            'formsLabel' => $profile['forms']['label'],
            'discipline' => $profile,
            'president' => $president,
            'official' => LicenceController::OFFICIAL,
            'signature' => ImageCarte::fromPath($ligue->signature_president, ImageCarte::SIGNATURE),
            'cachet' => ImageCarte::fromPath($ligue->cachet, ImageCarte::SIGNATURE),
        ])->setPaper('a4');

        return $pdf->stream('ordre-de-mission-' . \Illuminate\Support\Str::slug($ligue->nom . '-' . $selection->titre) . '.pdf');
    }

    private function guard(SelectionNationale $selection, $user): void
    {
        abort_unless(SelectionNationale::visibleTo($user)->whereKey($selection->id)->exists(), 403, __('messages.out_of_scope'));
        // Un brouillon reste à la ligue.
        abort_if(! $this->isLigueOf($selection, $user) && $selection->statut === 'brouillon', 403, __('messages.out_of_scope'));
    }

    private function isLigueOf(SelectionNationale $selection, $user): bool
    {
        $role = strtolower((string) ($user->role->value ?? $user->role));

        return $user->isSuperAdmin() || ($role === 'ligue' && (int) ($user->scopeContext()['ligue_id'] ?? 0) === (int) $selection->ligue_id);
    }
}
