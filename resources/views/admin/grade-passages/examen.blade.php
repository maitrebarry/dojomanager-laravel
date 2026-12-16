@extends('layouts.admin')

@section('title', __('messages.grade_passages.tab_exam'))

@php
    $u = Auth::user();
    $roleVal = $u->role->value ?? $u->role;
    $canManage = $u->isSuperAdmin() || $u->hasPermission('PASSAGEGRADES_MANAGE');
    $bareme = $session ? (int) ($session->bareme ?: 20) : 20;
    $scopeLabel = fn ($s) => $s ? ($s->type_grade === 'KEUP' ? ($s->ligue?->nom ?? $s->federation?->nom ?? '-') : ($s->federation?->nom ?? '-')) : '-';
@endphp

@section('content')
{{-- Badges profil / fonction --}}
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3">
    <div></div>
    <div class="d-flex gap-2 flex-wrap">
        <span class="badge bg-primary-subtle text-primary border border-primary">{{ __('messages.grade_passages.profile') }}: {{ $roleVal }}</span>
        <span class="badge bg-light text-dark border">{{ __('messages.grade_passages.bareme') }}: {{ $bareme }} {{ __('messages.grade_passages.per_criterion') }}</span>
    </div>
</div>

@include('admin.grade-passages._tabs', ['active' => 'examen'])

