@extends('layouts.admin')

@section('title', __('messages.disciple_grades.title'))

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('messages.dashboard') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.disciples.index') }}">{{ __('messages.disciples.title') }}</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{ __('messages.disciple_grades.title') }}</li>
@endsection

@section('actions')
    <a href="{{ route('admin.disciples.index') }}" class="btn btn-light shadow-sm"><i class="fas fa-arrow-left me-1"></i> {{ __('messages.back') }}</a>
@endsection

@section('content')
<div class="card card-navbar shadow-sm mb-3">
    <div class="card-header card-header-navbar">
        <h5 class="mb-0"><i class="fas fa-arrow-up-right-dots me-2"></i> {{ __('messages.disciple_grades.title') }}</h5>
        <div class="small mt-1" style="opacity:.85">{{ __('messages.disciple_grades.subtitle') }}</div>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('admin.disciples.grades.index') }}" id="filterForm" class="row g-2">
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.search') }}</label>
                <input type="text" name="search" class="form-control js-auto-filter-text" placeholder="{{ __('messages.disciple_grades.search_placeholder') }}" value="{{ $search }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.disciple_grades.current_grade') }}</label>
                <select name="grade_id" class="form-select js-auto-filter">
                    <option value="">{{ __('messages.disciple_grades.all_grades') }}</option>
                    @foreach($grades as $grade)
                        <option value="{{ $grade->id }}" {{ (string) $gradeId === (string) $grade->id ? 'selected' : '' }}>{{ $grade->nom_grade }} ({{ $grade->ceinture }})</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>
</div>

{{-- Règle : fiche en saisie → le maître règle le grade ; fiche verrouillée (licence payée) → demande à la ligue. --}}
<div class="alert alert-info small d-flex gap-2 align-items-start">
    <i class="fas fa-shield-halved mt-1"></i>
    <div>{{ $canDecide ? __('messages.grade_governance.help_decider') : __('messages.grade_governance.help_maitre') }}</div>
</div>

