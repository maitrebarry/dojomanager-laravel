@extends('layouts.admin')

@section('breadcrumbs')
    <nav aria-label="breadcrumb"><ol class="breadcrumb mb-1 small">
        <li class="breadcrumb-item"><a href="{{ route('admin.selections.index') }}">{{ __('messages.selections.title') }}</a></li>
        <li class="breadcrumb-item active">{{ $selection->ligue?->nom }}</li>
    </ol></nav>
@endsection

@section('actions')
    @php $L = 'messages.selections.'; @endphp
    <div class="d-flex flex-wrap gap-2">
        @if($canEdit)
            <a href="{{ route('admin.selections.prospection', $selection) }}" class="btn btn-primary shadow-sm"><i class="fas fa-magnifying-glass-chart me-1"></i> {{ __($L . 'prospection') }}</a>
            <button type="button" class="btn btn-outline-primary shadow-sm" id="btnAddAthlete"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'manual') }}</button>
        @endif
        <a href="{{ route('admin.selections.pdf', $selection) }}" target="_blank" class="btn btn-outline-secondary shadow-sm"><i class="fas fa-file-pdf me-1"></i> {{ __($L . 'pdf') }}</a>
    </div>
@endsection

@section('content')
@php
    $L = 'messages.selections.';
    $badge = ['brouillon' => 'secondary', 'envoyee' => 'warning text-dark', 'inscrite' => 'success'];
    $medalIcon = ['or' => '🥇', 'argent' => '🥈', 'bronze' => '🥉', 'participant' => ''];
    $all = $selection->athletes;
    $titulaires = $all->where('statut', 'titulaire')->count();
    $year = $selection->referenceYear();
    $kg = fn ($p) => $p !== null ? \App\Models\CompetitionCategory::formatKg((float) $p) . ' kg' : '—';
@endphp

{{-- Statut et actions d'envoi --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div>
            <div class="h5 mb-1">{{ $selection->titre }} <span class="badge bg-{{ $badge[$selection->statut] }} align-middle ms-1">{{ __($L . 'statut_' . $selection->statut) }}</span></div>
            <div class="small text-muted">
                <i class="fas fa-flag me-1"></i>{{ $selection->ligue?->nom }}
                @if($selection->competition) · <i class="fas fa-trophy me-1"></i>{{ $selection->competition->nom }}@endif
                @if($selection->date_competition) · <i class="fas fa-calendar me-1"></i>{{ $selection->date_competition->format('d/m/Y') }}@endif
                @if($selection->lieu) · <i class="fas fa-location-dot me-1"></i>{{ $selection->lieu }}@endif
                @if($selection->envoyee_at && $selection->statut !== 'brouillon') · {{ __($L . 'sent_on', ['date' => $selection->envoyee_at->format('d/m/Y')]) }}@endif
                @if($selection->inscrite_at) · {{ __($L . 'registered_on', ['date' => $selection->inscrite_at->format('d/m/Y')]) }}@endif
            </div>
        </div>
        <div class="ms-auto d-flex flex-wrap gap-2">
            @if($canEdit)
                <form method="POST" action="{{ route('admin.selections.send', $selection) }}" onsubmit="return dojoConfirmAction(this, @js(__($L . 'send_confirm')))">
                    @csrf <button type="submit" class="btn btn-success" @disabled($all->isEmpty())><i class="fas fa-paper-plane me-1"></i> {{ __($L . 'send') }}</button>
                </form>
            @endif
            @if($selection->statut === 'envoyee' && ($isLigue || $isFederation) && !auth()->user()->isReadOnly())
                <form method="POST" action="{{ route('admin.selections.reopen', $selection) }}" onsubmit="return dojoConfirmAction(this, @js(__($L . 'reopen_confirm')))">
                    @csrf <button type="submit" class="btn btn-outline-warning"><i class="fas fa-rotate-left me-1"></i> {{ $isLigue ? __($L . 'reopen') : __($L . 'reopen_federation') }}</button>
                </form>
            @endif
            @if($selection->statut === 'envoyee' && $isFederation)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#registerModal"><i class="fas fa-clipboard-check me-1"></i> {{ __($L . 'register') }}</button>
            @endif
            @if($selection->statut === 'inscrite' && $selection->competition)
                <a href="{{ route('admin.competitions.show', [$selection->competition, 'tab' => 'athletes']) }}" class="btn btn-outline-success"><i class="fas fa-trophy me-1"></i> {{ __($L . 'open_competition') }}</a>
            @endif
        </div>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- Chiffres --}}
