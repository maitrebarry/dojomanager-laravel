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
            <button type="button" class="btn btn-outline-primary shadow-sm js-add" id="btnAddAthlete" data-epreuve="combat"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'manual') }}</button>
            <button type="button" class="btn btn-outline-primary shadow-sm js-add" data-epreuve="forme"><i class="fas fa-person-walking me-1"></i> {{ __($L . 'add_forme', ['forms' => $forms['label']]) }}</button>
        @endif
        <div class="btn-group shadow-sm">
            <a href="{{ route('admin.selections.pdf', $selection) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-print me-1"></i> {{ __($L . 'pdf') }}</a>
            <a href="{{ route('admin.selections.pdf', [$selection, 'version' => 'federation']) }}" target="_blank" class="btn btn-outline-secondary" title="{{ __($L . 'pdf_federation_help') }}"><i class="fas fa-file-pdf me-1"></i> {{ __($L . 'pdf_federation') }}</a>
            @if($mission)
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#missionModal"><i class="fas fa-file-signature me-1"></i> {{ __($L . 'mission') }}</button>
            @else
                <a href="{{ route('admin.selections.mission', $selection) }}" target="_blank" class="btn btn-outline-secondary"><i class="fas fa-file-signature me-1"></i> {{ __($L . 'mission') }}</a>
            @endif
        </div>
        @if($cards)
            <div class="btn-group shadow-sm">
                <button type="button" class="btn btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" @disabled(!$cards['all'])>
                    <i class="fas fa-id-card me-1"></i> {{ __($L . 'cards') }} <span class="badge bg-dark ms-1">{{ $cards['count'] }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item {{ $cards['all'] ? '' : 'disabled' }}" href="{{ $cards['all'] ?? '#' }}"><i class="fas fa-users me-2"></i>{{ __($L . 'cards_all') }}</a></li>
                    <li><a class="dropdown-item {{ $cards['athletes'] ? '' : 'disabled' }}" href="{{ $cards['athletes'] ?? '#' }}"><i class="fas fa-user-ninja me-2"></i>{{ __($L . 'cards_athletes') }}</a></li>
                    <li><a class="dropdown-item {{ $cards['delegation'] ? '' : 'disabled' }}" href="{{ $cards['delegation'] ?? '#' }}"><i class="fas fa-people-group me-2"></i>{{ __($L . 'cards_delegation') }}</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('admin.licences-regionales.signatures') }}"><i class="fas fa-signature me-2"></i>{{ __('messages.licence_signatures.menu') }}</a></li>
                    <li><span class="dropdown-item-text small text-muted" style="max-width: 320px; white-space: normal;">{{ __($L . 'cards_help') }}</span></li>
                </ul>
            </div>
        @endif
        @if($licences)
            <button type="button" class="btn btn-success shadow-sm" data-bs-toggle="modal" data-bs-target="#payModal"><i class="fas fa-hand-holding-dollar me-1"></i> {{ __('messages.licences_regionales.pay_selected') }}@if($licences['unpaid']) <span class="badge bg-light text-success ms-1">{{ $licences['unpaid'] }}</span>@endif</button>
        @endif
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
    $formsLabel = $forms['label'];
    $nbForme = $all->where('epreuve', 'forme')->count();
@endphp
@if($completed)
<div class="alert alert-info alert-dismissible fade show small py-2"><i class="fas fa-wand-magic-sparkles me-1"></i>{{ trans_choice($L . 'completed_auto', $completed, ['count' => $completed]) }}<button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="{{ __('messages.cancel') }}"></button></div>
@endif

@if(session('licenceReceipt'))
    <div class="alert alert-success d-flex flex-wrap align-items-center gap-2">
        <i class="fas fa-receipt"></i> {{ __('messages.licences_regionales.receipt_ready') }}
        <a href="{{ session('licenceReceipt') }}" target="_blank" class="btn btn-sm btn-success ms-auto"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.licences_regionales.open_receipt') }}</a>
    </div>
@endif

{{-- Statut et actions d'envoi --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div>
            <div class="h5 mb-1">{{ $selection->titre }} <span class="badge bg-{{ $badge[$selection->statut] }} align-middle ms-1">{{ __($L . 'statut_' . $selection->statut) }}</span></div>
            <div class="small text-muted">
                <i class="fas fa-flag me-1"></i>{{ $selection->ligue?->nom }}
                @if($selection->competition) · <i class="fas fa-trophy me-1"></i>{{ $selection->competition->nom }}@endif
                @if($selection->datesLabel()) · <i class="fas fa-calendar me-1"></i>{{ $selection->datesLabel() }}@endif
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

@if($cards && ($cards['athletes_without']->isNotEmpty() || $cards['delegues_without']->isNotEmpty()))
<div class="alert alert-warning small d-flex flex-wrap align-items-center gap-2">
    <div class="flex-grow-1">
        <i class="fas fa-id-card me-1"></i>
        @if($cards['athletes_without']->isNotEmpty())
            <strong>{{ trans_choice($L . 'cards_athletes_without', $cards['athletes_without']->count(), ['count' => $cards['athletes_without']->count()]) }}</strong>
            <span class="text-muted">{{ $cards['athletes_without']->map->fullName()->take(12)->implode(', ') }}{{ $cards['athletes_without']->count() > 12 ? '…' : '' }}</span>
        @endif
        @if($cards['delegues_without']->isNotEmpty())
            <div class="mt-1">{{ trans_choice($L . 'cards_delegues_without', $cards['delegues_without']->count(), ['count' => $cards['delegues_without']->count()]) }}
                <span class="text-muted">{{ $cards['delegues_without']->map(fn ($d) => trim($d->prenom . ' ' . mb_strtoupper($d->nom)))->implode(', ') }}</span></div>
        @endif
    </div>
    @if($cards['athletes_without']->isNotEmpty() && !auth()->user()->isReadOnly())
        <form method="POST" action="{{ route('admin.selections.fiches', $selection) }}" onsubmit="return dojoConfirmAction(this, @js(__($L . 'fiches_confirm')))">
            @csrf <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'fiches_create') }}</button>
        </form>
    @endif