<form method="POST" action="{{ route('admin.disciples.grades.apply') }}" id="gradeForm">
    @csrf
    @if($search !== '')<input type="hidden" name="search" value="{{ $search }}">@endif
    @if($gradeId)<input type="hidden" name="grade_id" value="{{ $gradeId }}">@endif

    <div class="card card-navbar shadow-sm">
        <div class="card-header card-header-navbar d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <input type="checkbox" class="form-check-input" id="selectAll">
                <label for="selectAll" class="mb-0">{{ __('messages.disciple_grades.select_all') }}</label>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <select name="update_mode" id="updateMode" class="form-select form-select-sm">
                    <option value="next">{{ __('messages.disciple_grades.mode_next') }}</option>
                    <option value="custom">{{ __('messages.disciple_grades.mode_custom') }}</option>
                </select>
                <select name="target_grade_id" id="targetGrade" class="form-select form-select-sm" disabled>
                    <option value="">{{ __('messages.disciple_grades.target_grade') }}</option>
                    @foreach($grades as $grade)
                        <option value="{{ $grade->id }}">{{ $grade->nom_grade }} ({{ $grade->ceinture }})</option>
                    @endforeach
                </select>
                <div class="input-group input-group-sm" style="width: auto;" title="{{ __('messages.disciple_grades.date_help') }}">
                    <span class="input-group-text"><i class="fas fa-calendar-days me-1"></i>{{ __('messages.disciple_grades.date_obtention') }}</span>
                    <input type="date" name="date_obtention" id="dateObtention" class="form-control" required
                           value="{{ old('date_obtention', now()->toDateString()) }}" max="{{ now()->toDateString() }}">
                </div>
                <button type="submit" class="btn btn-sm btn-outline-light" formaction="{{ route('admin.disciples.grades.candidates') }}" formtarget="_blank">
                    <i class="fas fa-list-check me-1"></i> {{ __('messages.disciple_grades.print_candidates') }}
                </button>
                <button type="submit" class="btn btn-sm btn-outline-light" formaction="{{ route('admin.disciples.grades.attestations.selection') }}" formtarget="_blank">
                    <i class="fas fa-file-pdf me-1"></i> {{ __('messages.disciple_grades.print_attestations') }}
                </button>
                <input type="text" name="motif" maxlength="500" value="{{ old('motif') }}" class="form-control form-control-sm" style="min-width: 220px;"
                       placeholder="{{ __('messages.grade_governance.motif_placeholder') }}">
                <button type="button" class="btn btn-sm btn-warning fw-semibold" id="applyGrades">
                    <i class="fas fa-save me-1"></i> {{ __('messages.grade_governance.apply') }}
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover table-bordered align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 34px;"></th>
                        <th>{{ __('messages.full_name') }}</th>
                        <th>{{ __('messages.disciple_grades.current_grade') }}</th>
                        <th>{{ __('messages.disciple_grades.next_grade') }}</th>
                        <th style="width: 120px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($disciples as $disciple)
                        @php $nextGradeId = $nextGradeMap[$disciple->grade_id ?? 0] ?? null; @endphp
                        <tr>
                            <td><input type="checkbox" class="form-check-input js-disciple-check" name="disciple_ids[]" value="{{ $disciple->id }}"></td>
                            <td class="fw-semibold">{{ $disciple->full_name }}</td>
                            <td>
                                {{ $disciple->grade?->nom_grade ?? __('messages.disciple_grades.no_grade') }}
                                @if(isset($locked[$disciple->id]))
                                    <i class="fas fa-lock text-muted ms-1" title="{{ __('messages.grade_governance.locked_title') }}"></i>
                                @endif
                                @if($pr = $pendingRequests[$disciple->id] ?? null)
                                    <span class="badge bg-warning text-dark ms-1" title="{{ $pr->motif }}"><i class="fas fa-hourglass-half me-1"></i>{{ __('messages.grade_governance.pending_badge', ['grade' => $pr->requestedGrade?->nom_grade]) }}</span>
                                @endif
                            </td>
                            <td>
                                @if($nextGradeId)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $grades->firstWhere('id', $nextGradeId)?->nom_grade }}</span>
                                @else
                                    <span class="text-muted small">{{ __('messages.disciple_grades.no_higher_grade') }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                {{-- Dates des grades déjà atteints : fiche en saisie, permission « Modifier les dates »,
                                     ou rectification acceptée par la ligue (une seule fois) ; sinon, la demander. --}}
                                @if(!isset($locked[$disciple->id]) || $canLockedDates)
                                    <a href="{{ route('admin.disciples.grades.history', $disciple) }}" class="btn btn-sm btn-outline-primary" title="{{ __('messages.grade_governance.edit_dates') }}">
                                        <i class="fas fa-calendar-days"></i>
                                    </a>
                                @elseif(isset($datesUnlocked[$disciple->id]))
                                    <a href="{{ route('admin.disciples.grades.history', $disciple) }}" class="btn btn-sm btn-success" title="{{ __('messages.grade_governance.edit_dates_once') }}">
                                        <i class="fas fa-calendar-days me-1"></i>{{ __('messages.grade_governance.edit_dates_short') }}
                                    </a>
                                @elseif(isset($pendingDates[$disciple->id]))
                                    <span class="badge bg-warning text-dark" title="{{ __('messages.grade_governance.dates_pending') }}"><i class="fas fa-hourglass-half me-1"></i><i class="fas fa-calendar-days"></i></span>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.grade_governance.ask_dates') }}"
                                            onclick="var f = document.getElementById('datesRequestForm'); f.action = @js(route('admin.disciples.grades.request-dates', $disciple)); dojoPromptText(f, {field: 'motif', title: @js(__('messages.grade_governance.ask_dates')), text: @js($disciple->full_name), placeholder: @js(__('messages.grade_governance.ask_dates_placeholder'))});">
                                        <i class="fas fa-calendar-days"></i><i class="fas fa-question ms-1 small"></i>
                                    </button>
                                @endif
                                <a href="{{ route('admin.disciples.grades.attestation', $disciple) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('messages.disciple_grades.attestation') }}" target="_blank" @if(!$disciple->grade_id) tabindex="-1" style="pointer-events:none;opacity:.3;" @endif>
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ __('messages.disciple_grades.not_found') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</form>

{{-- Demande de rectification des dates (hors du formulaire principal) : motif saisi dans une fenêtre. --}}
<form method="POST" id="datesRequestForm" class="d-none">
    @csrf
    <input type="hidden" name="motif">
</form>

{{-- Mes demandes de changement de grade, et la décision de la ligue. --}}
@if($myRequests->isNotEmpty())
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-paper-plane me-1"></i> {{ __('messages.grade_governance.my_requests') }}</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr>
                    <th>{{ __('messages.full_name') }}</th><th>{{ __('messages.grade_governance.requested_grade') }}</th>
                    <th>{{ __('messages.grade_governance.motif') }}</th><th>{{ __('messages.grade_governance.status') }}</th><th>{{ __('messages.grade_governance.decision') }}</th>
                </tr></thead>
                <tbody>
                    @foreach($myRequests as $r)
                        <tr>
                            <td>{{ $r->disciple?->prenom }} {{ $r->disciple?->nom }}</td>
                            <td>{{ $r->isDates() ? __('messages.grade_governance.type_DATES') : $r->requestedGrade?->nom_grade }}</td>
                            <td class="small">{{ $r->motif }}</td>
                            <td>@include('admin.grade-changes._status', ['statut' => $r->statut, 'used' => $r->used_at])</td>
                            <td class="small text-muted">@if($r->decided_at){{ $r->decidedBy?->name }}, {{ $r->decided_at->format('d/m/Y') }}@if($r->decision_note) — {{ $r->decision_note }}@endif @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection

@section('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('filterForm');
    var t = null;
    form.querySelectorAll('.js-auto-filter').forEach(function (i) { i.addEventListener('change', function () { form.submit(); }); });
    form.querySelectorAll('.js-auto-filter-text').forEach(function (i) { i.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { form.submit(); }, 500); }); });

    var selectAll = document.getElementById('selectAll');
    var checks = Array.from(document.querySelectorAll('.js-disciple-check'));
    selectAll.addEventListener('change', function () { checks.forEach(function (c) { c.checked = selectAll.checked; }); });
    checks.forEach(function (c) { c.addEventListener('change', function () {
        selectAll.checked = checks.every(function (i) { return i.checked; });
    }); });

    // « Appliquer » : confirmation qui rappelle combien de disciples et vers quel grade.
    document.getElementById('applyGrades').addEventListener('click', function () {
        var n = checks.filter(function (c) { return c.checked; }).length;
        if (!n) { window.dojoToast('warning', @js(__('messages.disciple_grades.no_selection'))); return; }
        if (!this.form.reportValidity()) { return; }
        var mode = document.getElementById('updateMode');
        var target = mode.value === 'custom' ? document.getElementById('targetGrade').selectedOptions[0].text : @js(__('messages.disciple_grades.mode_next'));
        var d = document.getElementById('dateObtention').value.split('-').reverse().join('/');
        dojoConfirmAction(this.form, @js(__('messages.grade_governance.apply_confirm')).replace(':count', n).replace(':target', target).replace(':date', d));
    });

    var updateMode = document.getElementById('updateMode');
    var targetGrade = document.getElementById('targetGrade');
    function syncTargetGrade() {
        var isCustom = updateMode.value === 'custom';
        targetGrade.disabled = !isCustom;
        targetGrade.required = isCustom;
    }
    updateMode.addEventListener('change', syncTargetGrade);
    syncTargetGrade();
});
</script>
@endsection
