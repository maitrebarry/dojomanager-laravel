@extends('layouts.admin')

@section('actions')
    @if($ligue)
        <a href="{{ route('admin.licences-regionales.signatures', ['ligue' => $ligue->id]) }}" class="btn btn-outline-dark shadow-sm"><i class="fas fa-signature me-1"></i> {{ __('messages.licence_signatures.menu') }}</a>
        <a href="{{ route('admin.pratiquants.photos', ['salle' => 'responsables']) }}" class="btn btn-light shadow-sm"><i class="fas fa-camera me-1"></i> {{ __('messages.bureau_ligue.photos') }}</a>
    @endif
@endsection

@section('content')
{{-- Bureau de la ligue : un compte par membre, les vice-présidents en lecture seule. --}}
<p class="text-muted small">{{ __('messages.bureau_ligue.help') }}</p>
@if(session('maitre_account'))
    <div class="alert alert-success d-flex align-items-center gap-2"><i class="fas fa-key fa-lg"></i> <div>{{ session('maitre_account') }}</div></div>
@endif

@if($ligues->count() > 1)
    <form method="GET" class="mb-3">
        <select name="ligue" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <option value="">{{ __('messages.bureau_ligue.choose_ligue') }}</option>
            @foreach($ligues as $l)<option value="{{ $l->id }}" @selected($ligue?->id === $l->id)>{{ $l->nom }}</option>@endforeach
        </select>
    </form>
@endif

@if(!$ligue)
    <div class="alert alert-light border">{{ __('messages.bureau_ligue.choose_ligue') }}</div>
@else
    <div class="row g-3">
        <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-people-group me-1"></i> {{ __('messages.bureau_ligue.list', ['ligue' => $ligue->nom]) }}</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr>
                            <th style="width:48px;"></th>
                            <th>{{ __('messages.bureau_ligue.name') }}</th>
                            <th>{{ __('messages.bureau_ligue.fonction') }}</th>
                            <th>{{ __('messages.bureau_ligue.phone') }}</th>
                            <th>{{ __('messages.bureau_ligue.access') }}</th>
                            @if($canManage)<th></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach($members as $m)
                                @php $inactive = ($m->status->value ?? $m->status) !== 'active'; @endphp
                                <tr class="{{ $inactive ? 'text-muted' : '' }}">
                                    <td>
                                        @if($m->avatar)
                                            <img src="{{ \App\Http\Controllers\Admin\PratiquantController::fileUrl($m->avatar) }}" alt="" class="rounded" style="width:32px;height:40px;object-fit:cover;">
                                        @else
                                            <i class="fas fa-user-circle fa-2x text-muted"></i>
                                        @endif
                                    </td>
                                    <td><span class="fw-semibold">{{ $m->name }}</span>@if($m->grade)<br><small class="text-muted">{{ $m->grade->nom_grade }}</small>@endif</td>
                                    <td>
                                        @if($canManage && !$inactive && ($canAssignPresident || !$m->isLiguePresident()))
                                            <form method="POST" action="{{ route('admin.bureau-ligue.update', $m) }}">
                                                @csrf @method('PATCH')
                                                <select name="fonction" class="form-select form-select-sm" onchange="this.form.submit()">
                                                    <option value="">{{ __('messages.bureau_ligue.no_fonction') }}</option>
                                                    @foreach($fonctions as $f)@continue($f === 'PRESIDENT_LIGUE' && !$canAssignPresident)<option value="{{ $f }}" @selected(strtoupper((string) $m->fonction) === $f)>{{ \App\Shared\Enums\UserRole::fonctionLabel($f) }}</option>@endforeach
                                                </select>
                                            </form>
                                        @else
                                            {{ \App\Shared\Enums\UserRole::fonctionLabel($m->fonction) ?? __('messages.bureau_ligue.no_fonction') }}
                                            @if($canManage && !$inactive)<i class="fas fa-lock text-muted ms-1" title="{{ __('messages.bureau_ligue.president_reserved') }}"></i>@endif
                                        @endif
                                    </td>
                                    <td class="text-nowrap">{{ $m->phone }}</td>
                                    <td>
                                        @if($inactive)
                                            <span class="badge text-bg-secondary">{{ __('messages.inactive') }}</span>
                                        @elseif($m->isReadOnly())
                                            <span class="badge text-bg-info"><i class="fas fa-eye me-1"></i>{{ __('messages.bureau_ligue.read_only') }}</span>
                                        @else
                                            <span class="badge text-bg-success">{{ __('messages.bureau_ligue.full_access') }}</span>
                                        @endif
                                    </td>
                                    @if($canManage)
                                        <td class="text-end">
                                            @if(!$inactive && $m->id !== auth()->id() && ($canAssignPresident || !$m->isLiguePresident()))
                                                <form method="POST" action="{{ route('admin.bureau-ligue.destroy', $m) }}" onsubmit="return dojoConfirmDelete(this, @js(__('messages.bureau_ligue.remove_confirm', ['name' => $m->name])))">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-link text-danger p-0" title="{{ __('messages.bureau_ligue.remove') }}"><i class="fas fa-user-slash"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            @if($members->isEmpty())
                                <tr><td colspan="6" class="text-center text-muted py-3">{{ __('messages.bureau_ligue.none') }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
            @php $missing = array_diff(['PRESIDENT_LIGUE'], $members->where('status', 'active')->pluck('fonction')->map(fn ($f) => strtoupper((string) $f))->all()); @endphp
            @if($missing)
                <div class="alert alert-warning small mt-2 mb-0"><i class="fas fa-triangle-exclamation me-1"></i> {{ __($canAssignPresident ? 'messages.bureau_ligue.no_president' : 'messages.bureau_ligue.no_president_ligue') }}</div>
            @endif
        </div>

        @if($canManage)
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-semibold"><i class="fas fa-user-plus me-1"></i> {{ __('messages.bureau_ligue.add') }}</div>
                    <div class="card-body">
                        @if(empty($available))
                            <div class="small text-muted">{{ __('messages.bureau_ligue.complete') }}</div>
                        @else
                            <form method="POST" action="{{ route('admin.bureau-ligue.store') }}" class="vstack gap-2">
                                @csrf
                                <input type="hidden" name="ligue" value="{{ $ligue->id }}">
                                <select name="fonction" class="form-select form-select-sm" required>
                                    @foreach($available as $f)<option value="{{ $f }}" @selected(old('fonction') === $f)>{{ \App\Shared\Enums\UserRole::fonctionLabel($f) }}</option>@endforeach
                                </select>
                                <input name="name" class="form-control form-control-sm" required maxlength="120" value="{{ old('name') }}" placeholder="{{ __('messages.bureau_ligue.name') }}">
                                <input name="phone" class="form-control form-control-sm" required maxlength="20" inputmode="tel" value="{{ old('phone') }}" placeholder="{{ __('messages.bureau_ligue.phone_login') }}">
                                <select name="grade_id" class="form-select form-select-sm">
                                    <option value="">{{ __('messages.pratiquants.col_grade') }}</option>
                                    @foreach($grades as $g)<option value="{{ $g->id }}">{{ $g->nom_grade }}</option>@endforeach
                                </select>
                                <small class="text-muted">{{ __('messages.bureau_ligue.add_help') }}</small>
                                <button class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
@endif
@endsection