<div class="row row-cols-2 row-cols-md-5 g-3 mb-3">
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_total') }}</div><div class="h4 mb-0">{{ $all->count() }}</div></div></div></div>
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_titulaires') }}</div><div class="h4 mb-0 text-success">{{ $titulaires }}</div></div></div></div>
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_remplacants') }}</div><div class="h4 mb-0 text-secondary">{{ $all->count() - $titulaires }}</div></div></div></div>
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_categories') }}</div><div class="h4 mb-0">{{ $groups->count() }}</div></div></div></div>
    <div class="col"><a href="#delegation" class="text-decoration-none"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_delegation') }}</div><div class="h4 mb-0 text-primary">{{ $delegation->count() }}</div></div></div></a></div>
</div>

{{-- Informations de la sélection (modifiables tant qu'elle est en brouillon) --}}
@if($canEdit)
    <details class="card border-0 shadow-sm mb-3" @if($errors->has('titre') || $errors->has('competition_id')) open @endif>
        <summary class="card-header bg-white fw-semibold" style="cursor: pointer;"><i class="fas fa-pen me-1 text-primary"></i> {{ __($L . 'infos') }}</summary>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.selections.update', $selection) }}" class="row g-2 align-items-end">
                @csrf @method('PUT')
                <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'titre') }} *</label><input type="text" name="titre" value="{{ old('titre', $selection->titre) }}" class="form-control form-control-sm" required maxlength="180"></div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">{{ __($L . 'national') }}</label>
                    <select name="competition_id" class="form-select form-select-sm">
                        <option value="">{{ __($L . 'national_none') }}</option>
                        @foreach($nationales as $c)<option value="{{ $c->id }}" @selected($selection->competition_id === $c->id)>{{ $c->nom }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label small mb-1">{{ __($L . 'date') }}</label><input type="date" name="date_competition" value="{{ $selection->date_competition?->toDateString() }}" class="form-control form-control-sm"></div>
                <div class="col-md-3"><label class="form-label small mb-1">{{ __($L . 'lieu') }}</label><input type="text" name="lieu" value="{{ $selection->lieu }}" class="form-control form-control-sm" maxlength="180"></div>
                <div class="col-md-9"><label class="form-label small mb-1">{{ __($L . 'observations') }}</label><input type="text" name="observations" value="{{ $selection->observations }}" class="form-control form-control-sm" maxlength="2000"></div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-sm btn-primary flex-grow-1"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
                </div>
            </form>
            <form method="POST" action="{{ route('admin.selections.destroy', $selection) }}" class="mt-2 text-end" onsubmit="return dojoConfirmDelete(this, @js(__($L . 'delete_confirm')))">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-link text-danger p-0"><i class="fas fa-trash me-1"></i> {{ __('messages.delete') }}</button>
            </form>
        </div>
    </details>
@elseif($selection->observations)
    <div class="alert alert-light border small"><i class="fas fa-comment me-1"></i> {{ $selection->observations }}</div>
@endif

{{-- Athlètes par catégorie --}}
<div class="card border-0 shadow-sm">
    @if($all->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="fas fa-people-group fa-2x d-block mb-2 opacity-50"></i>
            {{ __($L . 'empty') }}
            @if($canEdit)
                <div class="mt-3 d-flex justify-content-center gap-2">
                    <a href="{{ route('admin.selections.prospection', $selection) }}" class="btn btn-primary btn-sm"><i class="fas fa-magnifying-glass-chart me-1"></i> {{ __($L . 'prospection') }}</a>
                    <button type="button" class="btn btn-outline-primary btn-sm js-add"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'manual') }}</button>
                </div>
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __($L . 'col_athlete') }}</th>
                        <th>{{ __($L . 'col_naissance') }}</th>
                        <th class="text-end">{{ __($L . 'col_poids') }}</th>
                        <th>{{ __($L . 'col_club') }}</th>
                        <th>{{ __($L . 'col_origine') }}</th>
                        <th>{{ __($L . 'statut') }}</th>
                        @if($canEdit)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($groups as $label => $athletes)
                        @php $nbTit = $athletes->where('statut', 'titulaire')->count(); @endphp
                        <tr class="table-group-divider">
                            <td colspan="{{ $canEdit ? 7 : 6 }}" class="bg-light">
                                <span class="fw-bold text-primary">{{ $label }}</span>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">{{ $athletes->count() }}</span>
                                @if($nbTit > 1)<span class="badge bg-warning-subtle text-warning-emphasis ms-1"><i class="fas fa-triangle-exclamation me-1"></i>{{ __($L . 'several_titulaires', ['count' => $nbTit]) }}</span>@endif
                            </td>
                        </tr>
                        @foreach($athletes as $a)
                            @php
                                $editData = $a->only(['disciple_id', 'prenom', 'nom', 'sexe', 'lieu_naissance', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id', 'numero_licence', 'telephone', 'statut', 'observations']);
                                $editData['date_naissance'] = $a->date_naissance?->toDateString();
                                $editData['poids'] = $a->poids !== null ? (float) $a->poids : null;
                            @endphp
                            <tr id="a{{ $a->id }}">
                                <td>
                                    <div class="fw-semibold">{{ $a->fullName() }}</div>
                                    <div class="small text-muted">
                                        {{ $a->sexe ? __($L . 'sexe_' . $a->sexe) : '' }}
                                        @if($a->grade) · {{ $a->grade->nom_grade }}@endif
                                        @if($a->numero_licence) · {{ $a->numero_licence }}@endif
                                        @if($a->telephone) · {{ $a->telephone }}@endif
                                    </div>
                                </td>
                                <td class="small">
                                    {{ $a->date_naissance?->format('d/m/Y') ?? '—' }}
                                    @if($a->date_naissance)<div class="text-muted">{{ $year - $a->date_naissance->year }} ans</div>@endif
                                </td>
                                <td class="text-end text-nowrap">{{ $kg($a->poids) }}</td>
                                <td class="small">{{ $a->salle?->nom ?? $a->club ?? '—' }}</td>
                                <td class="small">
                                    @if($a->source === 'combat')
                                        <span class="badge bg-info-subtle text-info-emphasis" title="{{ $a->resultat_libelle }}">{{ $medalIcon[$a->resultat] ?? '' }} {{ __($L . 'result_' . ($a->resultat ?? 'participant')) }}</span>
                                        @if($a->victoires)<span class="text-muted">· {{ __($L . 'wins', ['count' => $a->victoires]) }}</span>@endif
                                        <div class="text-muted text-truncate" style="max-width: 240px;" title="{{ $a->resultat_libelle }}">{{ $a->sourceCompetition?->nom }}</div>
                                    @else
                                        <span class="badge bg-light text-secondary border">{{ __($L . 'source_manuel') }}</span>
                                    @endif
                                    @if($a->observations)<div class="text-muted fst-italic">{{ $a->observations }}</div>@endif
                                </td>
                                <td><span class="badge {{ $a->statut === 'titulaire' ? 'bg-success' : 'bg-secondary' }}">{{ __($L . $a->statut) }}</span></td>
                                @if($canEdit)
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-primary js-edit" title="{{ __($L . 'edit_athlete') }}"
                                            data-url="{{ route('admin.selections.athletes.update', [$selection, $a]) }}"
                                            data-athlete="{{ json_encode($editData) }}"><i class="fas fa-pen"></i></button>
                                        <form method="POST" action="{{ route('admin.selections.athletes.destroy', [$selection, $a]) }}" class="d-inline" onsubmit="return dojoConfirmDelete(this, @js(__($L . 'remove_confirm', ['name' => $a->fullName()])))">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-user-minus"></i></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Délégation qui accompagne les athlètes --}}
<div class="card border-0 shadow-sm mt-3" id="delegation">
    <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
        <span class="fw-semibold"><i class="fas fa-user-tie text-primary me-1"></i> {{ __($L . 'delegation') }}</span>
        <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $delegation->count() }}</span>
        @if($delegation->isNotEmpty() && !$delegation->contains('fonction', 'chef'))<span class="badge bg-warning-subtle text-warning-emphasis"><i class="fas fa-triangle-exclamation me-1"></i>{{ __($L . 'no_chef') }}</span>@endif
        @if($canEdit)<button type="button" class="btn btn-sm btn-outline-primary ms-auto js-add-delegue"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'add_delegue') }}</button>@endif
    </div>
    @if($delegation->isEmpty())
        <div class="card-body text-muted small">{{ __($L . 'delegation_help') }} {{ __($L . 'delegation_empty') }}</div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>{{ __($L . 'fonction') }}</th>
                        <th>{{ __($L . 'col_membre') }}</th>
                        <th>{{ __($L . 'grade') }}</th>
                        <th>{{ __($L . 'numero_licence') }}</th>
                        <th>{{ __($L . 'telephone') }}</th>
                        @if($canEdit)<th></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($delegation as $m)
                        @php $mData = $m->only(['disciple_id', 'fonction', 'fonction_precision', 'prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone', 'observations']); @endphp
                        <tr>
                            <td><span class="badge {{ $m->fonction === 'chef' ? 'bg-primary' : 'bg-light text-dark border' }}">{{ $m->fonctionLabel() }}</span></td>
                            <td><span class="fw-semibold">{{ $m->fullName() }}</span>@if($m->observations)<div class="small text-muted fst-italic">{{ $m->observations }}</div>@endif</td>
                            <td class="small">{{ $m->grade?->nom_grade ?? '—' }}</td>
                            <td class="small">{{ $m->numero_licence ?? '—' }}</td>
                            <td class="small text-nowrap">{{ $m->telephone ?? '—' }}</td>
                            @if($canEdit)
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary js-edit-delegue" title="{{ __($L . 'edit_delegue') }}" data-url="{{ route('admin.selections.delegues.update', [$selection, $m]) }}" data-delegue="{{ json_encode($mData) }}"><i class="fas fa-pen"></i></button>
                                    <form method="POST" action="{{ route('admin.selections.delegues.destroy', [$selection, $m]) }}" class="d-inline" onsubmit="return dojoConfirmDelete(this, @js(__($L . 'delegue_remove_confirm', ['name' => $m->fullName()])))">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-user-minus"></i></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Ajout manuel / modification d'un athlète --}}
