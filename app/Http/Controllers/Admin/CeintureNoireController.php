<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\AuthorizesScope;
use App\Http\Controllers\Controller;
use App\Models\CeintureNoireManuelle;
use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\User;
use App\Models\ActivityLog;
use App\Models\Maitre;
use App\Services\Competition\KnownAthletes;
use App\Services\UserService;
use App\Support\CeintureNoirePersonne;
use App\Support\DiscipleDuplicates;
use App\Support\ImageOrientation;
use Illuminate\Support\Facades\DB;
use App\Support\MatriculeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CeintureNoireController extends Controller
{
    use AuthorizesScope;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:federation,ligue'); // App.jsx : ceintures noires réservées ADMIN/LIGUE
        $this->middleware('permission:CEINTURESNOIRES_READ')->only(['index']);
        $this->middleware('permission:CEINTURESNOIRES_CREATE')->only(['create', 'store']);
        $this->middleware('permission:CEINTURESNOIRES_UPDATE')->only(['edit', 'update', 'editMaitre', 'updateMaitre', 'merge', 'makeMaitre']);
        $this->middleware('permission:CEINTURESNOIRES_DELETE')->only(['destroy']);
    }

    /**
     * Liste combinée des ceintures noires : disciples au grade DAN + saisies manuelles.
     */
    public function index(Request $request): View
    {
        $search = $request->query('search');

        // Tous les disciples du périmètre : pour reconnaître un athlète déjà enregistré
        // derrière une saisie manuelle ou un compte maître (même personne).
        $allDisciples = Disciple::active()->visibleTo($request->user())
            ->with(['grade:id,nom_grade,type_grade', 'salle:id,nom'])
            ->get(['id', 'prenom', 'nom', 'nom_complet', 'date_naissance', 'telephone', 'salle_id', 'grade_id']);
        $maitreAccounts = User::query()->visibleTo($request->user())->where('role', 'maitre')
            ->with('salle:id,nom')->get(['id', 'name', 'salle_id', 'disciple_id', 'date_naissance']);
        // Disciple → compte maître de la même personne (lien explicite, sinon même nom).
        $maitreOf = function (Disciple $d) use ($maitreAccounts) {
            return $maitreAccounts->first(fn ($u) => $u->disciple_id === $d->id)
                ?? $maitreAccounts->first(fn ($u) => !$u->disciple_id && CeintureNoirePersonne::isSamePerson($d, CeintureNoirePersonne::userKey($u), $u->date_naissance));
        };

        $disciplesDan = Disciple::active()
            ->visibleTo($request->user())
            ->whereHas('grade', fn ($q) => $q->where('type_grade', 'DAN'))
            ->with(['grade:id,nom_grade', 'salle:id,nom'])
            ->when($search, fn ($q) => $q->where('nom_complet', 'like', "%{$search}%"))
            ->get()
            ->map(function ($d) use ($maitreOf) {
                $maitre = $maitreOf($d);

                return (object) [
                    'origine' => 'DISCIPLE',
                    'id' => $d->id,
                    'full_name' => $d->full_name,
                    'sexe' => $d->sexe,
                    'grade_nom' => $d->grade?->nom_grade,
                    'salle_nom' => $d->salle?->nom,
                    'editable' => false,
                    'edit_maitre_url' => $maitre ? route('admin.ceintures-noires.maitres.edit', $maitre) : null,
                    'maitre_user_id' => $maitre?->id,
                    'maitre_de' => $maitre?->salle?->nom,
                    'match' => null,
                    'can_make_maitre' => !$maitre,
                    'telephone' => $d->telephone,
                ];
            });

        $manuelles = CeintureNoireManuelle::active()
            ->visibleTo($request->user())
            ->with(['grade:id,nom_grade', 'salle:id,nom'])
            ->when($search, fn ($q) => $q->where(fn ($s) => $s->where('nom', 'like', "%{$search}%")->orWhere('prenom', 'like', "%{$search}%")))
            ->get()
            ->map(function ($m) use ($allDisciples) {
                // Déjà enregistré comme disciple (athlète) : à fusionner plutôt qu'à garder en double.
                $match = CeintureNoirePersonne::matchDisciple($allDisciples, DiscipleDuplicates::nameKey($m->prenom, $m->nom), $m->date_naissance);

                return (object) [
                    'origine' => 'MANUELLE',
                    'id' => $m->id,
                    'full_name' => $m->full_name,
                    'sexe' => $m->sexe,
                    'grade_nom' => $m->grade?->nom_grade,
                    'salle_nom' => $m->salle?->nom,
                    'editable' => true,
                    'edit_maitre_url' => null,
                    'maitre_user_id' => null,
                    'maitre_de' => null,
                    'match' => $match ? ['id' => $match->id, 'name' => $match->full_name, 'salle' => $match->salle?->nom, 'grade' => $match->grade?->nom_grade] : null,
                    'can_make_maitre' => !$match,
                    'telephone' => $m->telephone,
                ];
            });

        // Maîtres / responsables de ligue / fédération : leur grade personnel n'est
        // jamais un Disciple (ils gèrent une structure, ils n'en sont pas membres) —
        // on les inclut ici dès qu'ils détiennent un grade DAN ET ont eux-mêmes une
        // salle rattachée (users.salle_id) : un responsable de ligue/fédération sans
        // salle personnelle n'est pas encore « maître responsable ».
        $gestionnairesDan = User::query()
            ->visibleTo($request->user())
            ->whereIn('role', User::TENANT_ROLES)
            ->whereHas('salle')
            ->whereHas('grade', fn ($q) => $q->where('type_grade', 'DAN'))
            ->with(['grade:id,nom_grade', 'salle:id,nom'])
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->get()
            ->map(fn (User $u) => (object) [
                'origine' => 'GESTIONNAIRE',
                'id' => $u->id,
                'full_name' => $u->name,
                'sexe' => null,
                'grade_nom' => $u->grade?->nom_grade,
                'salle_nom' => $u->salle?->nom,
                'editable' => false,
                // Pas de Disciple/CeintureNoireManuelle à modifier : seules les
                // informations de licence (naissance/adresse/matricule) du compte
                // maître/responsable lui-même sont éditables, via un écran dédié.
                'edit_maitre_url' => route('admin.ceintures-noires.maitres.edit', $u),
                'maitre_user_id' => $u->id,
                'maitre_de' => null,
                'match' => null,
                'can_make_maitre' => false,
                'telephone' => $u->phone,
            ])
            // Un maître déjà présent comme disciple ceinture noire (athlète) n'est compté qu'une fois.
            ->reject(fn ($row) => $disciplesDan->contains(fn ($d) => $d->maitre_user_id === $row->id));

        $ceinturesNoires = $disciplesDan->concat($manuelles)->concat($gestionnairesDan)->sortBy('full_name')->values();

        return view('admin.ceintures-noires.index', [
            'ceinturesNoires' => $ceinturesNoires,
            // Salles proposées pour « Faire maître de salle » : sans compte maître d'abord.
            'sallesMaitre' => Salle::visibleTo($request->user())->with('maitreUser:id,salle_id,name')->orderBy('nom')->get(['id', 'nom', 'ligue_id'])
                ->reject(fn ($s) => $s->isSansSalle())->sortBy(fn ($s) => $s->maitreUser ? 1 : 0)->values(),
            'canCreateAccount' => $request->user()->hasPermission('UTILISATEUR_CREATE'),
            'page_title' => __('messages.ceintures_noires.title'),
        ]);
    }

    public function create(): View
    {
        return view('admin.ceintures-noires.create', array_merge($this->formData(), [
            'ceintureNoire' => new CeintureNoireManuelle(),
            'page_title' => __('messages.ceintures_noires.add'),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('ceintures-noires', 'public');
            ImageOrientation::fixPhoto(Storage::disk('public')->path($data['photo_path']));
        }

        // Matricule attribué automatiquement (jamais saisi à la main) : préfixe de
        // ligue + compteur séquentiel, cf. MatriculeGenerator.
        $data['nmle'] = MatriculeGenerator::nextForLigue(
            !empty($data['ligue_id']) ? Ligue::find($data['ligue_id']) : null
        );

        CeintureNoireManuelle::create($data);

        return redirect()->route('admin.ceintures-noires.index')
            ->with('success', __('messages.ceintures_noires.created'));
    }

    public function edit(CeintureNoireManuelle $ceintures_noire): View
    {
        $this->guardScope($ceintures_noire);

        return view('admin.ceintures-noires.edit', array_merge($this->formData(), [
            'ceintureNoire' => $ceintures_noire,
            'page_title' => __('messages.ceintures_noires.edit'),
        ]));
    }

    public function update(Request $request, CeintureNoireManuelle $ceintures_noire): RedirectResponse
    {
        $this->guardScope($ceintures_noire);
        $data = $this->validateData($request);

        if ($request->hasFile('photo')) {
            if ($ceintures_noire->photo_path && Storage::disk('public')->exists($ceintures_noire->photo_path)) {
                Storage::disk('public')->delete($ceintures_noire->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('ceintures-noires', 'public');
            ImageOrientation::fixPhoto(Storage::disk('public')->path($data['photo_path']));
        }

        $ceintures_noire->update($data);

        return redirect()->route('admin.ceintures-noires.index')
            ->with('success', __('messages.ceintures_noires.updated'));
    }

    public function destroy(CeintureNoireManuelle $ceintures_noire): RedirectResponse
    {
        $this->guardScope($ceintures_noire);

        if ($ceintures_noire->photo_path && Storage::disk('public')->exists($ceintures_noire->photo_path)) {
            Storage::disk('public')->delete($ceintures_noire->photo_path);
        }

        $ceintures_noire->delete();

        return redirect()->route('admin.ceintures-noires.index')
            ->with('success', __('messages.ceintures_noires.deleted'));
    }

    /**
     * Modifie les informations de licence (naissance/adresse/matricule) d'un maître
     * ou responsable de ligue/fédération — jamais son nom/rôle/grade, gérés ailleurs
     * (gestion des utilisateurs). Le matricule est attribué automatiquement, une
     * seule fois, à la première modification.
     */
    public function editMaitre(User $maitre): View
    {
        $this->guardTenantUser($maitre);

        return view('admin.ceintures-noires.edit-maitre', [
            'maitre' => $maitre,
            'page_title' => __('messages.ceintures_noires.edit_manager'),
        ]);
    }

    public function updateMaitre(Request $request, User $maitre): RedirectResponse
    {
        $this->guardTenantUser($maitre);

        $data = $request->validate([
            'date_naissance' => ['nullable', 'date'],
            'date_lieu_naissance' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($maitre->matricule)) {
            $data['matricule'] = MatriculeGenerator::nextForLigue($maitre->ligue ?? $maitre->salle?->ligue);
        }

        $maitre->update($data);

        return redirect()->route('admin.ceintures-noires.index')
            ->with('success', __('messages.ceintures_noires.updated'));
    }

    /** Réunit une saisie manuelle dans la fiche du disciple qui est la même personne (athlète). */
    public function merge(Request $request, CeintureNoireManuelle $ceintures_noire): RedirectResponse
    {
        $this->guardScope($ceintures_noire);
        $data = $request->validate(['disciple_id' => ['required', 'integer']]);
        $disciple = Disciple::active()->visibleTo($request->user())->findOrFail($data['disciple_id']);
        if (!CeintureNoirePersonne::isSamePerson($disciple, DiscipleDuplicates::nameKey($ceintures_noire->prenom, $ceintures_noire->nom), $ceintures_noire->date_naissance)) {
            return back()->with('error', __('messages.ceintures_noires.merge_not_same'));
        }

        CeintureNoirePersonne::mergeIntoDisciple($ceintures_noire, $disciple);
        ActivityLog::log(action: 'update', subject: 'Disciple', subjectId: $disciple->id,
            description: 'Ceinture noire saisie à la main (#' . $ceintures_noire->id . ') réunie dans le disciple ' . $disciple->full_name);

        return back()->with('success', __('messages.ceintures_noires.merged', ['name' => $disciple->full_name]));
    }

    /**
     * Fait d'une ceinture noire (disciple athlète ou saisie manuelle) le maître d'une salle,
     * existante ou nouvelle : fiche maître de la salle et, au choix, compte de connexion
     * (identifiant : son téléphone). Le compte d'un athlète reste relié à sa fiche de disciple.
     */
    public function makeMaitre(Request $request, UserService $users): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'kind' => ['required', 'in:disciple,manuelle'],
            'id' => ['required', 'integer'],
            'salle_id' => ['nullable', 'integer', 'required_without:salle_nom'],
            'salle_nom' => ['nullable', 'string', 'max:140', 'required_without:salle_id'],
            'salle_mere_id' => ['nullable', 'integer'],
            'telephone' => ['nullable', 'string', 'max:20', 'required_if:compte,1'],
            'compte' => ['nullable', 'boolean'],
        ], ['telephone.required_if' => __('messages.pratiquants.maitre_phone_required')]);
        $withAccount = !empty($data['compte']) && $user->hasPermission('UTILISATEUR_CREATE');

        $person = $data['kind'] === 'disciple'
            ? Disciple::active()->visibleTo($user)->with(['grade', 'salle.ligue'])->findOrFail($data['id'])
            : CeintureNoireManuelle::active()->visibleTo($user)->with(['grade', 'salle.ligue', 'ligue'])->findOrFail($data['id']);
        $name = trim($person->prenom . ' ' . $person->nom);
        $ligue = Ligue::find($user->scopeContext()['ligue_id'] ?? null)
            ?? $person->salle?->ligue ?? ($person instanceof CeintureNoireManuelle ? $person->ligue : null);

        if (!empty($data['salle_id'])) {
            $salle = Salle::visibleTo($user)->findOrFail($data['salle_id']);
        } else {
            abort_unless($ligue, 422, __('messages.ceintures_noires.maitre_no_ligue'));
            $key = KnownAthletes::clubKey($data['salle_nom']);
            if ($existing = Salle::where('ligue_id', $ligue->id)->get()->first(fn ($s) => KnownAthletes::clubKey($s->nom) === $key)) {
                return back()->withInput()->with('error', __('messages.pratiquants.salle_exists', ['salle' => $existing->nom]));
            }
            $salle = null;
        }
        // Salle mère (facultative) : de la même ligue, et jamais la salle elle-même ni une de ses dérivées.
        $mere = !empty($data['salle_mere_id']) ? Salle::visibleTo($user)->findOrFail($data['salle_mere_id']) : null;
        if ($mere && ($salle && in_array($mere->id, $salle->descendantIds(), true) || $mere->ligue_id !== ($salle?->ligue_id ?? $ligue?->id))) {
            return back()->with('error', __('messages.ceintures_noires.maitre_bad_mere'));
        }
        if ($withAccount && $salle?->maitreUser()->exists()) {
            return back()->with('error', __('messages.ceintures_noires.maitre_taken', ['salle' => $salle->nom, 'name' => $salle->maitreUser->name]));
        }

        $password = (string) random_int(100000, 999999);
        $salle = DB::transaction(function () use ($salle, $mere, $data, $ligue, $person, $name, $withAccount, $password, $users) {
            $salle ??= Salle::create(['nom' => trim($data['salle_nom']), 'ligue_id' => $ligue->id, 'active' => true]);
            if ($mere) {
                $salle->update(['salle_mere_id' => $mere->id]);
            }
            $maitre = $salle->maitre ?? new Maitre();
            $maitre->fill(['nom_complet' => $name, 'telephone' => $data['telephone'] ?? $person->telephone, 'grade' => $person->grade?->nom_grade])->save();
            $salle->update(['maitre_id' => $maitre->id]);

            if ($withAccount) {
                $photo = $person instanceof Disciple ? $person->photo : $person->photo_path;
                $users->create([
                    'name' => $name,
                    'phone' => $data['telephone'],
                    'password' => $password,
                    'role' => 'maitre',
                    'status' => 'active',
                    'salle_id' => $salle->id,
                    'ligue_id' => $salle->ligue_id,
                    'federation_id' => $salle->ligue?->federation_id,
                    'grade_id' => $person->grade_id,
                    'disciple_id' => $person instanceof Disciple ? $person->id : null,
                    'date_naissance' => $person->date_naissance,
                    'date_lieu_naissance' => $person->date_lieu_naissance,
                    'adresse' => $person->adresse,
                    // Même matricule que sur sa fiche, s'il n'est pas déjà pris par un autre compte.
                    'matricule' => $person->nmle && !User::where('matricule', $person->nmle)->exists() ? $person->nmle : null,
                    'avatar' => $this->copyPhoto($photo),
                ]);
                // La saisie manuelle est remplacée par le compte (le disciple, lui, reste : c'est l'athlète).
                if ($person instanceof CeintureNoireManuelle) {
                    DB::table('cotisations_annuelles_ceintures_noires')->where('origine', 'MANUELLE')->where('source_id', $person->id)->delete();
                    $person->update(['archived_at' => now()]);
                }
            }

            return $salle;
        });

        ActivityLog::log(action: 'update', subject: 'Salle', subjectId: $salle->id,
            description: "Ceinture noire {$name} faite maître de {$salle->nom}" . ($mere ? " (salle dérivée de {$mere->nom})" : '') . ($withAccount ? ' (compte créé)' : ''));

        $redirect = back()->with('success', __('messages.pratiquants.maitre_saved', ['name' => $name, 'salle' => $salle->nom]));

        return $withAccount ? $redirect->with('maitre_account', __('messages.pratiquants.maitre_account', ['name' => $name, 'phone' => $data['telephone'], 'password' => $password])) : $redirect;
    }

    /** Copie la photo de la fiche pour le compte (le compte peut la remplacer sans toucher à la fiche). */
    private function copyPhoto(?string $path): ?string
    {
        if (!$path || str_starts_with($path, 'http') || !Storage::disk('public')->exists($path)) {
            return null;
        }
        $copy = 'users/avatars/' . uniqid('cn_') . '.' . (pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg');
        Storage::disk('public')->copy($path, $copy);

        return $copy;
    }

    /** 403 si le compte n'est pas un maître/responsable dans le périmètre de l'utilisateur. */
    private function guardTenantUser(User $maitre): void
    {
        abort_unless(in_array($maitre->role instanceof \App\Shared\Enums\UserRole ? $maitre->role->value : (string) $maitre->role, User::TENANT_ROLES, true), 404);

        abort_unless(
            User::query()->visibleTo(request()->user())->whereKey($maitre->getKey())->exists(),
            403,
            __('messages.out_of_scope')
        );
    }

    private function formData(): array
    {
        $user = request()->user();

        return [
            'grades' => Grade::visibleTo($user)->where('type_grade', 'DAN')->orderBy('niveau')->get(['id', 'nom_grade', 'ceinture']),
            'federations' => Federation::visibleTo($user)->orderBy('nom')->get(['id', 'nom']),
            'ligues' => Ligue::visibleTo($user)->orderBy('nom')->get(['id', 'nom']),
            'salles' => Salle::visibleTo($user)->orderBy('nom')->get(['id', 'nom']),
        ];
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'prenom' => ['required', 'string', 'max:120'],
            'sexe' => ['nullable', 'in:M,F'],
            'date_naissance' => ['nullable', 'date'],
            'date_lieu_naissance' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'grade_id' => ['required', 'exists:grades,id'],
            'federation_id' => ['required', 'exists:federations,id'],
            'ligue_id' => ['nullable', 'exists:ligues,id'],
            'salle_id' => ['nullable', 'exists:salles,id'],
            'date_obtention_grade' => ['required', 'date'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
    }
}