</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- Chiffres --}}
<div class="row row-cols-2 row-cols-md-5 g-3 mb-3">
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_titulaires') }}</div><div class="h4 mb-0 text-success">{{ $titulaires }}</div></div></div></div>
    <div class="col"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_remplacants') }}</div><div class="h4 mb-0 text-secondary">{{ $all->count() - $titulaires }}</div></div></div></div>
    <div class="col"><a href="#section-combat" class="text-decoration-none"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small"><i class="fas fa-hand-fist me-1"></i>{{ __($L . 'stats_combat') }}</div><div class="h4 mb-0">{{ $all->count() - $nbForme }}</div></div></div></a></div>
    <div class="col"><a href="#section-forme" class="text-decoration-none"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small"><i class="fas fa-person-walking me-1"></i>{{ $formsLabel }}</div><div class="h4 mb-0">{{ $nbForme }}</div></div></div></a></div>
    <div class="col"><a href="#delegation" class="text-decoration-none"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __($L . 'stats_delegation') }}</div><div class="h4 mb-0 text-primary">{{ $delegation->count() }}</div></div></div></a></div>
</div>

{{-- Fiches : ce qui manque à chacun (photo, naissance, grade…), à compléter --}}
@php
    $missAthletes = $all->mapWithKeys(fn ($a) => [$a->id => \App\Support\SelectionFiche::missing($a)]);
    $missDelegues = $delegation->mapWithKeys(fn ($d) => [$d->id => \App\Support\SelectionFiche::missing($d)]);
    $missAll = $missAthletes->values()->concat($missDelegues->values());
    $ficheTotal = $missAll->count();
    $ficheDone = $missAll->filter(fn ($m) => empty($m))->count();
    $missCounts = $missAll->flatten()->countBy();
    $missOrder = ['photo', 'naissance', 'sexe', 'grade', 'licence', 'telephone', 'club', 'poids', 'fiche'];
    $thumb = function ($p) {
        // Miniature (quelques Ko) au lieu de la photo d'origine (souvent plusieurs Mo).
        $url = \App\Support\Miniature::url(\App\Support\SelectionFiche::photoPath($p));
        return $url
            ? '<img src="' . e($url) . '" alt="" loading="lazy" decoding="async" class="rounded-circle border flex-shrink-0" style="width:38px;height:38px;object-fit:cover;">'
            : '<span class="rounded-circle border border-danger-subtle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:38px;height:38px;"><i class="fas fa-camera"></i></span>';
    };
@endphp
@if($ficheTotal)
<div class="card border-0 shadow-sm mb-3" id="fiches">
    <div class="card-body py-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="fw-semibold me-2"><i class="fas fa-clipboard-user me-1 text-primary"></i>{{ __($L . 'fiches_title') }}</div>
            <div class="flex-grow-1" style="min-width: 160px; max-width: 320px;">
                <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="{{ $ficheDone }}" aria-valuemin="0" aria-valuemax="{{ $ficheTotal }}">
                    <div class="progress-bar {{ $ficheDone === $ficheTotal ? 'bg-success' : 'bg-warning' }}" style="width: {{ round(100 * $ficheDone / $ficheTotal) }}%"></div>
                </div>
            </div>
            <div class="small"><strong>{{ __($L . 'fiches_complete', ['done' => $ficheDone, 'total' => $ficheTotal]) }}</strong></div>
        </div>
        @if($ficheDone < $ficheTotal)
            <div class="d-flex flex-wrap align-items-center gap-1 mt-2" id="missFilters">
                <span class="small text-muted me-1">{{ __($L . 'filter_show') }}</span>
                <button type="button" class="btn btn-sm btn-outline-secondary active js-miss" data-miss="">{{ __($L . 'filter_everyone') }}</button>
                <button type="button" class="btn btn-sm btn-outline-danger js-miss" data-miss="any">{{ __($L . 'filter_incomplete') }} <span class="badge bg-danger ms-1">{{ $ficheTotal - $ficheDone }}</span></button>
                @foreach($missOrder as $k)
                    @if($missCounts->get($k))
                        <button type="button" class="btn btn-sm btn-outline-secondary js-miss" data-miss="{{ $k }}">{{ __($L . 'miss_' . $k) }} <span class="badge bg-secondary ms-1">{{ $missCounts->get($k) }}</span></button>
                    @endif
                @endforeach
            </div>
            @if($canEdit)<div class="small text-muted mt-1"><i class="fas fa-hand-pointer me-1"></i>{{ __($L . 'complete_hint') }}</div>@endif
        @endif
    </div>
</div>
@endif

{{-- Informations de la sélection (modifiables tant qu'elle est en brouillon) --}}
@if($canEdit)
    <details class="card border-0 shadow-sm mb-3" @if($errors->has('titre') || $errors->has('competition_id') || $errors->has('date_fin')) open @endif>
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
                <div class="col-md-2"><label class="form-label small mb-1">{{ __($L . 'date_debut') }}</label><input type="date" name="date_competition" value="{{ $selection->date_competition?->toDateString() }}" class="form-control form-control-sm"></div>
                <div class="col-md-3"><label class="form-label small mb-1">{{ __($L . 'date_fin') }}</label><input type="date" name="date_fin" value="{{ $selection->date_fin?->toDateString() }}" class="form-control form-control-sm"></div>
                <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'lieu') }}</label><input type="text" name="lieu" value="{{ $selection->lieu }}" class="form-control form-control-sm" maxlength="180"></div>
                <div class="col-md-5"><label class="form-label small mb-1">{{ __($L . 'observations') }}</label><input type="text" name="observations" value="{{ $selection->observations }}" class="form-control form-control-sm" maxlength="2000"></div>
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

{{-- Athlètes par épreuve puis par catégorie --}}
@if($all->isEmpty())
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center text-muted py-5">
            <i class="fas fa-people-group fa-2x d-block mb-2 opacity-50"></i>
            {{ __($L . 'empty') }}
            @if($canEdit)
                <div class="mt-3 d-flex flex-wrap justify-content-center gap-2">
                    <a href="{{ route('admin.selections.prospection', $selection) }}" class="btn btn-primary btn-sm"><i class="fas fa-magnifying-glass-chart me-1"></i> {{ __($L . 'prospection') }}</a>
                    <button type="button" class="btn btn-outline-primary btn-sm js-add" data-epreuve="combat"><i class="fas fa-user-plus me-1"></i> {{ __($L . 'manual') }}</button>
                    <button type="button" class="btn btn-outline-primary btn-sm js-add" data-epreuve="forme"><i class="fas fa-person-walking me-1"></i> {{ __($L . 'add_forme', ['forms' => $formsLabel]) }}</button>
                </div>
            @endif
        </div>
    </div>
