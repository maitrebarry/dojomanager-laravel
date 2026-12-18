<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Ligue;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Signatures de la licence régionale : signatures du président et du directeur technique
 * (téléversées ou dessinées à l'écran), cachet de la ligue (image téléversée).
 * Elles sont apposées sur les cartes ; la signature du DTN l'est sur chaque grade obtenu.
 */
class LigueSignatureController extends Controller
{
    /** Type → colonne de la ligue. */
    public const TYPES = ['president' => 'signature_president', 'cachet' => 'cachet', 'dtn' => 'signature_dtn'];

    /** Signatures qui peuvent aussi être dessinées à l'écran (le cachet est toujours une image). */
    public const DRAWABLE = ['president', 'dtn'];

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('admin');
        $this->middleware('role:federation,ligue');
    }

    public function index(Request $request): View
    {
        [$ligues, $ligue] = $this->ligue($request);
        $bureau = $ligue ? User::where('role', 'ligue')->where('ligue_id', $ligue->id)->where('status', 'active')
            ->whereIn('fonction', ['PRESIDENT_LIGUE', 'DTN_LIGUE'])->pluck('name', 'fonction') : collect();

        return view('admin.licences-regionales.signatures', [
            'ligues' => $ligues,
            'ligue' => $ligue,
            'images' => $ligue ? collect(self::TYPES)->map(fn ($column) => PratiquantController::fileUrl($ligue->{$column})) : collect(),
            'president' => $bureau['PRESIDENT_LIGUE'] ?? null,
            'dtn' => $bureau['DTN_LIGUE'] ?? null,
            'canEdit' => !$request->user()->isReadOnly(),
            'canSignPresident' => $ligue && $this->isPresidentOf($request->user(), $ligue),
            'page_title' => __('messages.licence_signatures.title'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [, $ligue] = $this->ligue($request);
        abort_unless($ligue, 422, __('messages.bureau_ligue.choose_ligue'));
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'drawing' => ['nullable', 'string', 'max:2000000'],
        ]);
        $this->guardPresident($request, $ligue, $data['type']);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('ligues/' . $ligue->id, 'public');
        } elseif (in_array($data['type'], self::DRAWABLE, true) && !empty($data['drawing'])) {
            $path = $this->storeDrawing($data['drawing'], $ligue, $data['type']);
        } else {
            throw ValidationException::withMessages(['image' => __('messages.licence_signatures.missing')]);
        }

        $column = self::TYPES[$data['type']];
        $this->deleteFile($ligue->{$column});
        $ligue->update([$column => $path]);
        ActivityLog::log(action: 'update', subject: 'Ligue', subjectId: $ligue->id,
            description: 'Licence régionale de ' . $ligue->nom . ' : ' . __('messages.licence_signatures.type_' . $data['type']) . ' enregistrée');

        return redirect()->route('admin.licences-regionales.signatures', ['ligue' => $ligue->id])
            ->with('success', __('messages.licence_signatures.saved', ['type' => __('messages.licence_signatures.type_' . $data['type'])]));
    }

    public function destroy(Request $request, string $type): RedirectResponse
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [, $ligue] = $this->ligue($request);
        abort_unless($ligue, 422, __('messages.bureau_ligue.choose_ligue'));

        $this->guardPresident($request, $ligue, $type);

        $column = self::TYPES[$type];
        $this->deleteFile($ligue->{$column});
        $ligue->update([$column => null]);

        return redirect()->route('admin.licences-regionales.signatures', ['ligue' => $ligue->id])
            ->with('success', __('messages.licence_signatures.removed', ['type' => __('messages.licence_signatures.type_' . $type)]));
    }

    /** La signature du président n'appartient qu'à lui : ni le bureau, ni la fédération, ni l'administrateur. */
    private function guardPresident(Request $request, Ligue $ligue, string $type): void
    {
        abort_if($type === 'president' && !$this->isPresidentOf($request->user(), $ligue), 403, __('messages.licence_signatures.president_only'));
    }

    private function isPresidentOf(User $user, Ligue $ligue): bool
    {
        return strtolower((string) ($user->role->value ?? $user->role)) === 'ligue'
            && strtoupper((string) $user->fonction) === 'PRESIDENT_LIGUE'
            && (int) $user->ligue_id === $ligue->id;
    }

    /** Signature dessinée dans le navigateur (data URI PNG) → fichier PNG. */
    private function storeDrawing(string $dataUri, Ligue $ligue, string $type): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $m)
            || !($bytes = base64_decode($m[1], true)) || !str_starts_with($bytes, "\x89PNG")) {
            throw ValidationException::withMessages(['drawing' => __('messages.licence_signatures.bad_drawing')]);
        }
        $path = 'ligues/' . $ligue->id . '/signature-' . $type . '-' . Str::random(10) . '.png';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function deleteFile(?string $path): void
    {
        if ($path && !str_starts_with($path, 'http') && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Compte ligue : sa ligue ; fédération / superadmin : la ligue choisie (?ligue=). */
    private function ligue(Request $request): array
    {
        $ligues = Ligue::visibleTo($request->user())->orderBy('nom')->get();
        $id = $request->integer('ligue') ?: ($ligues->count() === 1 ? $ligues->first()->id : null);

        return [$ligues, $id ? $ligues->firstWhere('id', $id) : null];
    }
}
