@extends('layouts.admin')

@section('actions')
    <a href="{{ route('admin.salles-arbre.index') }}" class="btn btn-light shadow-sm"><i class="fas fa-sitemap me-1"></i> {{ __('messages.salles_arbre.menu') }}</a>
@endsection

@section('content')
{{-- Salles mères : responsable (maître de la salle mère) et salles affiliées. --}}
<p class="text-muted small">{{ __('messages.salles_meres.help') }}</p>
@if(session('maitre_account'))
    <div class="alert alert-success d-flex align-items-center gap-2"><i class="fas fa-key fa-lg"></i> <div>{{ session('maitre_account') }}</div></div>
@endif

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    @if($ligues->count() > 1)
        <form method="GET">
            <select name="ligue" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <option value="">{{ __('messages.salles_arbre.all_ligues') }}</option>
                @foreach($ligues as $ligue)<option value="{{ $ligue->id }}" @selected($ligueId === $ligue->id)>{{ $ligue->nom }}</option>@endforeach
            </select>
        </form>
    @endif
    @if($canEdit && $candidates->isNotEmpty())
        <form method="POST" action="{{ route('admin.salles-meres.designate') }}" class="d-flex gap-2 ms-auto">
            @csrf
            <select name="salle_id" class="form-select form-select-sm" required>
                <option value="">{{ __('messages.salles_meres.choose_salle') }}</option>
                @foreach($candidates as $s)<option value="{{ $s->id }}">{{ $s->nom }}@if($ligues->count() > 1 && !$ligueId) — {{ $s->ligue?->nom }}@endif</option>@endforeach
            </select>
            <button class="btn btn-sm btn-primary text-nowrap"><i class="fas fa-house-flag me-1"></i> {{ __('messages.salles_meres.designate') }}</button>
        </form>
    @endif
</div>

