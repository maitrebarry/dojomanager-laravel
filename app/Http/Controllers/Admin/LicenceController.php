<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CeintureNoireManuelle;
use App\Models\Disciple;
use App\Models\Grade;
use App\Models\LicencePaiement;
use App\Models\Signature;
use App\Models\User;
use App\Support\Discipline;
use App\Support\ImageCarte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Génération des cartes de licence, calquées à l'identique sur licence_regionale_tkd :
 *   - maître (salle)       → planche de cartes 86×54mm (admin/cartes/planches/imprimer)
 *   - ligue / fédération   → maquette pliable A4 « Kieup » (admin/cartes → Maquette Kieup)
 * Le libellé de licence s'adapte au rôle : LICENCE / LICENCE RÉGIONALE / LICENCE FÉDÉRALE.
 * Les disciples sont filtrés par le périmètre de l'utilisateur (visibleTo).
 */
class LicenceController extends Controller
{
    /**
     * Valeurs officielles par défaut (reprises de CardSettings de licence_regionale_tkd).
     * Public : réutilisé par d'autres documents officiels (ex. liste des candidats au
     * passage de grade dans DiscipleGradeController).
     */
    public const OFFICIAL = [
        'ministry' => "Ministère de la Jeunesse et des Sports chargé de l'Instruction Civique et de la Construction Citoyenne",
        'federation' => 'Fédération Malienne de Taekwondo',
        'motto' => 'Courtoisie - Loyauté - Persévérance - Maîtrise de soi - Combativité - Discipline',
    ];

    /**
     * Modèles de la planche de licences de la salle (choisis par le maître, mémorisés pour la
     * salle) : une carte de club, volontairement différente de la licence régionale de la ligue.
     */
    public const PLANCHE_MODELES = ['elegant', 'vagues', 'prestige', 'moderne'];

    public function __construct()
    {
        // Le lien de partage (signé, 7 jours) s'ouvre sans compte : c'est un tiers qui imprime.
        $this->middleware('auth')->except('shared');
        $this->middleware('admin')->except('shared');
    }

