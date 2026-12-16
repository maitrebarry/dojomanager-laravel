@extends('layouts.admin')

@section('content')
{{-- Changements de grade : demandes des maîtres à décider, puis journal de tous les changements. --}}
<p class="text-muted small">{{ __('messages.grade_governance.page_help') }}</p>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold d-flex align-items-center gap-2">
        <i class="fas fa-inbox"></i> {{ __('messages.grade_governance.pending_title') }}
        <span class="badge {{ $pending->isEmpty() ? 'text-bg-light border' : 'bg-warning text-dark' }}">{{ $pending->count() }}</span>
        @unless($canDecide)<span class="ms-auto small text-muted fw-normal"><i class="fas fa-eye me-1"></i>{{ __('messages.grade_governance.cannot_decide') }}</span>@endunless
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr>
                <th>{{ __('messages.full_name') }}</th><th>{{ __('messages.pratiquants.col_salle') }}</th>
                <th>{{ __('messages.grade_governance.change') }}</th><th>{{ __('messages.grade_governance.motif') }}</th>
                <th>{{ __('messages.grade_governance.asked_by') }}</th>
                @if($canDecide)<th style="width: 330px;">{{ __('messages.grade_governance.decision') }}</th>@endif
            </tr></thead>
            <tbody>
                @forelse($pending as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->disciple?->prenom }} {{ $r->disciple?->nom }}</td>
                        <td class="small">{{ $r->salle?->nom }}</td>
                        <td class="text-nowrap">
                            @if($r->isDates())
                                <span class="badge text-bg-info"><i class="fas fa-calendar-days me-1"></i>{{ __('messages.grade_governance.type_DATES') }}</span>
                                <div class="small text-muted">{{ __('messages.grade_governance.dates_hint', ['grade' => $r->currentGrade?->nom_grade ?? '—']) }}</div>
                            @else
                                {{ $r->currentGrade?->nom_grade ?? '—' }} <i class="fas fa-arrow-right mx-1 text-muted"></i> <strong>{{ $r->requestedGrade?->nom_grade }}</strong>
                                <div class="small text-muted">{{ __('messages.grade_governance.on_date', ['date' => $r->date_obtention?->format('d/m/Y')]) }}</div>
                            @endif
                            @if(!$r->isDates() && $r->disciple && (int) $r->disciple->grade_id !== (int) $r->current_grade_id)
                                <div class="small text-danger"><i class="fas fa-triangle-exclamation me-1"></i>{{ __('messages.grade_governance.grade_moved', ['grade' => $r->disciple->grade?->nom_grade ?? '—']) }}</div>
                            @endif
                        </td>
                        <td class="small">{{ $r->motif }}</td>
                        <td class="small">{{ $r->requestedBy?->name }}<div class="text-muted">{{ $r->created_at->format('d/m/Y') }}</div></td>
                        @if($canDecide)
                            <td>
                                <form method="POST" class="d-flex gap-1">
                                    @csrf
                                    <input type="text" name="decision_note" maxlength="500" class="form-control form-control-sm" placeholder="{{ __('messages.grade_governance.note_placeholder') }}">
                                    <button formaction="{{ route('admin.grade-changes.accept', $r) }}" class="btn btn-sm btn-success" title="{{ __('messages.grade_governance.accept') }}"><i class="fas fa-check"></i></button>
                                    <button formaction="{{ route('admin.grade-changes.refuse', $r) }}" class="btn btn-sm btn-outline-danger" title="{{ __('messages.grade_governance.refuse') }}"><i class="fas fa-xmark"></i></button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">{{ __('messages.grade_governance.no_pending') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($decided->isNotEmpty())
    <details class="mb-4">
        <summary class="small text-primary" style="cursor: pointer;">{{ __('messages.grade_governance.decided_title', ['count' => $decided->count()]) }}</summary>
        <div class="card border-0 shadow-sm mt-2">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <tbody>
                        @foreach($decided as $r)
                            <tr>
                                <td>{{ $r->disciple?->prenom }} {{ $r->disciple?->nom }} <span class="small text-muted">— {{ $r->salle?->nom }}</span></td>
                                <td>{{ $r->isDates() ? __('messages.grade_governance.type_DATES') : $r->requestedGrade?->nom_grade }}</td>
                                <td>@include('admin.grade-changes._status', ['statut' => $r->statut, 'used' => $r->used_at])</td>
                                <td class="small text-muted">{{ $r->decidedBy?->name }}, {{ $r->decided_at?->format('d/m/Y') }}@if($r->decision_note) — {{ $r->decision_note }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </details>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
        <span class="fw-semibold"><i class="fas fa-clock-rotate-left me-1"></i> {{ __('messages.grade_governance.journal_title') }}</span>
        <form method="GET" class="ms-auto">
            <select name="source" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('messages.grade_governance.all_sources') }}</option>
                @foreach(\App\Models\GradeChange::SOURCES as $s)<option value="{{ $s }}" @selected($source === $s)>{{ __('messages.grade_governance.source_' . $s) }}</option>@endforeach
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr>
                <th>{{ __('messages.grade_governance.when') }}</th><th>{{ __('messages.full_name') }}</th><th>{{ __('messages.pratiquants.col_salle') }}</th>
                <th>{{ __('messages.grade_governance.change') }}</th><th>{{ __('messages.grade_governance.source') }}</th><th>{{ __('messages.grade_governance.by') }}</th>
                @if($canDecide)<th></th>@endif
            </tr></thead>
            <tbody>
                @forelse($journal as $j)
                    <tr>
                        <td class="small text-nowrap">{{ $j->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $j->disciple?->prenom }} {{ $j->disciple?->nom }}</td>
                        <td class="small">{{ $j->salle?->nom }}</td>
                        <td class="small">
                            @if($j->source === 'DATES')
                                {{ $j->details }}
                            @else
                                {{ $j->fromGrade?->nom_grade ?? '—' }} <i class="fas fa-arrow-right mx-1 text-muted"></i> <strong>{{ $j->toGrade?->nom_grade }}</strong>
                                @if($j->details)<div class="text-muted">{{ $j->details }}</div>@endif
                            @endif
                        </td>
                        <td>
                            <span class="badge text-bg-light border">{{ __('messages.grade_governance.source_' . $j->source) }}</span>
                            @if($j->reverted_at)<span class="badge bg-secondary ms-1" title="{{ $j->reverted_at->format('d/m/Y H:i') }}"><i class="fas fa-rotate-left me-1"></i>{{ __('messages.grade_governance.reverted_badge') }}</span>@endif
                        </td>
                        <td class="small">{{ $j->user?->name }}</td>
                        @if($canDecide)
                            <td class="text-end">
                                @if(\App\Http\Controllers\Admin\GradeChangeController::revertable($j))
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="{{ __('messages.grade_governance.revert') }}" data-url="{{ route('admin.grade-changes.revert', $j) }}"
                                            onclick="var f = document.getElementById('revertForm'); f.action = this.dataset.url; dojoPromptText(f, {field: 'motif', title: @js(__('messages.grade_governance.revert_title', ['name' => trim(($j->disciple?->prenom ?? '') . ' ' . ($j->disciple?->nom ?? '')), 'from' => $j->toGrade?->nom_grade, 'to' => $j->fromGrade?->nom_grade ?? '—'])), placeholder: @js(__('messages.grade_governance.revert_placeholder')), confirmColor: '#dc3545'});">
                                        <i class="fas fa-rotate-left"></i>
                                    </button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">{{ __('messages.grade_governance.no_journal') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <form method="POST" id="revertForm" class="d-none">@csrf<input type="hidden" name="motif"></form>
    @if($journal->hasPages())<div class="card-footer bg-white">{{ $journal->links() }}</div>@endif
</div>
@endsection