@forelse($meres as $mere)
    @php $responsable = $mere->maitre_display_name; @endphp
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
            <i class="fas fa-house-flag text-success"></i>
            <span class="fw-bold">{{ $mere->nom }}</span>
            @if($ligues->count() > 1)<span class="badge text-bg-light border">{{ $mere->ligue?->nom }}</span>@endif
            @if($mere->salleMere)<small class="text-muted">{{ __('messages.salles.derives_from', ['mere' => $mere->salleMere->nom]) }}</small>@endif
            <span class="ms-auto small text-muted">{{ __('messages.salles_meres.totals', ['salles' => $mere->affiliees->count(), 'disciples' => $mere->total_disciples]) }}</span>
            @if($canEdit && $mere->affiliees->isEmpty())
                <form method="POST" action="{{ route('admin.salles-meres.undesignate', $mere) }}" onsubmit="return dojoConfirmAction(this, @js(__('messages.salles_meres.undesignate_confirm', ['salle' => $mere->nom])))">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-secondary" title="{{ __('messages.salles_meres.undesignate') }}"><i class="fas fa-xmark"></i></button>
                </form>
            @endif
        </div>
        <div class="card-body">
            <div class="row g-3">
                {{-- Responsable de la salle mère --}}
                <div class="col-lg-5">
                    <h6 class="small text-uppercase text-muted mb-2">{{ __('messages.salles_meres.responsable') }}</h6>
                    @if($responsable)
                        <div class="d-flex align-items-center gap-2 mb-2">
                            @if($mere->maitreUser?->avatar)
                                <img src="{{ \App\Http\Controllers\Admin\PratiquantController::fileUrl($mere->maitreUser->avatar) }}" alt="" class="rounded" style="width:40px;height:48px;object-fit:cover;">
                            @else
                                <i class="fas fa-user-tie fa-2x text-success"></i>
                            @endif
                            <div>
                                <div class="fw-semibold">{{ $responsable }}</div>
                                <small class="text-muted">{{ $mere->maitre_display_grade }} {{ $mere->maitre?->telephone ?: $mere->maitreUser?->phone }}</small>
                                @if($mere->maitreUser)
                                    <span class="badge text-bg-success ms-1">{{ __('messages.pratiquants.maitre_has_account') }}</span>
                                @else
                                    <span class="badge text-bg-warning ms-1">{{ __('messages.salles_meres.no_account') }}</span>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="text-warning small mb-2"><i class="fas fa-triangle-exclamation me-1"></i> {{ __('messages.salles_meres.no_responsable') }}</div>
                    @endif
                    @if($canMaitre)
                        <details @if(!$responsable) open @endif>
                            <summary class="small text-primary" style="cursor:pointer;">{{ $responsable ? __('messages.salles_meres.edit_responsable') : __('messages.salles_meres.add_responsable') }}</summary>
                            <form method="POST" action="{{ route('admin.pratiquants.maitres.store', $mere) }}" class="row g-1 mt-1">
                                @csrf
                                <div class="col-12"><input name="nom_complet" class="form-control form-control-sm" required maxlength="120" value="{{ $mere->maitre?->nom_complet ?? $mere->maitreUser?->name }}" placeholder="{{ __('messages.pratiquants.maitre_name') }}"></div>
                                <div class="col-6"><input name="telephone" class="form-control form-control-sm" maxlength="20" inputmode="tel" value="{{ $mere->maitre?->telephone ?? $mere->maitreUser?->phone }}" placeholder="{{ __('messages.pratiquants.col_phone') }}"></div>
                                <div class="col-6">
                                    <select name="grade_id" class="form-select form-select-sm">
                                        <option value="">{{ __('messages.pratiquants.col_grade') }}</option>
                                        @foreach($grades as $g)<option value="{{ $g->id }}" @selected($mere->maitreUser?->grade_id === $g->id)>{{ $g->nom_grade }}</option>@endforeach
                                    </select>
                                </div>
                                @if($canAccount && !$mere->maitreUser)
                                    <div class="col-12 small"><label class="form-check-label"><input type="checkbox" name="compte" value="1" class="form-check-input me-1" checked> {{ __('messages.pratiquants.maitre_create_account') }}</label></div>
                                @endif
                                <div class="col-12"><button class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button></div>
                            </form>
                        </details>
                    @endif
                </div>

                {{-- Salles affiliées --}}
                <div class="col-lg-7">
                    <h6 class="small text-uppercase text-muted mb-2">{{ __('messages.salles_arbre.affiliees') }}</h6>
                    @if($mere->affiliees->isEmpty())
                        <div class="small text-muted mb-2">{{ __('messages.salles_meres.no_affiliee') }}</div>
                    @else
                        <ul class="list-group list-group-flush mb-2">
                            @foreach($mere->affiliees as $aff)
                                <li class="list-group-item px-0 py-1 d-flex align-items-center gap-2">
                                    <i class="fas fa-level-up-alt fa-rotate-90 text-muted"></i>
                                    <span class="fw-semibold">{{ $aff->nom }}</span>
                                    <small class="text-muted">{{ $aff->maitre_display_name ?: __('messages.salles_meres.no_responsable_short') }} · {{ trans_choice('messages.salles_meres.disciples', $aff->disciples_count, ['n' => $aff->disciples_count]) }}</small>
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('admin.salles-meres.detach', $aff) }}" class="ms-auto" onsubmit="return dojoConfirmAction(this, @js(__('messages.salles_meres.detach_confirm', ['salle' => $aff->nom, 'mere' => $mere->nom])))">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-link text-danger p-0" title="{{ __('messages.salles_meres.detach') }}"><i class="fas fa-link-slash"></i></button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if($canEdit && $mere->attachables->isNotEmpty())
                        <form method="POST" action="{{ route('admin.salles-meres.attach', $mere) }}" class="d-flex gap-2">
                            @csrf
                            <select name="salle_id" class="form-select form-select-sm" required>
                                <option value="">{{ __('messages.salles_meres.choose_affiliee') }}</option>
                                @foreach($mere->attachables as $s)
                                    <option value="{{ $s->id }}">{{ $s->nom }}@if($s->salleMere) ({{ __('messages.salles.derives_from', ['mere' => $s->salleMere->nom]) }})@endif</option>
                                @endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary text-nowrap"><i class="fas fa-link me-1"></i> {{ __('messages.salles_meres.attach') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@empty
    <div class="alert alert-light border">{{ __('messages.salles_meres.none') }}</div>
@endforelse
@endsection