    /**
     * Atelier des cartes de licence (comme les cartes scolaires et les bulletins de KalanNet) :
     * choix du modèle, choix des disciples, puis génération du PDF dans la page avec une barre
     * de progression, téléchargement, impression ou envoi à un tiers.
     */
    public function atelier(Request $request): View
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role->value ?? $user->role));
        $isSalle = $role === 'maitre';
        $ids = $this->parseIds($request->query('ids'));
        $userIds = $this->parseIds($request->query('user_ids'));
        $manuelleIds = $this->parseIds($request->query('manuelle_ids'));

        $salles = $isSalle ? collect() : \App\Models\Salle::visibleTo($user)->orderBy('nom')->get(['id', 'nom']);
        $salleId = $isSalle ? (int) $user->salle_id : (int) $request->query('salle_id');

        $disciples = Disciple::query()->active()->visibleTo($user)
            ->with(['grade:id,nom_grade', 'salle:id,nom'])
            ->when($ids, fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->where('salle_id', $salleId ?: 0))
            ->orderBy('nom')->orderBy('prenom')
            ->get(['id', 'nom', 'prenom', 'nmle', 'grade_id', 'salle_id', 'photo']);

        // Licence régionale : seules les licences payées de l'année s'impriment.
        $ligueId = $user->scopeContext()['ligue_id'] ?? null;
        $paid = ($role === 'ligue' && $ligueId)
            ? array_flip(LicencePaiement::paidDiscipleIds((int) $ligueId, now()->year, $disciples->pluck('id')->all()))
            : null;
        // Carte de la salle payante (tarif fixé pour l'année) : seules les cartes payées s'impriment.
        if ($isSalle && $salleId) {
            $printable = \App\Models\CarteSallePaiement::printableIds($salleId, now()->year, $disciples->pluck('id')->all());
            $paid = $printable === null ? null : array_flip($printable);
        }

        $others = collect()
            ->concat(empty($userIds) ? [] : User::visibleTo($user)->whereIn('id', $userIds)->get(['id', 'name'])
                ->map(fn ($u) => ['kind' => 'user', 'id' => $u->id, 'name' => $u->name]))
            ->concat(empty($manuelleIds) ? [] : (function () use ($user, $manuelleIds, $role, $ligueId) {
                $list = CeintureNoireManuelle::visibleTo($user)->whereIn('id', $manuelleIds)->get();
                // Licence régionale : la ceinture noire du registre la paie aussi.
                $paidCn = ($role === 'ligue' && $ligueId)
                    ? array_flip(LicencePaiement::paidCeintureNoireIds((int) $ligueId, now()->year, $list->pluck('id')->all())) : null;

                return $list->map(fn ($m) => ['kind' => 'manuelle', 'id' => $m->id, 'name' => trim($m->prenom . ' ' . $m->nom),
                    'paid' => $paidCn === null ? null : isset($paidCn[$m->id])]);
            })());

        return view('admin.licences.atelier', [
            'isSalle' => $isSalle,
            'meta' => $user->licenceMeta(),
            'modeles' => $isSalle ? self::PLANCHE_MODELES : ['kieup'],
            'modele' => $isSalle ? $this->plancheModele($request) : 'kieup',
            'salles' => $salles,
            'salleId' => $salleId,
            'disciples' => $disciples,
            'paid' => $paid,
            'payRoute' => $isSalle ? 'admin.cartes-salle.index' : 'admin.licences-regionales.index',
            'others' => $others,
            'fromSelection' => !empty($ids) || $others->isNotEmpty(),
            'page_title' => __('messages.licence_atelier.title'),
        ]);
    }

    /** Envoi à un tiers : le PDF généré est déposé pour 7 jours, derrière un lien signé. */
    public function share(Request $request): JsonResponse
    {
        $request->validate(['pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:51200']]);
        $disk = Storage::disk('local');
        foreach ($disk->files('licences-partages') as $old) {
            if ($disk->lastModified($old) < now()->subDays(7)->getTimestamp()) {
                $disk->delete($old);
            }
        }
        $token = (string) \Illuminate\Support\Str::uuid();
        $request->file('pdf')->storeAs('licences-partages', $token . '.pdf', 'local');

        return response()->json([
            'url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('licences.partage', now()->addDays(7), ['token' => $token]),
            'expires' => now()->addDays(7)->format('d/m/Y'),
        ]);
    }

    /** Téléchargement public (lien signé, 7 jours) d'un PDF de cartes envoyé à un tiers. */
    public function shared(string $token)
    {
        abort_unless(\Illuminate\Support\Str::isUuid($token), 404);
        $path = 'licences-partages/' . $token . '.pdf';
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'cartes-de-licence.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function disciples(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $this->ligueImages = []; // l'instance du contrôleur peut servir plusieurs requêtes
        $ids = $this->parseIds($request->query('ids'));
        $userIds = $this->parseIds($request->query('user_ids'));
        $manuelleIds = $this->parseIds($request->query('manuelle_ids'));

        abort_if(empty($ids) && empty($userIds) && empty($manuelleIds), 404, __('messages.licences.none_selected'));

        $disciples = empty($ids) ? collect() : Disciple::query()
            ->visibleTo($request->user())
            ->whereIn('id', $ids)
            ->with(['grade:id,nom_grade,niveau,type_grade', 'salle.ligue.federation', 'salle.maitre', 'salle.maitreUser.grade', 'gradeHistoriques.grade'])
            ->get();

        // Maîtres / responsables de ligue / fédération sélectionnés depuis l'onglet
        // Ceintures noires (leur propre grade DAN n'est jamais un Disciple).
        $gestionnaires = empty($userIds) ? collect() : User::query()
            ->visibleTo($request->user())
            ->whereIn('id', $userIds)
            ->whereIn('role', User::TENANT_ROLES)
            ->with(['grade:id,nom_grade,niveau,type_grade', 'federation', 'ligue', 'salle.ligue.federation'])
            ->get();

        // Ceintures noires saisies manuellement (ni Disciple ni compte Utilisateur).
        $manuelles = empty($manuelleIds) ? collect() : CeintureNoireManuelle::query()
            ->visibleTo($request->user())
            ->whereIn('id', $manuelleIds)
            ->with(['grade:id,nom_grade,niveau,type_grade', 'federation', 'ligue', 'salle.ligue.federation'])
            ->get();

        abort_if($disciples->isEmpty() && $gestionnaires->isEmpty() && $manuelles->isEmpty(), 404, __('messages.licences.none_selected'));

        $meta = $request->user()->licenceMeta();
        $role = strtolower((string) ($request->user()->role->value ?? $request->user()->role));

        // Licence régionale : seulement les disciples et les ceintures noires du registre dont la
        // licence de l'année est payée à la ligue.
        $unpaid = collect();
        $unpaidCn = collect();
        $ligueId = $request->user()->scopeContext()['ligue_id'] ?? null;
        if ($role === 'ligue' && $ligueId && ($disciples->isNotEmpty() || $manuelles->isNotEmpty())) {
            $paidIds = array_flip(LicencePaiement::paidDiscipleIds((int) $ligueId, now()->year, $disciples->pluck('id')->all()));
            [$disciples, $unpaid] = $disciples->partition(fn (Disciple $d) => isset($paidIds[$d->id]));
            $paidCn = array_flip(LicencePaiement::paidCeintureNoireIds((int) $ligueId, now()->year, $manuelles->pluck('id')->all()));
            [$manuelles, $unpaidCn] = $manuelles->partition(fn (CeintureNoireManuelle $m) => isset($paidCn[$m->id]));
            if ($disciples->isEmpty() && $gestionnaires->isEmpty() && $manuelles->isEmpty()) {
                return redirect()->route('admin.licences-regionales.index', array_filter([
                    'ids' => $unpaid->pluck('id')->implode(','), 'cn_ids' => $unpaidCn->pluck('id')->implode(','),
                ]))->with('error', __('messages.licences_regionales.unpaid_blocked', ['count' => $unpaid->count() + $unpaidCn->count(), 'annee' => now()->year]));
            }
        }
        // Carte de la salle : si la salle a fixé un tarif cette année, seules les cartes payées s'impriment.
        $salleId = $request->user()->salle_id;
        if ($role === 'maitre' && $salleId && $disciples->isNotEmpty()) {
            $printable = \App\Models\CarteSallePaiement::printableIds((int) $salleId, now()->year, $disciples->pluck('id')->all());
            if ($printable !== null) {
                $ok = array_flip($printable);
                [$disciples, $unpaid] = $disciples->partition(fn (Disciple $d) => isset($ok[$d->id]));
                if ($disciples->isEmpty() && $gestionnaires->isEmpty() && $manuelles->isEmpty()) {
                    return redirect()->route('admin.cartes-salle.index', ['ids' => $unpaid->pluck('id')->implode(',')])
                        ->with('error', __('messages.cartes_salle.unpaid_blocked', ['count' => $unpaid->count(), 'annee' => now()->year]));
                }
            }
        }
        $issuerSignature = $this->currentSignature($request->user());

        $cards = $disciples->map(fn (Disciple $d) => $this->buildCard($d, $role, $meta, $issuerSignature))
            ->concat($gestionnaires->map(fn (User $u) => $this->buildCardFromUser($u, $role, $meta, $issuerSignature)))
            ->concat($manuelles->map(fn (CeintureNoireManuelle $m) => $this->buildCardFromManuelle($m, $role, $meta, $issuerSignature)))
            ->sortBy([['prenom', 'asc'], ['nom', 'asc']])
            ->values()
            ->all();

        $payload = [
            // Chargée dans l'atelier (génération du PDF) : ni barre d'outils ni impression automatique.
            'embed' => $request->boolean('embed'),
            'cards' => $cards,
            'meta' => $meta,
            'official' => self::OFFICIAL,
            // Signature de repli (celle de l'émetteur connecté).
            'signature' => ImageCarte::fromDataUri($issuerSignature?->signature_data),
            // Disciples écartés faute de licence régionale payée (bandeau, non imprimé).
            'unpaid' => $unpaid->concat($unpaidCn)->map(fn ($d) => trim($d->prenom . ' ' . mb_strtoupper($d->nom)))->sort()->values(),
            'unpaidPayUrl' => $unpaid->isEmpty() && $unpaidCn->isEmpty() ? null : route($role === 'maitre' ? 'admin.cartes-salle.index' : 'admin.licences-regionales.index', array_filter([
                'ids' => $unpaid->pluck('id')->implode(','), 'cn_ids' => $unpaidCn->pluck('id')->implode(','),
            ])),
        ];

        // Maître → planche de cartes ; ligue / fédération / superadmin → maquette Kieup.
        return $role === 'maitre'
            ? view('admin.licences.planche', $payload + ['modele' => $this->plancheModele($request), 'modeles' => self::PLANCHE_MODELES])
            : view('admin.licences.kieup', $payload);
    }

    /** Modèle de la planche : celui choisi (?modele=, alors mémorisé pour la salle), sinon celui de la salle. */
    private function plancheModele(Request $request): string
    {
        $salle = $request->user()->salle;
        $choisi = (string) $request->query('modele', '');
        if (in_array($choisi, self::PLANCHE_MODELES, true)) {
            // Un simple aperçu (?apercu=1) ne change pas le modèle retenu par la salle.
            if ($salle && !$request->boolean('apercu') && !$request->user()->isReadOnly() && $salle->licence_modele !== $choisi) {
                $salle->update(['licence_modele' => $choisi]);
            }

            return $choisi;
        }

        return in_array($salle?->licence_modele, self::PLANCHE_MODELES, true) ? $salle->licence_modele : self::PLANCHE_MODELES[0];
    }

    /** Signature « courante » de l'émetteur (GET /admin/licences/signature). */
    public function signatureCurrent(Request $request): JsonResponse
    {
        $signature = $this->currentSignature($request->user());

        return response()->json([
            'signature_data' => $signature?->signature_data,
            'master_name' => $signature?->master_name,
            'master_grade' => $signature?->master_grade,
        ]);
    }

    /** Enregistre/actualise la signature dessinée par l'émetteur (POST /admin/licences/signature). */
    public function signatureSave(Request $request): JsonResponse
    {
        $data = $request->validate([
            'signature_data' => ['required', 'string'],
        ]);

        $user = $request->user();

        $signature = Signature::updateOrCreate(
            ['user_id' => $user->id],
            [
                'role' => strtolower((string) ($user->role->value ?? $user->role)),
                'federation_id' => $user->federation_id,
                'ligue_id' => $user->ligue_id,
                'salle_id' => $user->salle_id,
                'master_name' => $user->name,
                'master_grade' => $this->userGradeName($user),
                'signature_data' => $data['signature_data'],
            ]
        );

        return response()->json([
            'ok' => true,
            'signature_data' => $signature->signature_data,
            'master_name' => $signature->master_name,
            'master_grade' => $signature->master_grade,
        ]);
    }

    /** Résout la signature liée à l'émetteur (par utilisateur). */
    private function currentSignature($user): ?Signature
    {
        return Signature::where('user_id', $user->id)->latest('id')->first();
    }

    /**
     * Signature du responsable du périmètre de la carte :
     *   maître (salle) → signature du maître de la salle
     *   ligue          → signature du président de la ligue
     *   fédération      → signature du président de la fédération
     */
    private function signatureForScope(string $role, $salle, $ligue, $federation): ?Signature
    {
        $query = Signature::whereNotNull('signature_data');

        if ($role === 'maitre' && $salle) {
            return $query->where('salle_id', $salle->id)->latest('id')->first();
        }

        if ($role === 'ligue' && $ligue) {
            return $query->where('ligue_id', $ligue->id)->where('role', 'ligue')->latest('id')->first();
        }

        if ($federation) {
            return $query->where('federation_id', $federation->id)
                ->whereIn('role', ['federation', 'superadmin', 'admin'])
                ->latest('id')->first();
        }

        return null;
    }

    /** Nom du grade de l'utilisateur (pour le libellé signataire). */
    private function userGradeName($user): string
    {
        if (empty($user->grade_id)) {
            return '';
        }

        return (string) (Grade::whereKey($user->grade_id)->value('nom_grade') ?? '');
    }

    /** Normalise ?ids=1,2,3 ou ?ids[]=1&ids[]=2 en tableau d'entiers. */
    private function parseIds(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = explode(',', (string) $raw);
        }

        return collect($parts)
            ->map(fn ($v) => (int) trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** Prépare les données d'une carte pour les maquettes planche / Kieup. */
    private function buildCard(Disciple $d, string $role, array $meta, ?Signature $issuerSignature = null): array
    {
        $salle = $d->salle;
        $ligue = $salle?->ligue;
        $federation = $ligue?->federation;

        [$birthDate, $birthPlace] = $this->splitBirth($d->date_naissance, $d->date_lieu_naissance);
        // Même personne saisie aussi dans le registre des ceintures noires : ce qui manque sur la
        // fiche (lieu de naissance, domicile, date d'obtention du grade) est repris du registre.
        $twin = $this->registerTwin($d, $ligue);
        if ($birthPlace === '' && $twin) {
            $birthPlace = $this->splitBirth(null, $twin->date_lieu_naissance)[1] ?: trim((string) $twin->date_lieu_naissance);
        }
        $gradeDate = $d->date_obtention_grade
            ?? ($twin && (int) $twin->grade_id === (int) $d->grade_id ? $twin->date_obtention_grade : null);

        // Signature à apposer selon le type de licence :
        //   planche (salle)     → signature du maître de la salle
        //   régionale (ligue)   → signature du président de la ligue
        //   fédérale (fédér.)   → signature du président de la fédération
        $signature = $this->signatureForScope($role, $salle, $ligue, $federation) ?? $issuerSignature;

        $signerName = $signature?->master_name ?: ($salle?->maitre_display_name ?? '');
        $signerGrade = $signature?->master_grade ?: ($salle?->maitre_display_grade ?? '');

        return $this->withLigueSignatures([
            'nom' => $d->nom,
            'prenom' => $d->prenom,
            'full_name' => $d->full_name,
            'gender' => $d->sexe === 'F' ? 'Féminin' : ($d->sexe === 'M' ? 'Masculin' : ''),
            'birth_date' => $birthDate,
            'birth_place' => $birthPlace,
            'adresse' => $d->adresse ?: ($twin?->adresse ?? ''),
            'reference' => $d->nmle ?: ('REF-' . $d->id),
            'grade' => $d->grade?->nom_grade ?? '',
            'phone' => $d->telephone ?? '',
            'salle' => $salle && !$salle->isSansSalle() ? $salle->nom : '', // salle d'attente : rien sur la carte
            'ligue' => $ligue?->nom ?? '',
            'region' => $ligue?->region ?? '',
            'federation' => $federation?->nom ?: self::OFFICIAL['federation'],
            'discipline' => Discipline::forFederation($federation),
            // Carte de salle (maître) : précise la salle concernée, ex. « LICENCE DE LA
            // SALLE DOJO CENTRAL ». Ligue/fédération gardent leur libellé générique.
            'license_label' => ($role === 'maitre' && $salle)
                // « SALLE UNIVERSITE » ne donne pas « … DE LA SALLE SALLE UNIVERSITE ».
                ? $meta['badge_type'] . ' DE LA SALLE ' . preg_replace('/^SALLE\s+/u', '', mb_strtoupper($salle->nom))
                : $meta['badge_type'],
            'photo' => $this->photoData($d),
            'signature' => ImageCarte::fromDataUri($signature?->signature_data),
            'signer' => $meta['signer'],
            'signer_name' => $signerName,
            'signer_grade' => $signerGrade,
            'grade_rows' => $this->gradeRows($d, $federation, $this->danFor($role, $d->grade), $gradeDate?->format('d/m/Y'), ImageCarte::fromDataUri($signature?->signature_data), $signerName, $signerGrade),
        ] + $this->gradeKind($this->danFor($role, $d->grade)), $role, $ligue, $this->gradeRank($d->grade, $federation, $role));
    }

    /**
     * Lignes du tableau des grades (verso) : les grades de la fédération du même type que
     * celui du titulaire, dans l'ordre (niveau croissant). Un disciple en kieup a les KEUP ;
     * une ceinture noire (grade DAN) a les DAN, numérotés 1 (1er dan), 2… La date
     * d'obtention et la signature/nom/grade du maître viennent de l'historique des grades ;
     * à défaut, la date d'obtention connue du grade actuel ($holderDate) est reprise.
     */
    private function gradeRows(?Disciple $d, $federation, ?Grade $holderGrade = null, ?string $holderDate = null, ?string $signatureData = null, string $signerName = '', string $signerGrade = ''): array
    {
        $isDan = $this->isDan($holderGrade);
        $grades = $this->federationGrades($federation, $isDan ? 'DAN' : 'KEUP');
        $historyByGrade = $d ? $d->gradeHistoriques->keyBy('grade_id') : collect();

        return $grades->values()->map(function (Grade $grade, int $i) use ($isDan, $holderGrade, $holderDate, $historyByGrade, $signatureData, $signerName, $signerGrade) {
            $entry = $historyByGrade->get($grade->id);
            $date = $entry?->date_obtention ? $entry->date_obtention->format('d/m/Y')
                : ($holderDate && $holderGrade && $grade->id === $holderGrade->id ? $holderDate : '');

            return [
                'label' => $grade->nom_grade,
                'niveau' => $isDan ? $i + 1 : (int) $grade->niveau,
                'date' => $date,
                'signature' => $entry ? $signatureData : null,
                'signer_name' => $entry ? $signerName : '',
                'signer_grade' => $entry ? $signerGrade : '',
            ];
        })->all();
    }

    /** Registre des ceintures noires de chaque ligue, par nom, lu une fois par requête. */
    private array $registerCache = [];

    /**
     * La même personne dans le registre des ceintures noires de la ligue : même nom, et même
     * téléphone, même date de naissance ou même grade (un nom seul ne suffit pas).
     */
    private function registerTwin(Disciple $d, $ligue): ?CeintureNoireManuelle
    {
        if (! $ligue) {
            return null;
        }
        $byName = $this->registerCache[$ligue->id] ??= CeintureNoireManuelle::whereNull('archived_at')
            ->where(fn ($q) => $q->where('ligue_id', $ligue->id)->orWhereHas('salle', fn ($s) => $s->where('ligue_id', $ligue->id)))
            ->get()->groupBy(fn ($m) => \App\Support\DiscipleDuplicates::nameKey($m->prenom, $m->nom));
        $digits = fn ($t) => preg_replace('/\D+/', '', (string) $t);

        return ($byName[\App\Support\DiscipleDuplicates::nameKey($d->prenom, $d->nom)] ?? collect())->first(fn ($m) =>
            ($digits($m->telephone) !== '' && $digits($m->telephone) === $digits($d->telephone))
            || ($m->date_naissance && $d->date_naissance && $m->date_naissance->isSameDay($d->date_naissance))
            || ($m->grade_id && (int) $m->grade_id === (int) $d->grade_id));
    }

    /** Grades de la fédération (KEUP ou DAN), par niveau croissant, lus une fois par requête. */
    private array $gradesCache = [];

    private function federationGrades($federation, string $type)
    {
        if (!$federation) {
            return collect();
        }

        return $this->gradesCache[$federation->id . $type] ??= Grade::where('federation_id', $federation->id)
            ->where('type_grade', $type)->orderBy('niveau')->get(['id', 'nom_grade', 'niveau']);
    }

    private function isDan(?Grade $grade): bool
    {
        return $grade && strtoupper((string) $grade->type_grade) === 'DAN';
    }

    /**
     * Rang du titulaire sur le tableau du verso : son niveau en kieup ; en dan, sa place
     * parmi les DAN de la fédération (1 = 1er dan). La signature du DTN va jusqu'à ce rang.
     */
    private function gradeRank(?Grade $grade, $federation, string $role): ?int
    {
        if (!$grade) {
            return null;
        }
        if (!$this->isDan($this->danFor($role, $grade))) {
            return $grade->niveau !== null ? (int) $grade->niveau : null;
        }
        $index = $this->federationGrades($federation, 'DAN')->search(fn ($g) => $g->id === $grade->id);

        return $index === false ? null : $index + 1;
    }

    /**
     * Grade qui décide du verso en dan : seulement sur la licence régionale / fédérale
     * (carte Kieup). La carte de la salle (maître) garde toujours le tableau des kieup.
     */
    private function danFor(string $role, ?Grade $grade): ?Grade
    {
        return $role === 'maitre' ? null : $grade;
    }

    /** Carte d'une ceinture noire (grade DAN) : verso en dan, carte blanche. */
    private function gradeKind(?Grade $grade): array
    {
        return ['grade_type' => $this->isDan($grade) ? 'DAN' : 'KEUP'];
    }

    /**
     * Sépare date/lieu de naissance, utilisable pour Disciple ou CeintureNoireManuelle.
     * Cas normal : date_naissance est une vraie date, dateLieuNaissance ne contient que
     * le lieu. Compat rétro : anciennes données où ce champ texte combinait les deux
     * ("12/01/2000 à Bamako"), utilisé si date_naissance est vide.
     */
    private function splitBirth(?\Illuminate\Support\Carbon $dateNaissance, ?string $dateLieuNaissance): array
    {
        $date = $dateNaissance ? $dateNaissance->format('d/m/Y') : '';

        if (empty($dateLieuNaissance)) {
            return [$date, ''];
        }

        $parts = preg_split('/\s+à\s+/iu', $dateLieuNaissance, 2);
        if (count($parts) === 2) {
            return [$date !== '' ? $date : trim($parts[0]), trim($parts[1])];
        }

        return $date !== '' ? [$date, trim($dateLieuNaissance)] : [trim($dateLieuNaissance), ''];
    }

    /** Photo en data URI (embarquée pour l'impression), sinon null. */
    private function photoData(Disciple $d): ?string
    {
        return $this->fileToDataUri($d->photo);
    }

    /** Prépare les données d'une carte (régionale/fédérale) pour un maître/responsable. */
    private function buildCardFromUser(User $u, string $role, array $meta, ?Signature $issuerSignature = null): array
    {
        $salle = $u->salle;
        $ligue = $u->ligue ?? $salle?->ligue;
        $federation = $u->federation ?? $salle?->ligue?->federation;

        $signature = $this->signatureForScope($role, $salle, $ligue, $federation) ?? $issuerSignature;

        $signerName = $signature?->master_name ?: ($salle?->maitre_display_name ?? '');
        $signerGrade = $signature?->master_grade ?: ($salle?->maitre_display_grade ?? '');

        [$prenom, $nom] = $this->splitName($u->name);
        [$birthDate, $birthPlace] = $this->splitBirth($u->date_naissance, $u->date_lieu_naissance);

        return $this->withLigueSignatures([
            'nom' => $nom,
            'prenom' => $prenom,
            'full_name' => $u->name,
            'gender' => '',
            'birth_date' => $birthDate,
            'birth_place' => $birthPlace,
            'adresse' => $u->adresse ?? '',
            'reference' => $u->matricule ?: ('GEST-' . $u->id),
            'grade' => $u->grade?->nom_grade ?? '',
            'phone' => $u->phone ?? '',
            'salle' => $salle?->nom ?? '',
            'ligue' => $ligue?->nom ?? '',
            'region' => $ligue?->region ?? '',
            'federation' => $federation?->nom ?: self::OFFICIAL['federation'],
            'discipline' => Discipline::forFederation($federation),
            'license_label' => $meta['badge_type'],
            'photo' => $this->fileToDataUri($u->avatar),
            'signature' => ImageCarte::fromDataUri($signature?->signature_data),
            'signer' => $meta['signer'],
            'signer_name' => $signerName,
            'signer_grade' => $signerGrade,
            'grade_rows' => $this->gradeRows(null, $federation, $this->danFor($role, $u->grade)),
        ] + $this->gradeKind($this->danFor($role, $u->grade)), $role, $ligue, $this->gradeRank($u->grade, $federation, $role));
    }

    /** Prépare les données d'une carte pour une ceinture noire saisie manuellement. */
    private function buildCardFromManuelle(CeintureNoireManuelle $m, string $role, array $meta, ?Signature $issuerSignature = null): array
    {
        $salle = $m->salle;
        $ligue = $m->ligue ?? $salle?->ligue;
        $federation = $m->federation ?? $salle?->ligue?->federation;

        $signature = $this->signatureForScope($role, $salle, $ligue, $federation) ?? $issuerSignature;

        $signerName = $signature?->master_name ?: ($salle?->maitre_display_name ?? '');
        $signerGrade = $signature?->master_grade ?: ($salle?->maitre_display_grade ?? '');

        [$birthDate, $birthPlace] = $this->splitBirth($m->date_naissance, $m->date_lieu_naissance);

        return $this->withLigueSignatures([
            'nom' => $m->nom,
            'prenom' => $m->prenom,
            'full_name' => $m->full_name,
            'gender' => $m->sexe === 'F' ? 'Féminin' : ($m->sexe === 'M' ? 'Masculin' : ''),
            'birth_date' => $birthDate,
            'birth_place' => $birthPlace,
            'adresse' => $m->adresse ?? '',
            'reference' => $m->nmle ?: ('MAN-' . $m->id),
            'grade' => $m->grade?->nom_grade ?? '',
            'phone' => $m->telephone ?? '',
            'salle' => $salle?->nom ?? '',
            'ligue' => $ligue?->nom ?? '',
            'region' => $ligue?->region ?? '',
            'federation' => $federation?->nom ?: self::OFFICIAL['federation'],
            'discipline' => Discipline::forFederation($federation),
            'license_label' => $meta['badge_type'],
            'photo' => $this->fileToDataUri($m->photo_path),
            'signature' => ImageCarte::fromDataUri($signature?->signature_data),
            'signer' => $meta['signer'],
            'signer_name' => $signerName,
            'signer_grade' => $signerGrade,
            'grade_rows' => $this->gradeRows(null, $federation, $this->danFor($role, $m->grade), $m->date_obtention_grade?->format('d/m/Y')),
        ] + $this->gradeKind($this->danFor($role, $m->grade)), $role, $ligue, $this->gradeRank($m->grade, $federation, $role));
    }

    /** Images de la ligue (signature du président, cachet, signature du DTN), une lecture par ligue. */
    private array $ligueImages = [];

    /**
     * Licence régionale : signature du président et cachet de la ligue (si téléversés) ; sur
     * toute carte Kieup, signature du directeur technique de la ligue de la carte, apposée
     * sur chaque grade jusqu'à celui du titulaire (grade_niveau).
     */
    private function withLigueSignatures(array $card, string $role, $ligue, $gradeNiveau): array
    {
        // Carte de salle (maître) : ni cachet ni signature du DTN.
        $images = $ligue && $role !== 'maitre' ? ($this->ligueImages[$ligue->id] ??= [
            'president' => $this->fileToDataUri($ligue->signature_president, ImageCarte::SIGNATURE),
            'cachet' => $this->fileToDataUri($ligue->cachet, ImageCarte::SIGNATURE),
            'dtn' => $this->fileToDataUri($ligue->signature_dtn, ImageCarte::SIGNATURE),
        ]) : ['president' => null, 'cachet' => null, 'dtn' => null];

        $regional = $role === 'ligue';
        if ($regional && $images['president']) {
            $card['signature'] = $images['president'];
        }

        return $card + [
            'cachet' => $regional ? $images['cachet'] : null,
            'dtn_signature' => $images['dtn'],
            'grade_niveau' => $gradeNiveau !== null ? (int) $gradeNiveau : null,
        ];
    }

    /** Sépare "Prénom Nom" en [prénom, nom] (le nom prend le reste de la chaîne). */
    private function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), 2);

        return [$parts[0] ?? $fullName, $parts[1] ?? ''];
    }

    /** Image du disque public (ou URL / data URI) en data URI, réduite à la taille de la carte. */
    private function fileToDataUri(?string $path, int $max = ImageCarte::PHOTO): ?string
    {
        return ImageCarte::fromPath($path, $max);
    }
}