@else
    @foreach(['combat' => 'fa-hand-fist', 'forme' => 'fa-person-walking'] as $epreuve => $icon)
        @php $sectionGroups = $groups[$epreuve]; $isForme = $epreuve === 'forme'; @endphp
        <div class="card border-0 shadow-sm mb-3" id="section-{{ $epreuve }}">
            <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold"><i class="fas {{ $icon }} text-primary me-1"></i> {{ $isForme ? $formsLabel : __($L . 'section_combat') }}</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $sectionGroups->flatten()->count() }}</span>
                @if($canEdit)
                    <div class="ms-auto d-flex gap-2">
                        @unless($isForme)<a href="{{ route('admin.selections.prospection', $selection) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-magnifying-glass-chart me-1"></i> {{ __($L . 'prospection') }}</a>@endunless
                        <button type="button" class="btn btn-sm btn-outline-primary js-add" data-epreuve="{{ $epreuve }}"><i class="fas fa-user-plus me-1"></i> {{ $isForme ? __($L . 'add_forme', ['forms' => $formsLabel]) : __($L . 'manual') }}</button>
                    </div>
                @endif
            </div>
            @if($sectionGroups->isEmpty())
                <div class="card-body text-muted small">
                    {{ $isForme ? __($L . 'forme_empty', ['forms' => $formsLabel]) : __($L . 'combat_empty') }}
                    @if($isForme && $canEdit)<div class="mt-1"><i class="fas fa-circle-info me-1"></i>{{ __($L . 'forme_prospection_note', ['forms' => $formsLabel]) }}</div>@endif
                </div>
            @else
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __($L . 'col_athlete') }}</th>
                                <th>{{ __($L . 'col_naissance') }}</th>
                                <th class="{{ $isForme ? '' : 'text-end' }}">{{ $isForme ? __($L . 'equipe') : __($L . 'col_poids') }}</th>
                                <th>{{ __($L . 'col_club') }}</th>
                                <th>{{ __($L . 'col_origine') }}</th>
                                <th>{{ __($L . 'statut') }}</th>
                                @if($canEdit)<th></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sectionGroups as $label => $athletes)
                                @php
                                    $nbTit = $athletes->where('statut', 'titulaire')->count();
                                    // Paires / équipes : effectif et mixité des titulaires.
                                    $teamIssues = [];
                                    if ($isForme) {
                                        foreach ($athletes->where('statut', 'titulaire')->whereNotNull('equipe')->groupBy('equipe') as $eq => $members) {
                                            $type = $members->first()->forme_type;
                                            $size = \App\Models\SelectionAthlete::FORME_SIZE[$type] ?? null;
                                            if ($size && $members->count() !== $size) {
                                                $teamIssues[] = __($L . 'team_incomplete', ['equipe' => $eq, 'count' => $members->count(), 'size' => $size]);
                                            } elseif ($type === 'paire' && $members->pluck('sexe')->unique()->count() < 2) {
                                                $teamIssues[] = __($L . 'team_not_mixed', ['equipe' => $eq]);
                                            }
                                        }
                                    }
                                @endphp
                                <tr class="table-group-divider">
                                    <td colspan="{{ $canEdit ? 7 : 6 }}" class="bg-light">
                                        <span class="fw-bold text-primary">{{ $label }}</span>
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">{{ $athletes->count() }}</span>
                                        @if(!$isForme && $nbTit > 1)<span class="badge bg-warning-subtle text-warning-emphasis ms-1"><i class="fas fa-triangle-exclamation me-1"></i>{{ __($L . 'several_titulaires', ['count' => $nbTit]) }}</span>@endif
                                        @foreach($teamIssues as $issue)<span class="badge bg-warning-subtle text-warning-emphasis ms-1"><i class="fas fa-triangle-exclamation me-1"></i>{{ $issue }}</span>@endforeach
                                    </td>
                                </tr>
                                @foreach($athletes as $a)
                                    @php
                                        $editData = $a->only(['disciple_id', 'epreuve', 'forme_type', 'equipe', 'prenom', 'nom', 'sexe', 'lieu_naissance', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id', 'numero_licence', 'telephone', 'statut', 'observations']);
                                        $editData['date_naissance'] = $a->date_naissance?->toDateString();
                                        // Date du grade : celle de la sélection, sinon celle de la fiche d'origine.
                                        $editData['date_obtention_grade'] = ($a->date_obtention_grade ?? $a->disciple?->date_obtention_grade ?? $a->ceintureNoire?->date_obtention_grade)?->toDateString();
                                        $editData['poids'] = $a->poids !== null ? (float) $a->poids : null;
                                        $editData['photo_url'] = \App\Support\SelectionFiche::photoUrl($a);
                                        $miss = $missAthletes[$a->id] ?? [];
                                    @endphp
                                    <tr id="a{{ $a->id }}" class="js-person" data-missing="{{ implode(' ', $miss) }}">
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                {!! $thumb($a) !!}
                                                <div>
                                                    <div class="fw-semibold">{{ $a->fullName() }}</div>
                                                    <div class="small text-muted">
                                                        {{ $a->sexe ? __($L . 'sexe_' . $a->sexe) : '' }}
                                                        @if($a->grade) · {{ $a->grade->nom_grade }}@endif
                                                        @if($a->numero_licence) · {{ $a->numero_licence }}@endif
                                                        @if($a->telephone) · {{ $a->telephone }}@endif
                                                    </div>
                                                    @if($miss)
                                                        <div class="mt-1">@foreach($miss as $k)<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle me-1 {{ $canEdit ? 'js-complete' : '' }}" @if($canEdit) role="button" title="{{ __($L . 'complete_hint') }}" @endif><i class="fas fa-circle-exclamation me-1"></i>{{ __($L . 'miss_' . $k) }}</span>@endforeach</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td class="small">
                                            {{ $a->date_naissance?->format('d/m/Y') ?? '—' }}
                                            @if($a->date_naissance)<div class="text-muted">{{ $year - $a->date_naissance->year }} ans</div>@endif
                                        </td>
                                        @if($isForme)
                                            <td class="small">{{ $a->equipe ?? '—' }}</td>
                                        @else
                                            <td class="text-end text-nowrap">{{ $kg($a->poids) }}</td>
                                        @endif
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
    @endforeach
@endif

{{-- Délégation qui accompagne les athlètes --}}
<div class="card border-0 shadow-sm" id="delegation">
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
                        @php
                            $mData = $m->only(['fonction', 'fonction_precision', 'prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone', 'observations', 'qualite', 'origine']);
                            $mData['personne'] = $m->personKey();
                            $mData['photo_url'] = \App\Support\SelectionFiche::photoUrl($m);
                            $miss = $missDelegues[$m->id] ?? [];
                        @endphp
                        <tr class="js-person" data-missing="{{ implode(' ', $miss) }}">
                            <td><span class="badge {{ $m->fonction === 'chef' ? 'bg-primary' : 'bg-light text-dark border' }}">{{ $m->fonctionLabel() }}</span></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    {!! $thumb($m) !!}
                                    <div>
                                        <span class="fw-semibold">{{ $m->fullName() }}</span>
                                        @if($m->origine)<span class="badge {{ ['bureau' => 'bg-primary-subtle text-primary-emphasis', 'maitre' => 'bg-success-subtle text-success-emphasis', 'disciple' => 'bg-secondary-subtle text-secondary-emphasis'][$m->origine] ?? 'bg-light' }} ms-1">{{ __($L . 'kind_' . $m->origine) }}</span>@endif
                                        @if($m->qualite)<div class="small text-muted">{{ $m->qualite }}</div>@endif
                                        @if($m->observations)<div class="small text-muted fst-italic">{{ $m->observations }}</div>@endif
                                        @if($miss)
                                            <div class="mt-1">@foreach($miss as $k)<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle me-1 {{ $canEdit ? 'js-complete' : '' }}" @if($canEdit) role="button" title="{{ __($L . 'complete_hint') }}" @endif><i class="fas fa-circle-exclamation me-1"></i>{{ __($L . 'miss_' . $k) }}</span>@endforeach</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="small">{{ $m->gradeLabel() ?? '—' }}</td>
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
        <form method="POST" action="{{ route('admin.selections.athletes.store', $selection) }}" class="modal-content" id="athleteForm" enctype="multipart/form-data" data-store="{{ route('admin.selections.athletes.store', $selection) }}">
            @csrf
            <input type="hidden" name="_method" value="POST" id="athleteMethod">
            <input type="hidden" name="disciple_id" id="fDisciple">
            <input type="hidden" name="personne" id="fPersonne">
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
                <div class="row g-2 mb-2 p-2 rounded bg-light">
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'epreuve') }} *</label>
                        <select name="epreuve" class="form-select form-select-sm" required>
                            <option value="combat">{{ __($L . 'epreuve_combat') }}</option>
                            <option value="forme">{{ $forms['label'] }}</option>
                        </select>
                    </div>
                    <div class="col-md-4 js-forme">
                        <label class="form-label small mb-1">{{ __($L . 'forme_type') }} *</label>
                        <select name="forme_type" class="form-select form-select-sm">
                            @foreach(\App\Models\SelectionAthlete::FORME_TYPES as $t)<option value="{{ $t }}">{{ __($L . 'forme_' . $t) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4 js-forme js-team">
                        <label class="form-label small mb-1">{{ __($L . 'equipe') }}</label>
                        <input type="text" name="equipe" class="form-control form-control-sm" maxlength="60" placeholder="{{ __($L . 'equipe_placeholder') }}" list="equipesList" title="{{ __($L . 'equipe_help') }}">
                        <datalist id="equipesList">@foreach($all->where('epreuve', 'forme')->pluck('equipe')->filter()->unique() as $eq)<option value="{{ $eq }}">@endforeach</datalist>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3 mb-2 p-2 rounded border border-dashed">
                    <img src="" alt="" class="rounded border js-photo-preview d-none" style="width:72px;height:88px;object-fit:cover;">
                    <span class="rounded border bg-light text-muted d-inline-flex align-items-center justify-content-center js-photo-empty" style="width:72px;height:88px;"><i class="fas fa-camera fa-lg"></i></span>
                    <div class="flex-grow-1">
                        <label class="form-label small mb-1">{{ __($L . 'photo') }}</label>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <label class="btn btn-sm btn-outline-primary mb-0"><i class="fas fa-camera me-1"></i> {{ __($L . 'photo_take') }}<input type="file" accept="image/*" capture="environment" class="js-photo-camera" hidden></label>
                            <input type="file" name="photo_file" accept="image/*" class="form-control form-control-sm js-photo-input flex-grow-1 w-auto">
                        </div>
                        <div class="form-text">{{ __($L . 'photo_help') }}</div>
                    </div>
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
                    <div class="col-md-4 js-combat"><label class="form-label small mb-1">{{ __($L . 'poids') }}</label><input type="number" name="poids" step="0.1" min="10" max="250" class="form-control form-control-sm"></div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">{{ __($L . 'groupe') }}</label>
                        <input type="text" name="groupe" class="form-control form-control-sm" list="groupesList" maxlength="60">
                        <datalist id="groupesList">@foreach(array_keys($presets) as $g)<option value="{{ $g }}">@endforeach</datalist>
                    </div>
                    <div class="col-md-4 js-combat">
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
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'date_obtention_grade') }}</label><input type="date" name="date_obtention_grade" class="form-control form-control-sm" max="{{ now()->toDateString() }}"></div>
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
        <form method="POST" action="{{ route('admin.selections.delegues.store', $selection) }}" class="modal-content" id="delegueForm" enctype="multipart/form-data" data-store="{{ route('admin.selections.delegues.store', $selection) }}">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="_form" value="delegue">
            <input type="hidden" name="_action_url" value="">
            <input type="hidden" name="personne" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="delegueTitle">{{ __($L . 'add_delegue') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 position-relative js-picker-box">
                    <label class="form-label small mb-1"><i class="fas fa-user-check me-1 text-primary"></i>{{ __($L . 'person_search') }}</label>
                    <input type="search" class="form-control form-control-sm js-picker-search" placeholder="{{ __($L . 'person_placeholder') }}" autocomplete="off">
                    <div class="list-group position-absolute w-100 shadow-sm d-none js-picker-list" style="z-index: 10; max-height: 260px; overflow-y: auto;"></div>
                    <div class="small mt-1 d-none js-linked"><span class="badge js-linked-kind"></span> <span class="js-linked-text"></span> <button type="button" class="btn btn-link btn-sm p-0 ms-1 js-unlink">{{ __($L . 'unlink') }}</button></div>
                    <div class="form-text js-free-hint">{{ __($L . 'person_free') }}</div>
                </div>
                <div class="d-flex align-items-center gap-3 mb-2 p-2 rounded border border-dashed">
                    <img src="" alt="" class="rounded border js-photo-preview d-none" style="width:72px;height:88px;object-fit:cover;">
                    <span class="rounded border bg-light text-muted d-inline-flex align-items-center justify-content-center js-photo-empty" style="width:72px;height:88px;"><i class="fas fa-camera fa-lg"></i></span>
                    <div class="flex-grow-1">
                        <label class="form-label small mb-1">{{ __($L . 'photo') }}</label>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <label class="btn btn-sm btn-outline-primary mb-0"><i class="fas fa-camera me-1"></i> {{ __($L . 'photo_take') }}<input type="file" accept="image/*" capture="environment" class="js-photo-camera" hidden></label>
                            <input type="file" name="photo_file" accept="image/*" class="form-control form-control-sm js-photo-input flex-grow-1 w-auto">
                        </div>
                        <div class="form-text">{{ __($L . 'photo_help') }}</div>
                    </div>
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
                        @foreach($nationales as $c)<option value="{{ $c->id }}" @selected($selection->competition_id === $c->id)>{{ $c->nom }}{{ $c->datesLabel() ? ' — ' . $c->datesLabel() : '' }}</option>@endforeach
                    </select>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="remplacants" value="1" id="regRemp">
                        <label class="form-check-label" for="regRemp">{{ __($L . 'register_remplacants') }}</label>
                    </div>
                    <div class="small text-muted">{{ __($L . 'register_help') }}</div>
                    @if($nbForme)<div class="small text-warning-emphasis mt-2"><i class="fas fa-circle-info me-1"></i>{{ __($L . 'register_combat_only', ['forms' => $formsLabel]) }}</div>@endif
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
    $pickerKinds = [
        'disciple' => [__($L . 'kind_disciple'), 'bg-secondary'],
        'ceinture_noire' => [__($L . 'kind_ceinture_noire'), 'bg-dark'],
        'athlete' => [__($L . 'kind_athlete'), 'bg-info text-dark'],
    ];
    $oldInput = \Illuminate\Support\Arr::except(old(), ['_token', '_method', '_action_url', '_form']);
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    // ---- Photo : aperçu de celle de la fiche, puis de celle choisie ----
    window.showPhoto = function (f, url) {
        var img = f.querySelector('.js-photo-preview'), empty = f.querySelector('.js-photo-empty');
        img.src = url || ''; img.classList.toggle('d-none', !url); empty.classList.toggle('d-none', !!url);
    };
    document.querySelectorAll('.js-photo-input').forEach(function (input) {
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];
            if (file) showPhoto(input.form, URL.createObjectURL(file));
        });
    });
    // « Prendre une photo » (tablette, téléphone) : la photo prise passe dans le champ envoyé ;
    // elle y est réduite avant l'envoi (js/photo-shrink.js), comme un fichier choisi.
    document.querySelectorAll('.js-photo-camera').forEach(function (cam) {
        cam.addEventListener('change', function () {
            var file = cam.files && cam.files[0];
            if (!file) return;
            var input = cam.form.querySelector('.js-photo-input');
            try {
                var dt = new DataTransfer(); dt.items.add(file);
                input.files = dt.files;
                cam.value = '';
                input.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {
                // Navigateur ancien : la photo prise est envoyée telle quelle.
                input.removeAttribute('name'); cam.setAttribute('name', 'photo_file');
                showPhoto(cam.form, URL.createObjectURL(file));
            }
        });
    });
    // Un manque cliqué ouvre la fiche à compléter.
    document.querySelectorAll('.js-complete').forEach(function (b) {
        b.addEventListener('click', function () {
            var btn = b.closest('tr').querySelector('.js-edit, .js-edit-delegue');
            if (btn) btn.click();
        });
    });
    var T = { add: @json(__($L . 'add_athlete')), edit: @json(__($L . 'edit_athlete')) };
    var PRESETS = @json($presets);
    var YEAR = {{ $year }};
    var CANDIDATES = {!! json_encode($candidates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    var PICK_KIND = {!! json_encode($pickerKinds, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};

    var modalEl = document.getElementById('athleteModal'), modal = new bootstrap.Modal(modalEl);
    var form = document.getElementById('athleteForm'), method = document.getElementById('athleteMethod');
    var native = form.querySelector('input[name="date_naissance"]');
    var pickerBox = document.getElementById('pickerBox'), search = document.getElementById('pickerSearch'), list = document.getElementById('pickerList');
    var FORMS = @json($forms);
    var fields = ['epreuve', 'forme_type', 'equipe', 'prenom', 'nom', 'sexe', 'lieu_naissance', 'poids', 'groupe', 'categorie', 'salle_id', 'club', 'grade_id', 'date_obtention_grade', 'numero_licence', 'telephone', 'statut', 'observations'];

    function setDate(v) { native.value = v || ''; native.dispatchEvent(new Event('input', { bubbles: true })); }
    function fill(data) {
        fields.forEach(function (f) { if (form.elements[f]) form.elements[f].value = data[f] != null ? data[f] : ''; });
        if (!form.elements.statut.value) form.elements.statut.value = 'titulaire';
        if (!form.elements.epreuve.value) form.elements.epreuve.value = 'combat';
        if (!form.elements.forme_type.value) form.elements.forme_type.value = 'individuel';
        toggleEpreuve();
        document.getElementById('fDisciple').value = data.disciple_id || '';
        document.getElementById('fPersonne').value = data.personne || '';
        showPhoto(form, data.photo_url);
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
    document.querySelectorAll('.js-add').forEach(function (b) { b.addEventListener('click', function () { open({ epreuve: b.dataset.epreuve || 'combat' }); }); });

    // ---- Épreuve : combat (poids, catégorie de poids) ou formes (type, paire / équipe) ----
    function isForme() { return form.elements.epreuve.value === 'forme'; }
    function toggleEpreuve() {
        var forme = isForme(), team = forme && form.elements.forme_type.value !== 'individuel';
        modalEl.querySelectorAll('.js-forme').forEach(function (el) { el.style.display = forme ? '' : 'none'; });
        modalEl.querySelectorAll('.js-team').forEach(function (el) { el.style.display = team ? '' : 'none'; });
        modalEl.querySelectorAll('.js-combat').forEach(function (el) { el.style.display = forme ? 'none' : ''; });
        form.elements.forme_type.required = forme;
        var dl = document.getElementById('groupesList'); dl.innerHTML = '';
        Object.keys(forme ? formGroups() : PRESETS).forEach(function (g) { var o = document.createElement('option'); o.value = g; dl.appendChild(o); });
    }
    function formGroups() { return (form.elements.forme_type.value === 'individuel' ? FORMS.individuel : FORMS.collectif) || {}; }
    form.elements.epreuve.addEventListener('change', function () { toggleEpreuve(); suggest(); });
    form.elements.forme_type.addEventListener('change', function () { toggleEpreuve(); suggest(); });
    document.querySelectorAll('.js-edit').forEach(function (b) {
        b.addEventListener('click', function () { open(JSON.parse(b.dataset.athlete), b.dataset.url); });
    });

    // ---- Personne déjà enregistrée (disciple, ceinture noire, combattant d'une compétition de
    // la ligue) : ses infos, dont son dernier poids de compétition, remplissent le formulaire ----
    var norm = function (s) { return (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    CANDIDATES.forEach(function (c) { c._q = norm(c.prenom + ' ' + c.nom + ' ' + c.nom + ' ' + c.prenom + ' ' + (c.numero_licence || '') + ' ' + (c.salle || '')); });
    search.addEventListener('input', function () {
        var q = norm(search.value.trim());
        list.innerHTML = '';
        if (q.length < 2) { list.classList.add('d-none'); return; }
        CANDIDATES.filter(function (c) { return c._q.indexOf(q) !== -1; })
            .slice(0, 40).forEach(function (c) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action py-1 small';
                var label = c.prenom + ' ' + c.nom.toUpperCase() + (c.salle ? ' — ' + c.salle : '') + (c.date_naissance ? ' (' + c.date_naissance.slice(0, 4) + ')' : '');
                var k = PICK_KIND[c.kind] || ['', 'bg-light'];
                var badge = document.createElement('span'); badge.className = 'badge me-1 ' + k[1]; badge.textContent = k[0];
                b.appendChild(badge); b.appendChild(document.createTextNode(label));
                if (c.last) { var m = document.createElement('div'); m.className = 'text-muted'; m.style.fontSize = '11px'; m.textContent = c.last; b.appendChild(m); }
                b.addEventListener('click', function () {
                    fill(Object.assign({}, c, {
                        personne: c.key, groupe: '', categorie: '',
                        statut: form.elements.statut.value, epreuve: form.elements.epreuve.value,
                        forme_type: form.elements.forme_type.value, equipe: form.elements.equipe.value,
                    }));
                    suggest();
                    search.value = label; list.classList.add('d-none');
                    (isForme() ? form.elements.equipe : form.elements.poids).focus();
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
            if (isForme()) {
                var fg = formGroups();
                groupe = Object.keys(fg).find(function (g) { return (fg[g][0] == null || age >= fg[g][0]) && (fg[g][1] == null || age <= fg[g][1]); }) || groupe;
            } else {
                groupe = Object.keys(PRESETS).find(function (g) {
                    var p = PRESETS[g];
                    return (p.age_min == null || age >= p.age_min) && (p.age_max == null || age <= p.age_max);
                }) || groupe;
            }
            form.elements.groupe.value = groupe;
        }
        refreshCategories();
        if (isForme()) return;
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

    // ---- Délégation : bureau de la ligue, maîtres, disciples, ou personne extérieure ----
    var PEOPLE = {!! json_encode($people, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    var KIND = { bureau: [@json(__($L . 'kind_bureau')), 'bg-primary'], maitre: [@json(__($L . 'kind_maitre')), 'bg-success'], disciple: [@json(__($L . 'kind_disciple')), 'bg-secondary'] };
    var dModalEl = document.getElementById('delegueModal'), dModal = new bootstrap.Modal(dModalEl), dForm = document.getElementById('delegueForm');
    var dFields = ['fonction', 'fonction_precision', 'prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone', 'observations'];
    var TD = { add: @json(__($L . 'add_delegue')), edit: @json(__($L . 'edit_delegue')) };
    var pInput = dForm.querySelector('.js-picker-search'), pBox = dForm.querySelector('.js-picker-list');
    function showLinked(kind, text) {
        var on = !!kind;
        dForm.querySelector('.js-linked').classList.toggle('d-none', !on);
        dForm.querySelector('.js-free-hint').classList.toggle('d-none', on);
        if (on) {
            var k = dForm.querySelector('.js-linked-kind'); k.textContent = KIND[kind][0]; k.className = 'badge js-linked-kind ' + KIND[kind][1];
            dForm.querySelector('.js-linked-text').textContent = text || '';
        }
    }
    function openDelegue(data, url) {
        dForm.reset();
        data = data || {};
        dFields.forEach(function (f) { dForm.elements[f].value = data[f] != null ? data[f] : ''; });
        if (!dForm.elements.fonction.value) dForm.elements.fonction.value = 'coach';
        dForm.elements.personne.value = data.personne || '';
        showPhoto(dForm, data.photo_url);
        var p = data.personne && PEOPLE.find(function (x) { return x.key === data.personne; });
        showLinked(data.personne ? (p ? p.kind : data.origine) : null, p ? p.qualite : data.qualite);
        dForm.action = url || dForm.dataset.store;
        dForm.elements._method.value = url ? 'PUT' : 'POST';
        dForm.elements._action_url.value = url || '';
        document.getElementById('delegueTitle').textContent = url ? TD.edit : TD.add;
        pInput.value = ''; pBox.classList.add('d-none');
        dModal.show();
    }
    document.querySelectorAll('.js-add-delegue').forEach(function (b) { b.addEventListener('click', function () { openDelegue(); }); });
    document.querySelectorAll('.js-edit-delegue').forEach(function (b) { b.addEventListener('click', function () { openDelegue(JSON.parse(b.dataset.delegue), b.dataset.url); }); });
    dForm.querySelector('.js-unlink').addEventListener('click', function () { dForm.elements.personne.value = ''; showLinked(null); });
    pInput.addEventListener('input', function () {
        var q = norm(pInput.value.trim()); pBox.innerHTML = '';
        if (q.length < 2) { pBox.classList.add('d-none'); return; }
        // Bureau et maîtres d'abord (ordre de la liste), puis disciples.
        PEOPLE.filter(function (p) { return norm(p.prenom + ' ' + p.nom + ' ' + p.nom + ' ' + p.prenom + ' ' + (p.qualite || '')).indexOf(q) !== -1; }).slice(0, 40).forEach(function (p) {
            var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action py-1 small d-flex align-items-center gap-2';
            var badge = document.createElement('span'); badge.className = 'badge ' + KIND[p.kind][1]; badge.textContent = KIND[p.kind][0];
            var txt = document.createElement('span'); txt.textContent = p.prenom + ' ' + (p.nom || '').toUpperCase() + (p.qualite ? ' — ' + p.qualite : '');
            b.appendChild(badge); b.appendChild(txt);
            b.addEventListener('click', function () {
                ['prenom', 'nom', 'sexe', 'grade_id', 'numero_licence', 'telephone'].forEach(function (f) { dForm.elements[f].value = p[f] != null ? p[f] : ''; });
                dForm.elements.personne.value = p.key;
                if (p.kind === 'bureau' && dForm.elements.fonction.value === 'coach') dForm.elements.fonction.value = 'officiel';
                showLinked(p.kind, p.qualite);
                pInput.value = ''; pBox.classList.add('d-none');
            });
            pBox.appendChild(b);
        });
        pBox.classList.toggle('d-none', !pBox.children.length);
    });

    @if($errors->any() && old('prenom') && old('_form') === 'delegue')
        openDelegue({!! json_encode($oldInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode(old("_action_url") ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});
    @elseif($errors->any() && old('prenom'))
        open({!! json_encode($oldInput, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}, {!! json_encode(old("_action_url") ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});
    @endif
});
</script>
@endif
{{-- Paiement groupé des licences régionales : un seul reçu --}}
@if($licences)
@if($mission)
{{-- Ordre de mission : pré-rempli d'après la sélection, corrigé puis imprimé avec la liste jointe --}}
<div class="modal fade" id="missionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.selections.mission.save', $selection) }}" target="_blank" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-file-signature me-1 text-primary"></i> {{ __($L . 'mission') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">{{ __($L . 'mission_help') }}</p>
                <div class="row g-2">
                    <div class="col-md-5"><label class="form-label small mb-1">{{ __($L . 'mission_numero') }}</label><input type="text" value="{{ $mission['numero'] ?: \App\Models\SelectionNationale::nextMissionNumero($selection->ligue, now()->year) }}" class="form-control form-control-sm bg-light" readonly>
                        <div class="form-text">{{ __($L . ($mission['numero'] ? 'mission_numero_kept' : 'mission_numero_auto')) }}</div></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __($L . 'mission_fait_a') }}</label><input type="text" name="fait_a" value="{{ $mission['fait_a'] }}" maxlength="80" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small mb-1">{{ __($L . 'mission_date') }}</label><input type="date" name="date_signature" value="{{ $mission['date_signature'] }}" class="form-control form-control-sm" required></div>
                    <div class="col-12"><label class="form-label small mb-1">{{ __($L . 'mission_objet') }} *</label><input type="text" name="objet" value="{{ $mission['objet'] }}" maxlength="255" class="form-control form-control-sm" required></div>
                    <div class="col-md-6"><label class="form-label small mb-1">{{ __($L . 'mission_destination') }} *</label><input type="text" name="destination" value="{{ $mission['destination'] }}" maxlength="180" class="form-control form-control-sm" required placeholder="Ex. : Bamako, Palais des Sports Salamatou MAIGA"></div>
                    <div class="col-md-3"><label class="form-label small mb-1">{{ __($L . 'mission_depart') }} *</label><input type="date" name="date_depart" value="{{ $mission['date_depart'] }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small mb-1">{{ __($L . 'mission_retour') }} *</label><input type="date" name="date_retour" value="{{ $mission['date_retour'] }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-6"><label class="form-label small mb-1">{{ __($L . 'mission_chef') }}</label>
                        <input type="text" name="chef" value="{{ $mission['chef'] }}" maxlength="160" class="form-control form-control-sm" list="missionChefs">
                        <datalist id="missionChefs">@foreach($selection->delegues as $dl)<option value="{{ $dl->fullName() }}">@endforeach</datalist>
                    </div>
                    <div class="col-md-6"><label class="form-label small mb-1">{{ __($L . 'mission_transport') }}</label><input type="text" name="transport" value="{{ $mission['transport'] }}" maxlength="160" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label small mb-1">{{ __($L . 'mission_references') }}</label><textarea name="references" rows="2" maxlength="1000" class="form-control form-control-sm" placeholder="Lettre N°… du … ; Soit-transmis N°… du …">{{ $mission['references'] }}</textarea>
                        <div class="form-text">{{ __($L . 'mission_references_help') }}</div></div>
                    <div class="col-12"><label class="form-label small mb-1">{{ __($L . 'mission_prise_en_charge') }}</label><textarea name="prise_en_charge" rows="2" maxlength="500" class="form-control form-control-sm" >{{ $mission['prise_en_charge'] }}</textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="{{ route('admin.selections.mission', $selection) }}" target="_blank" class="btn btn-light me-auto"><i class="fas fa-eye me-1"></i> {{ __($L . 'mission_last') }}</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-pdf me-1"></i> {{ __($L . 'mission_generate') }}</button>
            </div>
        </form>
    </div>
</div>
@endif

<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.licences-regionales.pay') }}" class="modal-content" id="selPayForm">
            @csrf
            <input type="hidden" name="selection" value="{{ $selection->id }}">
            <input type="hidden" name="annee" value="{{ $licences['annee'] }}">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-hand-holding-dollar me-1 text-success"></i> {{ __($L . 'pay_title', ['annee' => $licences['annee']]) }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('messages.cancel') }}"></button>
            </div>
            <div class="modal-body">
                @unless($licences['tarif'])
                    <div class="alert alert-danger small">{{ __('messages.licences_regionales.tarif_missing') }} <a href="{{ route('admin.licences-regionales.index') }}">{{ __('messages.licences_regionales.menu') }}</a></div>
                @endunless
                @if($cards && $cards['athletes_without']->isNotEmpty())
                    <div class="alert alert-warning small">{{ trans_choice($L . 'pay_without', $cards['athletes_without']->count(), ['count' => $cards['athletes_without']->count()]) }}</div>
                @endif
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="small text-muted">{{ __($L . 'pay_check') }}</span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary js-pay-pick" data-group="all">{{ __($L . 'cards_all') }}</button>
                        <button type="button" class="btn btn-outline-secondary js-pay-pick" data-group="athlete">{{ __($L . 'cards_athletes') }}</button>
                        <button type="button" class="btn btn-outline-secondary js-pay-pick" data-group="delegation">{{ __($L . 'cards_delegation') }}</button>
                        <button type="button" class="btn btn-outline-secondary js-pay-pick" data-group="">{{ __($L . 'uncheck_all') }}</button>
                    </div>
                </div>
                <div class="list-group mb-3">
                    @forelse($licences['people'] as $p)
                        <label class="list-group-item d-flex align-items-center gap-2 py-1">
                            @if($p['reference'])<i class="fas fa-circle-check text-success"></i>
                            @else<input type="checkbox" name="{{ $p['field'] }}[]" value="{{ $p['id'] }}" class="form-check-input m-0 js-sel-pay" data-group="{{ $p['group'] }}" checked>@endif
                            <span class="flex-grow-1"><span class="fw-semibold">{{ $p['name'] }}</span> <small class="text-muted">{{ $p['nmle'] ? '· ' . $p['nmle'] : '' }} {{ $p['salle'] ? '· ' . $p['salle'] : '' }}</small>
                                @if($p['group'] === 'delegation')<span class="badge bg-primary-subtle text-primary-emphasis">{{ __($L . 'stats_delegation') }}</span>@endif
                                @if($p['black_belt'])<span class="badge text-bg-dark">{{ __('messages.licences_regionales.black_belt_register') }}</span>@endif</span>
                            @if($p['reference'])<a href="{{ route('admin.licences-regionales.receipt', $p['reference']) }}" target="_blank" class="badge text-bg-success text-decoration-none">{{ __('messages.licences_regionales.status_paid_one') }} · {{ $p['reference'] }}</a>
                            @else<span class="badge text-bg-secondary">{{ __('messages.licences_regionales.status_unpaid_one') }}</span>@endif
                        </label>
                    @empty
                        <div class="list-group-item text-muted small">{{ __($L . 'pay_nobody') }}</div>
                    @endforelse
                </div>
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __('messages.cotisations.mode') }}</label>
                        <select name="mode_paiement" class="form-select form-select-sm">@foreach(\App\Http\Controllers\Admin\LicenceRegionaleController::MODES as $mode)<option value="{{ $mode }}">{{ __('messages.licences_regionales.mode_' . $mode) }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label small mb-1">Date</label><input type="date" name="date_paiement" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small mb-1">{{ __('messages.cotisations.reference') }}</label><input type="text" name="reference_paiement" maxlength="100" class="form-control form-control-sm" placeholder="{{ __('messages.pratiquants.optional') }}"></div>
                </div>
                <div class="form-text mt-2">{{ __($L . 'pay_help') }}</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button type="submit" class="btn btn-success" id="selPayButton" disabled>{{ __('messages.licences_regionales.pay_button') }} <span id="selPayCount">0</span> × {{ number_format($licences['tarif'], 0, ',', ' ') }} = <strong id="selPayTotal">0</strong> FCFA</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var tarif = {{ $licences['tarif'] }}, form = document.getElementById('selPayForm');
    var checks = Array.from(form.querySelectorAll('.js-sel-pay')), fmt = new Intl.NumberFormat('fr-FR');
    function count() { return checks.filter(function (c) { return c.checked; }).length; }
    function refresh() {
        document.getElementById('selPayCount').textContent = count();
        document.getElementById('selPayTotal').textContent = fmt.format(count() * tarif);
        document.getElementById('selPayButton').disabled = !count() || !tarif;
    }
    checks.forEach(function (c) { c.addEventListener('change', refresh); });
    form.querySelectorAll('.js-pay-pick').forEach(function (b) {
        b.addEventListener('click', function () {
            checks.forEach(function (c) { c.checked = b.dataset.group === 'all' || c.dataset.group === b.dataset.group; });
            refresh();
        });
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        dojoConfirmAction(form, @js(__('messages.licences_regionales.pay_confirm')).replace(':count', count()).replace(':total', fmt.format(count() * tarif)));
    });
    refresh();
});
</script>
@endif

<script>
// Filtre des fiches : tout le monde, les incomplètes, ou un manque précis (photo, naissance…).
document.addEventListener('DOMContentLoaded', function () {
    var buttons = document.querySelectorAll('.js-miss');
    if (!buttons.length) return;
    function apply(miss) {
        document.querySelectorAll('tr.js-person').forEach(function (tr) {
            var list = (tr.dataset.missing || '').split(' ').filter(Boolean);
            tr.classList.toggle('d-none', miss === 'any' ? !list.length : (miss ? list.indexOf(miss) === -1 : false));
        });
        // En-têtes de catégorie sans personne affichée : masqués aussi.
        document.querySelectorAll('tr.table-group-divider').forEach(function (head) {
            var any = false, next = head.nextElementSibling;
            while (next && !next.classList.contains('table-group-divider')) {
                if (next.classList.contains('js-person') && !next.classList.contains('d-none')) { any = true; break; }
                next = next.nextElementSibling;
            }
            head.classList.toggle('d-none', !any);
        });
        buttons.forEach(function (b) { b.classList.toggle('active', b.dataset.miss === miss); });
        try { sessionStorage.setItem('selection-miss-{{ $selection->id }}', miss); } catch (e) {}
    }
    buttons.forEach(function (b) { b.addEventListener('click', function () { apply(b.dataset.miss); }); });
    var saved = null;
    try { saved = sessionStorage.getItem('selection-miss-{{ $selection->id }}'); } catch (e) {}
    if (saved && document.querySelector('.js-miss[data-miss="' + saved + '"]')) apply(saved);
});
</script>
@endsection