{{-- Sélecteur de session --}}
<div class="card card-navbar shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.grade-passages.examen') }}" class="row g-3 align-items-end">
            <div class="col-12 col-lg-8">
                <label class="form-label">{{ __('messages.grade_passages.select_session') }}</label>
                <select name="session" class="form-select" onchange="if (this.form.salle) this.form.salle.value = ''; this.form.submit()" {{ $sessions->isEmpty() ? 'disabled' : '' }}>
                    @forelse($sessions as $s)
                        <option value="{{ $s->id }}" {{ $session && $session->id === $s->id ? 'selected' : '' }}>
                            {{ \App\Support\Discipline::gradeType($s->type_grade, $s->federation_id) }} • {{ $s->date_session?->format('d/m/Y') }} • {{ $s->lieu }} • {{ $scopeLabel($s) }} • {{ $s->finalisee ? __('messages.grade_passages.finalized_badge') : __('messages.grade_passages.open') }}
                        </option>
                    @empty
                        <option value="">{{ __('messages.grade_passages.empty') }}</option>
                    @endforelse
                </select>
            </div>
            {{-- Fiche papier pour noter au stylo : vierge, ou avec les candidats affichés (même filtre, même ordre). --}}
            <div class="col-12 col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                <a href="{{ route('admin.grade-passages.fiche-notation') }}" target="_blank" class="btn btn-outline-dark"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.grade_passages.fiche_blank') }}</a>
                @if($session)
                    <a href="{{ route('admin.grade-passages.fiche-notation', ['session' => $session->id] + array_filter($arrangement, fn ($v) => $v !== '')) }}" target="_blank" class="btn btn-outline-primary"><i class="fas fa-print me-1"></i> {{ __('messages.grade_passages.fiche_manual') }}</a>
                @endif
            </div>
            @if($session)
                {{-- Filtre par salle et ordre de passage --}}
                <div class="col-12 col-md-4">
                    <label class="form-label">{{ __('messages.grade_passages.filter_salle') }}</label>
                    <select name="salle" class="form-select" onchange="this.form.submit()">
                        <option value="">{{ __('messages.grade_passages.order_all_salles') }} ({{ $salles->count() }})</option>
                        @foreach($salles as $id => $nom)<option value="{{ $id }}" @selected($arrangement['salle'] === (string) $id)>{{ $nom }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label">{{ __('messages.grade_passages.order_label') }}</label>
                    <select name="ordre" class="form-select" onchange="this.form.submit()">
                        @foreach(['grade', 'salle', 'mix'] as $o)<option value="{{ $o }}" @selected($arrangement['ordre'] === $o)>{{ __('messages.grade_passages.order_' . $o) }}</option>@endforeach
                    </select>
                </div>
                @if($arrangement['ordre'] === 'mix')
                    <div class="col-12 col-md-3">
                        <label class="form-label">{{ __('messages.grade_passages.order_par') }}</label>
                        <div class="input-group">
                            <input type="number" name="par" min="1" max="50" value="{{ $arrangement['par'] }}" class="form-control" list="par-presets" onchange="this.form.submit()">
                            <span class="input-group-text">{{ __('messages.grade_passages.order_par_unit') }}</span>
                        </div>
                        <datalist id="par-presets"><option value="3"><option value="5"></datalist>
                        <div class="btn-group btn-group-sm mt-1">
                            @foreach([3, 5] as $n)
                                <button type="submit" name="par" value="{{ $n }}" class="btn btn-outline-secondary {{ $arrangement['par'] === $n ? 'active' : '' }}">{{ $n }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif
        </form>
    </div>
</div>

@if(!$session)
    <div class="card border-0 shadow-sm"><div class="card-body text-muted">{{ __('messages.grade_passages.no_session') }}</div></div>
@else
<div class="card border-0 shadow-sm">
    <div class="card-header card-header-navbar d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
        <div>
            <h5 class="mb-1">{{ __('messages.grade_passages.exam_grid') }}</h5>
            <div class="small opacity-75">{{ __('messages.grade_passages.exam_grid_hint') }}</div>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <span class="badge bg-light text-dark">{{ __('messages.grade_passages.exam_progress', ['done' => $completion['evaluated'], 'total' => $completion['total']]) }}</span>
            @if($pending)<span class="badge bg-warning text-dark" title="{{ __('messages.grade_passages.auto_validated') }}"><i class="fas fa-hourglass-half me-1"></i>{{ __('messages.grade_passages.exam_pending', ['count' => $pending]) }}</span>@endif
            @if($canManage && $session->finalisee)
                <span class="badge bg-secondary"><i class="fas fa-lock me-1"></i>{{ __('messages.grade_passages.finalized_badge') }}</span>
                <form action="{{ route('admin.grade-passages.reopen', $session) }}" method="POST" class="d-inline m-0" onsubmit="return dojoConfirmAction(this, @json(__('messages.grade_passages.reopen_confirm')));">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-warning"><i class="fas fa-lock-open me-1"></i> {{ __('messages.grade_passages.reopen') }}</button>
                </form>
            @endif
            @if($canManage && !$session->finalisee && $completion['complete'])
                <span class="badge bg-success">{{ __('messages.grade_passages.exam_all_done') }}</span>
                <form action="{{ route('admin.grade-passages.finalize', $session) }}" method="POST" class="d-inline m-0" onsubmit="return dojoConfirmAction(this, @json(__('messages.grade_passages.finalize_confirm')));">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-lock me-1"></i> {{ __('messages.grade_passages.finalize') }}</button>
                </form>
            @endif
        </div>
    </div>
    @php $canDecide = $canManage && !$session->finalisee && $candidates->isNotEmpty(); @endphp
    @if($canDecide)
        {{-- Décision groupée : admettre (ou ajourner) les candidats cochés sans saisir leurs notes. --}}
        <form id="batch-decision" method="POST" action="{{ route('admin.grade-passages.decide', $session) }}"
              class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom bg-light">
            @csrf
            <span class="small text-muted me-auto"><i class="fas fa-check-double me-1"></i>{{ __('messages.grade_passages.batch_help') }} <strong class="js-batch-count">0</strong></span>
            <button type="submit" name="resultat" value="ADMIS" class="btn btn-sm btn-success js-batch-btn" disabled
                    onclick="return confirm(@js(__('messages.grade_passages.batch_admit_confirm')))"><i class="fas fa-user-check me-1"></i> {{ __('messages.grade_passages.batch_admit') }}</button>
            <button type="submit" name="resultat" value="AJOURNE" class="btn btn-sm btn-outline-danger js-batch-btn" disabled
                    onclick="return confirm(@js(__('messages.grade_passages.batch_fail_confirm')))"><i class="fas fa-user-xmark me-1"></i> {{ __('messages.grade_passages.batch_fail') }}</button>
        </form>
    @endif
    <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    @if($canDecide)<th class="text-center" style="width: 36px;"><input type="checkbox" class="form-check-input js-batch-all" title="{{ __('messages.grade_passages.batch_all') }}"></th>@endif
                    <th>{{ __('messages.grade_passages.candidate') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.exam_note_forme') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.exam_note_mvt') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.exam_note_poomsae') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.exam_note_attaque') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.exam_note_combat') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.average') }}</th>
                    <th class="text-center">{{ __('messages.grade_passages.result') }}</th>
                    <th class="text-center" style="width: 96px;">{{ __('messages.grade_passages.autosave') }}</th>
                </tr>
            </thead>
            <tbody>
                @php $lastGroup = null; @endphp
                @forelse($candidates as $c)
                    @php $disabled = $session->finalisee || !$canManage; @endphp
                    @if($arrangement['ordre'] === 'mix' && $c->passage_group !== $lastGroup)
                        @php $lastGroup = $c->passage_group; @endphp
                        <tr class="table-secondary"><td colspan="{{ $canDecide ? 10 : 9 }}" class="small fw-semibold py-1">
                            <i class="fas fa-users me-1"></i> {{ __('messages.grade_passages.order_group', ['n' => $lastGroup, 'salle' => $c->salle_nom ?: __('messages.grade_passages.order_no_salle')]) }}
                        </td></tr>
                    @elseif($arrangement['ordre'] === 'salle' && $c->salle_nom !== $lastGroup)
                        @php $lastGroup = $c->salle_nom; @endphp
                        <tr class="table-secondary"><td colspan="{{ $canDecide ? 10 : 9 }}" class="small fw-semibold py-1">
                            <i class="fas fa-house me-1"></i> {{ $c->salle_nom ?: __('messages.grade_passages.order_no_salle') }}
                        </td></tr>
                    @endif
                    <tr class="js-note-row" data-url="{{ route('admin.grade-passages.candidats.notes', [$session, $c]) }}">
                        @if($canDecide)<td class="text-center"><input type="checkbox" name="candidate_ids[]" value="{{ $c->id }}" form="batch-decision" class="form-check-input js-batch-item"></td>@endif
                        <td>
                            <div class="fw-semibold">{{ $c->prenom }} {{ $c->nom }}</div>
                            <div class="small text-muted">{{ $c->salle_nom ?: '-' }} • {{ $c->current_grade_nom ?? '-' }} <i class="fas fa-arrow-right mx-1"></i> {{ $c->proposed_grade_nom ?? '-' }}</div>
                        </td>
                        @foreach(['note_forme','note_mouvement_base','note_poomsea','note_attaque_defense','note_combat'] as $field)
                            <td style="width: 84px;">
                                <input type="number" name="{{ $field }}" class="form-control form-control-sm text-center js-note" min="0" max="{{ $bareme }}" step="0.01"
                                       value="{{ $c->$field !== null ? rtrim(rtrim(number_format($c->$field, 2, '.', ''), '0'), '.') : '' }}"
                                       {{ $disabled ? 'disabled' : '' }}>
                            </td>
                        @endforeach
                        <td class="text-center fw-bold js-average">{{ $c->moyenne_generale !== null ? rtrim(rtrim(number_format($c->moyenne_generale, 2, '.', ''), '0'), '.') : '-' }}</td>
                        <td class="text-center js-result">
                            @if($c->resultat)
                                <span class="badge bg-{{ $c->resultat === 'ADMIS' ? 'success' : 'danger' }}">{{ $c->resultat }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td class="text-center"><span class="js-note-status small text-muted">—</span></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canDecide ? 10 : 9 }}" class="text-center text-muted py-4">{{ __('messages.grade_passages.no_exam_candidate') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection

@section('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Cases à cocher de la décision groupée.
    var items = Array.prototype.slice.call(document.querySelectorAll('.js-batch-item'));
    var all = document.querySelector('.js-batch-all');
    function refreshBatch() {
        var n = items.filter(function (i) { return i.checked; }).length;
        document.querySelectorAll('.js-batch-count').forEach(function (el) { el.textContent = n; });
        document.querySelectorAll('.js-batch-btn').forEach(function (b) { b.disabled = n === 0; });
        if (all) { all.checked = n > 0 && n === items.length; all.indeterminate = n > 0 && n < items.length; }
    }
    items.forEach(function (i) { i.addEventListener('change', refreshBatch); });
    if (all) all.addEventListener('change', function () { items.forEach(function (i) { i.checked = all.checked; }); refreshBatch(); });

    var token = "{{ csrf_token() }}";
    var bareme = {{ $bareme ?? 20 }};
    var L = {
        pending: @json(__('messages.grade_passages.autosave_pending')),
        saving: @json(__('messages.grade_passages.autosave_saving')),
        saved: @json(__('messages.grade_passages.autosave_saved')),
        error: @json(__('messages.grade_passages.autosave_error'))
    };

    function setStatus(el, state) {
        if (!el) return;
        var map = {
            pending: ['text-muted', '… ' + L.pending],
            saving:  ['text-primary', '⏳ ' + L.saving],
            saved:   ['text-success', '✓ ' + L.saved],
            error:   ['text-danger', '⚠ ' + L.error]
        };
        var cfg = map[state] || ['text-muted', '—'];
        el.className = 'js-note-status small ' + cfg[0];
        el.textContent = cfg[1];
    }

    // Enregistrement automatique des notes (debounce 500ms) — fidèle à handleExamInputChange (React)
    document.querySelectorAll('.js-note-row').forEach(function (row) {
        var url = row.dataset.url;
        var avgCell = row.querySelector('.js-average');
        var resultCell = row.querySelector('.js-result');
        var statusEl = row.querySelector('.js-note-status');
        var inputs = Array.prototype.slice.call(row.querySelectorAll('.js-note'));
        if (!inputs.length || !url) return;

        var timer = null;

        function recompute() {
            var vals = inputs.map(function (i) { return parseFloat(i.value) || 0; });
            var moy = vals.reduce(function (a, b) { return a + b; }, 0) / inputs.length;
            if (avgCell) avgCell.textContent = moy.toFixed(2).replace(/\.?0+$/, '');
        }

        function persist() {
            setStatus(statusEl, 'saving');
            var payload = {};
            inputs.forEach(function (i) { payload[i.name] = i.value === '' ? 0 : i.value; });
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) { setStatus(statusEl, 'error'); return; }
                if (avgCell && d.moyenne !== undefined) avgCell.textContent = String(d.moyenne).replace(/\.?0+$/, '');
                if (resultCell && d.resultat) {
                    resultCell.innerHTML = '<span class="badge bg-' + (d.resultat === 'ADMIS' ? 'success' : 'danger') + '">' + d.resultat + '</span>';
                }
                setStatus(statusEl, 'saved');
            })
            .catch(function () { setStatus(statusEl, 'error'); });
        }

        inputs.forEach(function (i) {
            i.addEventListener('input', function () {
                recompute();
                setStatus(statusEl, 'pending');
                if (timer) clearTimeout(timer);
                timer = setTimeout(persist, 500);
            });
        });
    });
});
</script>
@endsection