@if($canEdit)
<div class="modal fade" id="athleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.selections.athletes.store', $selection) }}" class="modal-content" id="athleteForm" data-store="{{ route('admin.selections.athletes.store', $selection) }}">
            @csrf
            <input type="hidden" name="_method" value="POST" id="athleteMethod">
            <input type="hidden" name="disciple_id" id="fDisciple">
            <input type="hidden" name="_action_url" value="">
            <input type="hidden" name="_form" value="athlete">
            <div class="modal-header">
                <h5 class="modal-title" id="athleteTitle">{{ __($L . 'add_athlete') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 position-relative" id="pickerBox">
                    <label class="form-label small mb-1"><i class="fas fa-user-check me-1 text-primary"></i>{{ __($L . 'from_disciple') }}</label>
                    <input type="search" class="form-control form-control-sm" id="pickerSearch" placeholder="{{ __($L . 'from_disciple_placeholder') }}" autocomplete="off">
                    <div class="list-group position-absolute w-100 shadow-sm d-none" id="pickerList" style="z-index: 10; max-height: 260px; overflow-y: auto;"></div>
                </div>
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'prenom') }} *</label><input type="text" name="prenom" class="form-control form-control-sm" required maxlength="120"></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'nom') }} *</label><input type="text" name="nom" class="form-control form-control-sm" required maxlength="120"></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'sexe') }} *</label>
                        <select name="sexe" class="form-select form-select-sm" required>
                            <option value="">—</option>
                            <option value="M">{{ __($L . 'sexe_M') }}</option>
                            <option value="F">{{ __($L . 'sexe_F') }}</option>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label small mb-1" for="fNaissance">{{ __($L . 'date_naissance') }}</label><input type="date" name="date_naissance" id="fNaissance" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'lieu_naissance') }}</label><input type="text" name="lieu_naissance" class="form-control form-control-sm" maxlength="120"></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'poids') }}</label><input type="number" name="poids" step="0.1" min="10" max="250" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'groupe') }}</label>
                        <input type="text" name="groupe" class="form-control form-control-sm" list="groupesList" maxlength="60">
                        <datalist id="groupesList">@foreach(array_keys($presets) as $g)<option value="{{ $g }}">@endforeach</datalist>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'categorie') }}</label>
                        <input type="text" name="categorie" class="form-control form-control-sm" list="categoriesList" maxlength="40" placeholder="{{ __($L . 'categorie_placeholder') }}">
                        <datalist id="categoriesList"></datalist>
                    </div>
                    <div class="col-md-4 d-flex align-items-end"><div class="form-text small mb-1" id="autoHint">{{ __($L . 'auto_category') }}</div></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'salle') }}</label>
                        <select name="salle_id" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($salles as $s)<option value="{{ $s->id }}">{{ $s->nom }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'club') }}</label><input type="text" name="club" class="form-control form-control-sm" maxlength="150"></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'grade') }}</label>
                        <select name="grade_id" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($grades as $g)<option value="{{ $g->id }}">{{ $g->nom_grade }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'numero_licence') }}</label><input type="text" name="numero_licence" class="form-control form-control-sm" maxlength="50"></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'telephone') }}</label><input type="text" name="telephone" class="form-control form-control-sm" maxlength="40"></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'statut') }} *</label>
                        <select name="statut" class="form-select form-select-sm" required>
                            <option value="titulaire">{{ __($L . 'titulaire') }}</option>
                            <option value="remplacant">{{ __($L . 'remplacant') }}</option>
                        </select>
                    </div>
                    <div class="col-12"><label class="form-label small mb-1">{{ __($L . 'observations') }}</label><input type="text" name="observations" class="form-control form-control-sm" maxlength="255"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
            </div>
        </form>
    </div>
