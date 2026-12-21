<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Grade;
use App\Models\Ligue;
use App\Models\User;
use App\Services\UserService;
use App\Shared\Enums\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bureau de la ligue : président, vice-présidents 1/2/3 (vision globale de la ligue, en lecture
 * seule), secrétaire général, trésorier, DTN. Chaque membre a un compte (rôle ligue) qui se connecte
 * avec son téléphone ; il apparaît dans les photos des responsables pour sa carte.
 */
class BureauLigueController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:federation,ligue');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        [$ligues, $ligue] = $this->ligue($request);

        $members = $ligue ? User::where('role', UserRole::LIGUE->value)->where('ligue_id', $ligue->id)
            ->with('grade:id,nom_grade')->get()
            ->sortBy(fn (User $m) => [$this->rank($m->fonction), mb_strtolower($m->name)])->values() : collect();
        $taken = $members->where('status', 'active')->pluck('fonction')->map(fn ($f) => strtoupper((string) $f))->filter()->all();

        return view('admin.bureau-ligue.index', [
            'ligues' => $ligues,
            'ligue' => $ligue,
            'members' => $members,
            'fonctions' => UserRole::LIGUE_BUREAU,
            'available' => array_values(array_diff(UserRole::LIGUE_BUREAU, $taken, $user->canAssignLiguePresident() ? [] : ['PRESIDENT_LIGUE'])),
            'canAssignPresident' => $user->canAssignLiguePresident(),
            'grades' => Grade::where('type_grade', 'DAN')->when($ligue?->federation_id, fn ($q, $id) => $q->where('federation_id', $id))
                ->orderBy('niveau')->get(['id', 'nom_grade']),
            'canManage' => $this->canManage($user),
            'page_title' => __('messages.bureau_ligue.title'),
        ]);
    }

    public function store(Request $request, UserService $users): RedirectResponse
    {
        abort_unless($this->canManage($request->user()), 403);
        [, $ligue] = $this->ligue($request);
        abort_unless($ligue, 422, __('messages.bureau_ligue.choose_ligue'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')],
            'fonction' => ['required', Rule::in(UserRole::LIGUE_BUREAU)],
            'grade_id' => ['nullable', 'exists:grades,id'],
        ], ['phone.unique' => __('messages.bureau_ligue.phone_taken')]);
        $this->guardPresident($request, $data['fonction'] === 'PRESIDENT_LIGUE');

        $holder = User::where('role', UserRole::LIGUE->value)->where('ligue_id', $ligue->id)
            ->where('status', 'active')->where('fonction', $data['fonction'])->first();
        if ($holder) {
            throw ValidationException::withMessages(['fonction' => __('messages.bureau_ligue.fonction_taken', [
                'fonction' => UserRole::fonctionLabel($data['fonction']), 'name' => $holder->name,
            ])]);
        }

        $password = (string) random_int(100000, 999999);
        $member = DB::transaction(fn () => $users->create([
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'password' => $password,
            'role' => UserRole::LIGUE->value,
            'fonction' => $data['fonction'],
            'status' => 'active',
            'ligue_id' => $ligue->id,
            'federation_id' => $ligue->federation_id,
            'grade_id' => $data['grade_id'] ?? null,
        ]));

        ActivityLog::log(action: 'create', subject: 'User', subjectId: $member->id,
            description: 'Bureau de la ligue ' . $ligue->nom . ' : ' . $member->name . ' (' . UserRole::fonctionLabel($member->fonction) . ')');

        return redirect()->route('admin.bureau-ligue.index', ['ligue' => $ligue->id])
            ->with('success', __('messages.bureau_ligue.added', ['name' => $member->name, 'fonction' => UserRole::fonctionLabel($member->fonction)]))
            ->with('maitre_account', __('messages.pratiquants.maitre_account', ['name' => $member->name, 'phone' => $member->phone, 'password' => $password]));
    }

    /** Fonction d'un compte de la ligue déjà existant (ex. le compte de la ligue devient le président). */
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->canManage($request->user()), 403);
        abort_unless(($user->role->value ?? $user->role) === UserRole::LIGUE->value
            && Ligue::visibleTo($request->user())->whereKey($user->ligue_id)->exists(), 403);
        $data = $request->validate(['fonction' => ['nullable', Rule::in(UserRole::LIGUE_BUREAU)]]);
        $fonction = $data['fonction'] ?? null;
        $this->guardPresident($request, ($fonction === 'PRESIDENT_LIGUE') !== $user->isLiguePresident());

        if ($fonction && ($holder = User::where('role', UserRole::LIGUE->value)->where('ligue_id', $user->ligue_id)
            ->where('status', 'active')->where('fonction', $fonction)->whereKeyNot($user->id)->first())) {
            throw ValidationException::withMessages(['fonction' => __('messages.bureau_ligue.fonction_taken', [
                'fonction' => UserRole::fonctionLabel($fonction), 'name' => $holder->name,
            ])]);
        }
        // On ne se met pas soi-même en lecture seule.
        if ($user->id === $request->user()->id && in_array($fonction, UserRole::READ_ONLY_FUNCTIONS, true)) {
            throw ValidationException::withMessages(['fonction' => __('messages.bureau_ligue.not_self')]);
        }

        $user->update(['fonction' => $fonction]);
        ActivityLog::log(action: 'update', subject: 'User', subjectId: $user->id,
            description: 'Fonction au bureau de la ligue : ' . $user->name . ' → ' . (UserRole::fonctionLabel($fonction) ?? '—'));

        return back()->with('success', __('messages.bureau_ligue.updated', ['name' => $user->name, 'fonction' => UserRole::fonctionLabel($fonction) ?? '—']));
    }

    /** Retire un membre du bureau : son compte est désactivé (il ne garde aucun accès à la ligue). */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->canManage($request->user()), 403);
        abort_unless(($user->role->value ?? $user->role) === UserRole::LIGUE->value
            && Ligue::visibleTo($request->user())->whereKey($user->ligue_id)->exists(), 403);
        abort_if($user->id === $request->user()->id, 422, __('messages.bureau_ligue.not_self'));
        $this->guardPresident($request, $user->isLiguePresident());

        $user->update(['status' => 'inactive', 'is_active' => false]);
        ActivityLog::log(action: 'update', subject: 'User', subjectId: $user->id,
            description: 'Retiré du bureau de la ligue : ' . $user->name . ' (' . (UserRole::fonctionLabel($user->fonction) ?? '—') . ')');

        return back()->with('success', __('messages.bureau_ligue.removed', ['name' => $user->name]));
    }

    /** Fédération / superadmin : la ligue choisie (?ligue=) ; compte ligue : la sienne. */
    private function ligue(Request $request): array
    {
        $ligues = Ligue::visibleTo($request->user())->orderBy('nom')->get(['id', 'nom', 'federation_id']);
        $id = $request->integer('ligue') ?: ($ligues->count() === 1 ? $ligues->first()->id : null);

        return [$ligues, $id ? $ligues->firstWhere('id', $id) : null];
    }

    /** Le président de la ligue est désigné, remplacé ou retiré par la fédération ou le superadmin. */
    private function guardPresident(Request $request, bool $touchesPresident): void
    {
        if ($touchesPresident && !$request->user()->canAssignLiguePresident()) {
            throw ValidationException::withMessages(['fonction' => __('messages.bureau_ligue.president_reserved')]);
        }
    }

    private function canManage(User $user): bool
    {
        return !$user->isReadOnly() && $user->hasPermission('UTILISATEUR_CREATE');
    }

    private function rank(?string $fonction): int
    {
        $i = array_search(strtoupper((string) $fonction), UserRole::LIGUE_BUREAU, true);

        return $i === false ? 99 : $i;
    }
}