</div>
<div class="modal fade" id="delegueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.selections.delegues.store', $selection) }}" class="modal-content" id="delegueForm" data-store="{{ route('admin.selections.delegues.store', $selection) }}">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="_form" value="delegue">
            <input type="hidden" name="_action_url" value="">
            <input type="hidden" name="disciple_id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="delegueTitle">{{ __($L . 'add_delegue') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 position-relative js-picker-box">
                    <label class="form-label small mb-1"><i class="fas fa-user-check me-1 text-primary"></i>{{ __($L . 'from_disciple') }}</label>
                    <input type="search" class="form-control form-control-sm js-picker-search" placeholder="{{ __($L . 'from_disciple_placeholder') }}" autocomplete="off">
                    <div class="list-group position-absolute w-100 shadow-sm d-none js-picker-list" style="z-index: 10; max-height: 240px; overflow-y: auto;"></div>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">{{ __($L . 'fonction') }} *</label>
                        <select name="fonction" class="form-select form-select-sm" required>
                            @foreach(\App\Models\SelectionDelegue::FONCTIONS as $f)<option value="{{ $f }}">{{ __($L . 'fonction_' . $f) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label small mb-1">{{ __($L . 'fonction_precision') }}</label><input type="text" name="fonction_precision" class="form-control form-control-sm" maxlength="80" placeholder="{{ __($L . 'fonction_precision_placeholder') }}"></div>
                    <div class="col-6"><label class="form-label small mb-1">{{ __($L . 'prenom') }} *</label><input type="text" name="prenom" class="form-control form-control-sm" required maxlength="120"></div>
                    <div class="col-6"><label class="form-label small mb-1">{{ __($L . 'nom') }} *</label><input type="text" name="nom" class="form-control form-control-sm" required maxlength="120"></div>
                    <div class="col-6">
                        <label class="form-label small mb-1">{{ __($L . 'sexe') }}</label>
                        <select name="sexe" class="form-select form-select-sm"><option value="">—</option><option value="M">{{ __($L . 'sexe_M') }}</option><option value="F">{{ __($L . 'sexe_F') }}</option></select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">{{ __($L . 'grade') }}</label>
                        <select name="grade_id" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($grades as $g)<option value="{{ $g->id }}">{{ $g->nom_grade }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label small mb-1">{{ __($L . 'numero_licence') }}</label><input type="text" name="numero_licence" class="form-control form-control-sm" maxlength="50"></div>
                    <div class="col-6"><label class="form-label small mb-1">{{ __($L . 'telephone') }}</label><input type="text" name="telephone" class="form-control form-control-sm" maxlength="40"></div>
                    <div class="col-12"><label class="form-label small mb-1">{{ __($L . 'observations') }}</label><input type="text" name="observations" class="form-control form-control-sm" maxlength="255"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Fédération : inscription dans la compétition nationale --}}
@if($selection->statut === 'envoyee' && $isFederation)
<div class="modal fade" id="registerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.selections.register', $selection) }}" class="modal-content" onsubmit="return dojoConfirmAction(this)">
            @csrf
            <div class="modal-header"><h5 class="modal-title">{{ __($L . 'register') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button></div>
            <div class="modal-body">
                @if($nationales->isEmpty())
                    <div class="alert alert-warning mb-0">{{ __($L . 'register_none') }}</div>
                @else
                    <label class="form-label small mb-1">{{ __($L . 'national') }}</label>
                    <select name="competition_id" class="form-select mb-2" required>
                        @foreach($nationales as $c)<option value="{{ $c->id }}" @selected($selection->competition_id === $c->id)>{{ $c->nom }}{{ $c->date_competition ? ' — ' . $c->date_competition->format('d/m/Y') : '' }}</option>@endforeach
                    </select>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="remplacants" value="1" id="regRemp">
                        <label class="form-check-label" for="regRemp">{{ __($L . 'register_remplacants') }}</label>
                    </div>
                    <div class="small text-muted">{{ __($L . 'register_help') }}</div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                @if($nationales->isNotEmpty())<button type="submit" class="btn btn-primary"><i class="fas fa-clipboard-check me-1"></i> {{ __($L . 'register') }}</button>@endif
            </div>
        </form>
    </div>
</div>
@endif

@if($canEdit)
@php
    $pickerDisciples = $disciples->map(fn ($d) => [
        'id' => $d->id, 'prenom' => $d->prenom, 'nom' => $d->nom, 'sexe' => in_array($d->sexe, ['M', 'F'], true) ? $d->sexe : '',
        'date_naissance' => $d->date_naissance?->toDateString(), 'salle_id' => $d->salle_id, 'salle' => $d->salle?->nom,
        'grade_id' => $d->grade_id, 'numero_licence' => $d->nmle, 'telephone' => $d->telephone,
    ])->values();
    $oldInput = \Illuminate\Support\Arr::except(old(), ['_token', '_method', '_action_url', '_form']);
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    var T = { add: @json(__($L . 'add_athlete')), edit: @json(__($L . 'edit_athlete')) };
    var PRESETS = @json($presets);
    var YEAR = {{ $year }};
    var DISCIPLES = {!! json_encode($pickerDisciples, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};

    var modalEl = document.getElementById('athleteModal'), modal = new bootstrap.Modal(modalEl);
    var form = document.getElementById('athleteForm'), method = document.getElementById('athleteMethod');
    var native = form.querySelector('input[name="date_naissance"]');
    var pickerBox = document.getElementById('pickerBox'), search = document.getElementById('pickerSearch'), list = document.getElementById('pickerList');
    var fields = ['prenom', 'nom', 'sexe', 'lieu_naissance', 'poids', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id', 'numero_licence', 'telephone', 'statut', 'observations'];

    function setDate(v) { native.value = v || ''; native.dispatchEvent(new Event('input', { bubbles: true })); }
    function fill(data) {
        fields.forEach(function (f) { if (form.elements[f]) form.elements[f].value = data[f] != null ? data[f] : ''; });
        if (!form.elements.statut.value) form.elements.statut.value = 'titulaire';
        document.getElementById('fDisciple').value = data.disciple_id || '';
        // Catégorie déjà saisie (modification) : gardée telle quelle ; sinon proposée.
        form.elements.groupe.dataset.manual = data.groupe ? '1' : '';
        form.elements.categorie.dataset.manual = data.categorie ? '1' : '';
        setDate(data.date_naissance);
        refreshCategories();
    }
    function open(data, url) {
        form.reset();
        fill(data || {});
        form.action = url || form.dataset.store;
        form.elements._action_url.value = url || '';
        method.value = url ? 'PUT' : 'POST';
        document.getElementById('athleteTitle').textContent = url ? T.edit : T.add;
        pickerBox.style.display = url ? 'none' : '';
        search.value = ''; list.classList.add('d-none');
        modal.show();
    }
    document.querySelectorAll('#btnAddAthlete, .js-add').forEach(function (b) { b.addEventListener('click', function () { open(); }); });
    document.querySelectorAll('.js-edit').forEach(function (b) {
        b.addEventListener('click', function () { open(JSON.parse(b.dataset.athlete), b.dataset.url); });
    });

    // ---- Choix d'un disciple de la ligue : ses infos remplissent le formulaire ----
    var norm = function (s) { return (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    search.addEventListener('input', function () {
        var q = norm(search.value.trim());
        list.innerHTML = '';
        if (q.length < 2) { list.classList.add('d-none'); return; }
        DISCIPLES.filter(function (d) { return norm(d.prenom + ' ' + d.nom + ' ' + d.nom + ' ' + d.prenom + ' ' + (d.numero_licence || '')).indexOf(q) !== -1; })
            .slice(0, 30).forEach(function (d) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action py-1 small';
                b.textContent = d.prenom + ' ' + d.nom.toUpperCase() + (d.salle ? ' — ' + d.salle : '') + (d.date_naissance ? ' (' + d.date_naissance.slice(0, 4) + ')' : '');
                b.addEventListener('click', function () {
                    fill(Object.assign({}, d, { disciple_id: d.id, statut: form.elements.statut.value }));
                    search.value = b.textContent; list.classList.add('d-none');
                    form.elements.poids.focus();
                });
                list.appendChild(b);
            });
        list.classList.toggle('d-none', !list.children.length);
    });

    // ---- Catégorie proposée : groupe d'âge (âge sportif) puis limite de poids ----
    function suggest() {
        var sexe = form.elements.sexe.value, year = native.value ? parseInt(native.value.slice(0, 4), 10) : null;
        var poids = parseFloat(form.elements.poids.value);
        var groupe = form.elements.groupe.value;
        if (year && !form.elements.groupe.dataset.manual) {
            // Premier groupe d'âge qui convient (« Seniors » avant « Seniors olympiques »).
            var age = YEAR - year;
            groupe = Object.keys(PRESETS).find(function (g) {
                var p = PRESETS[g];
                return (p.age_min == null || age >= p.age_min) && (p.age_max == null || age <= p.age_max);
            }) || groupe;
            form.elements.groupe.value = groupe;
        }
        refreshCategories();
        var limits = PRESETS[groupe] && sexe ? PRESETS[groupe][sexe] : null;
        if (limits && !isNaN(poids) && !form.elements.categorie.dataset.manual) {
            var prev = null, label = '';
            for (var i = 0; i < limits.length; i++) {
                if (limits[i] === null) { label = '+' + prev + ' kg'; break; }
                if (poids <= limits[i]) { label = '-' + limits[i] + ' kg'; break; }
                prev = limits[i];
            }
            if (!label && prev !== null) label = '+' + prev + ' kg';
            form.elements.categorie.value = label;
        }
    }
    function refreshCategories() {
        var dl = document.getElementById('categoriesList'); dl.innerHTML = '';
        var p = PRESETS[form.elements.groupe.value], sexe = form.elements.sexe.value;
        if (!p || !sexe || !p[sexe]) return;
        var prev = null;
        p[sexe].forEach(function (l) {
            var o = document.createElement('option'); o.value = l === null ? '+' + prev + ' kg' : '-' + l + ' kg'; dl.appendChild(o);
            if (l !== null) prev = l;
        });
    }
    ['groupe', 'categorie'].forEach(function (f) {
        form.elements[f].addEventListener('input', function (e) { if (e.isTrusted) form.elements[f].dataset.manual = form.elements[f].value ? '1' : ''; });
    });
    form.elements.sexe.addEventListener('change', suggest);
    form.elements.poids.addEventListener('input', suggest);
    native.addEventListener('change', suggest);
    native.addEventListener('input', suggest);

    // ---- Délégation : ajout / modification, choix possible d'un disciple ----
    var dModalEl = document.getElementById('delegueModal'), dModal = new bootstrap.Modal(dModalEl), dForm = document.getElementById('delegueForm');
    var dFields = ['fonction', 'fonction_precision', 'prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone', 'observations', 'disciple_id'];
    var TD = { add: @json(__($L . 'add_delegue')), edit: @json(__($L . 'edit_delegue')) };
    function openDelegue(data, url) {
        dForm.reset();
        data = data || {};
        dFields.forEach(function (f) { dForm.elements[f].value = data[f] != null ? data[f] : ''; });
        if (!dForm.elements.fonction.value) dForm.elements.fonction.value = 'coach';
        dForm.action = url || dForm.dataset.store;
        dForm.elements._method.value = url ? 'PUT' : 'POST';
        dForm.elements._action_url.value = url || '';
        document.getElementById('delegueTitle').textContent = url ? TD.edit : TD.add;
        dForm.querySelector('.js-picker-box').style.display = url ? 'none' : '';
        dModal.show();
    }
    document.querySelectorAll('.js-add-delegue').forEach(function (b) { b.addEventListener('click', function () { openDelegue(); }); });
    document.querySelectorAll('.js-edit-delegue').forEach(function (b) { b.addEventListener('click', function () { openDelegue(JSON.parse(b.dataset.delegue), b.dataset.url); }); });
    (function () {
        var input = dForm.querySelector('.js-picker-search'), box = dForm.querySelector('.js-picker-list');
        input.addEventListener('input', function () {
            var q = norm(input.value.trim()); box.innerHTML = '';
            if (q.length < 2) { box.classList.add('d-none'); return; }
            DISCIPLES.filter(function (d) { return norm(d.prenom + ' ' + d.nom + ' ' + d.nom + ' ' + d.prenom).indexOf(q) !== -1; }).slice(0, 30).forEach(function (d) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action py-1 small';
                b.textContent = d.prenom + ' ' + d.nom.toUpperCase() + (d.salle ? ' — ' + d.salle : '');
                b.addEventListener('click', function () {
                    ['prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone'].forEach(function (f) { dForm.elements[f].value = d[f] != null ? d[f] : ''; });
                    dForm.elements.disciple_id.value = d.id;
                    input.value = b.textContent; box.classList.add('d-none');
                });
                box.appendChild(b);
            });
            box.classList.toggle('d-none', !box.children.length);
        });
    })();

    @if($errors->any() && old('prenom') && old('_form') === 'delegue')
        openDelegue({!! json_encode($oldInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode(old("_action_url") ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});
    @elseif($errors->any() && old('prenom'))
        open({!! json_encode($oldInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode(old("_action_url") ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});
    @endif
});
</script>
@endif
@endsection
