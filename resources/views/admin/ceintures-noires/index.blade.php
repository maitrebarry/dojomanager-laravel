@extends('layouts.admin')

@section('title', __('messages.ceintures_noires.title'))

@section('actions')
    @if(Auth::user() && (Auth::user()->isSuperAdmin() || Auth::user()->hasPermission('CEINTURESNOIRES_CREATE')))
        <a href="{{ route('admin.ceintures-noires.create') }}" class="btn text-white shadow-sm" style="background-color: var(--navbar-bg);">
            <i class="fas fa-plus-circle me-1"></i> {{ __('messages.ceintures_noires.add') }}
        </a>
    @endif
@endsection

@section('content')
@php $canUpdate = Auth::user() && (Auth::user()->isSuperAdmin() || Auth::user()->hasPermission('CEINTURESNOIRES_UPDATE')); @endphp
@if(session('maitre_account'))
    <div class="alert alert-success d-flex align-items-center gap-2"><i class="fas fa-key fa-lg"></i> <div>{{ session('maitre_account') }}</div></div>
@endif
@if($ceinturesNoires->whereNotNull('match')->isNotEmpty())
    <div class="alert alert-warning small"><i class="fas fa-clone me-1"></i> {{ __('messages.ceintures_noires.matches_banner', ['count' => $ceinturesNoires->whereNotNull('match')->count()]) }}</div>
@endif
<div class="card card-navbar shadow-sm">
    <div class="card-header card-header-navbar py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <form method="GET" action="{{ route('admin.ceintures-noires.index') }}" class="flex-grow-1" id="filterForm" style="max-width: 420px;">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                <input type="text" name="search" class="form-control border-start-0 js-auto-filter-text" placeholder="{{ __('messages.search') }}" value="{{ request('search') }}">
            </div>
        </form>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <button type="button" class="btn btn-sm btn-outline-light" id="btnSelectAllCn"><i class="fas fa-check-double me-1"></i> {{ __('messages.disciples.select_all') }}</button>
            <button type="button" class="btn btn-sm btn-outline-light" id="btnClearCn"><i class="fas fa-rotate-left me-1"></i> {{ __('messages.reset') }}</button>
            <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#signatureModal">
                <i class="fas fa-signature me-1"></i> {{ __('messages.licences.sign') }}
            </button>
            <button type="button" class="btn btn-sm btn-light text-dark fw-semibold" id="btnPrintLicencesCn" disabled>
                <i class="fas fa-id-card me-1"></i> {{ __('messages.licences.print') }} (<span id="printCountCn">0</span>)
            </button>
            <span class="badge bg-warning text-dark" id="sigStatus">⚠️ {{ __('messages.licences.signature_missing') }}</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 34px;"></th>
                    <th>{{ __('messages.full_name') }}</th>
                    <th>{{ __('messages.gender') }}</th>
                    <th>{{ __('messages.grade') }}</th>
                    <th>{{ __('messages.salle') }}</th>
                    <th>{{ __('messages.ceintures_noires.origin') }}</th>
                    <th style="width: 170px;" class="text-end">{{ __('messages.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ceinturesNoires as $cn)
                    <tr>
                        <td>
                            @php
                                $checkKind = ['DISCIPLE' => 'disciple', 'GESTIONNAIRE' => 'user', 'MANUELLE' => 'manuelle'][$cn->origine] ?? null;
                            @endphp
                            @if($checkKind)
                                <input type="checkbox" class="form-check-input js-licence-check" data-kind="{{ $checkKind }}" value="{{ $cn->id }}">
                            @endif
                        </td>
                        <td>
                            <span class="fw-semibold">{{ $cn->full_name }}</span>
                            @if($cn->maitre_de)
                                <span class="badge bg-success"><i class="fas fa-user-tie me-1"></i>{{ __('messages.ceintures_noires.maitre_de', ['salle' => $cn->maitre_de]) }}</span>
                            @endif
                            @if($cn->match)
                                <div class="small text-danger mt-1">
                                    <i class="fas fa-clone me-1"></i>{{ __('messages.ceintures_noires.already_disciple', ['name' => $cn->match['name'], 'salle' => $cn->match['salle'] ?? '-', 'grade' => $cn->match['grade'] ?? '-']) }}
                                    @if($canUpdate)
                                        <form method="POST" action="{{ route('admin.ceintures-noires.merge', $cn->id) }}" class="d-inline" onsubmit="return dojoConfirmAction(this, @js(__('messages.ceintures_noires.merge_confirm', ['name' => $cn->match['name']])))">
                                            @csrf
                                            <input type="hidden" name="disciple_id" value="{{ $cn->match['id'] }}">
                                            <button class="btn btn-sm btn-danger py-0 ms-1"><i class="fas fa-code-merge me-1"></i>{{ __('messages.ceintures_noires.merge') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td>{{ $cn->sexe === 'F' ? __('messages.female') : ($cn->sexe === 'M' ? __('messages.male') : '-') }}</td>
                        <td><span class="badge bg-dark">{{ $cn->grade_nom ?? '-' }}</span></td>
                        <td>{{ $cn->salle_nom ?? '-' }}</td>
                        <td>
                            @php
                                $originBadge = ['MANUELLE' => 'info', 'DISCIPLE' => 'secondary', 'GESTIONNAIRE' => 'success'][$cn->origine] ?? 'secondary';
                                $originLabel = [
                                    'MANUELLE' => __('messages.ceintures_noires.manual'),
                                    'DISCIPLE' => __('messages.ceintures_noires.disciple'),
                                    'GESTIONNAIRE' => __('messages.ceintures_noires.manager'),
                                ][$cn->origine] ?? __('messages.ceintures_noires.disciple');
                            @endphp
                            <span class="badge bg-{{ $originBadge }}">{{ $originLabel }}</span>
                        </td>
                        <td class="text-end text-nowrap">
                            @if($cn->can_make_maitre && $canUpdate)
                                <button type="button" class="btn btn-sm btn-outline-success btn-make-maitre" title="{{ __('messages.ceintures_noires.make_maitre') }}"
                                        data-kind="{{ strtolower($cn->origine) }}" data-id="{{ $cn->id }}" data-name="{{ $cn->full_name }}" data-phone="{{ $cn->telephone }}"><i class="fas fa-user-tie"></i></button>
                            @endif
                            @if($cn->editable)
                                <div class="btn-group btn-group-sm" role="group">
                                    @if(Auth::user() && (Auth::user()->isSuperAdmin() || Auth::user()->hasPermission('CEINTURESNOIRES_UPDATE')))
                                        <a href="{{ route('admin.ceintures-noires.edit', $cn->id) }}" class="btn btn-outline-primary" title="{{ __('messages.edit') }}"><i class="fas fa-edit"></i></a>
                                    @endif
                                    @if(Auth::user() && (Auth::user()->isSuperAdmin() || Auth::user()->hasPermission('CEINTURESNOIRES_DELETE')))
                                        <button type="button" class="btn btn-outline-danger btn-delete" data-id="{{ $cn->id }}" data-name="{{ $cn->full_name }}" title="{{ __('messages.delete') }}"><i class="fas fa-trash"></i></button>
                                    @endif
                                </div>
                            @elseif($cn->edit_maitre_url)
                                @if(Auth::user() && (Auth::user()->isSuperAdmin() || Auth::user()->hasPermission('CEINTURESNOIRES_UPDATE')))
                                    <a href="{{ $cn->edit_maitre_url }}" class="btn btn-sm btn-outline-primary" title="{{ __('messages.ceintures_noires.edit_manager') }}"><i class="fas fa-edit"></i></a>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-5 text-muted">{{ __('messages.ceintures_noires.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Faire d'une ceinture noire le maître d'une salle (existante ou nouvelle) --}}
<div class="modal fade" id="makeMaitreModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('admin.ceintures-noires.make-maitre') }}" class="modal-content">
            @csrf
            <input type="hidden" name="kind" id="mmKind">
            <input type="hidden" name="id" id="mmId">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-user-tie me-2"></i>{{ __('messages.ceintures_noires.make_maitre') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold mb-3" id="mmName"></p>
                <label class="form-label">{{ __('messages.ceintures_noires.maitre_salle') }}</label>
                <select name="salle_id" id="mmSalle" class="form-select mb-2">
                    <option value="">{{ __('messages.ceintures_noires.maitre_new_salle') }}</option>
                    @foreach($sallesMaitre as $s)
                        <option value="{{ $s->id }}">{{ $s->nom }}{{ $s->maitreUser ? ' — ' . __('messages.ceintures_noires.maitre_current', ['name' => $s->maitreUser->name]) : '' }}</option>
                    @endforeach
                </select>
                <input type="text" name="salle_nom" id="mmSalleNom" maxlength="140" class="form-control mb-3" placeholder="{{ __('messages.pratiquants.salle_name') }}">
                <label class="form-label">{{ __('messages.ceintures_noires.maitre_mere') }} <span class="text-muted small">({{ __('messages.pratiquants.optional') }})</span></label>
                <select name="salle_mere_id" id="mmMere" class="form-select mb-3">
                    <option value="">{{ __('messages.ceintures_noires.maitre_no_mere') }}</option>
                    @foreach($sallesMaitre->sortBy('nom') as $s)<option value="{{ $s->id }}">{{ $s->nom }}</option>@endforeach
                </select>
                <label class="form-label">{{ __('messages.ceintures_noires.maitre_phone') }}</label>
                <input type="text" name="telephone" id="mmPhone" maxlength="20" class="form-control mb-2">
                @if($canCreateAccount)
                    <label class="form-check"><input type="checkbox" name="compte" value="1" class="form-check-input" checked> {{ __('messages.pratiquants.maitre_create_account') }}</label>
                @endif
                <p class="small text-muted mt-2 mb-0">{{ __('messages.ceintures_noires.make_maitre_help') }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button class="btn btn-success">{{ __('messages.save') }}</button>
            </div>
        </form>
    </div>
</div>

@include('admin.partials._delete_modal', ['question' => __('messages.ceintures_noires.delete_question')])
@include('admin.partials._signature_modal')
@endsection

@section('js')
@include('admin.partials._list_scripts', ['baseUrl' => url('admin/ceintures-noires')])
<script>
document.addEventListener('DOMContentLoaded', function () {
    var checks = Array.from(document.querySelectorAll('.js-licence-check'));
    var printBtn = document.getElementById('btnPrintLicencesCn');
    var printCount = document.getElementById('printCountCn');
    var licencesUrl = '{{ route('admin.licences.disciples') }}';
    function selectedIds(kind) {
        return checks.filter(function (c) { return c.checked && (c.dataset.kind || 'disciple') === kind; }).map(function (c) { return c.value; });
    }
    function refresh() {
        var total = checks.filter(function (c) { return c.checked; }).length;
        printCount.textContent = total;
        printBtn.disabled = total === 0;
    }
    checks.forEach(function (c) { c.addEventListener('change', refresh); });
    document.getElementById('btnSelectAllCn').addEventListener('click', function () { checks.forEach(function (c) { c.checked = true; }); refresh(); });
    document.getElementById('btnClearCn').addEventListener('click', function () { checks.forEach(function (c) { c.checked = false; }); refresh(); });
    printBtn.addEventListener('click', function () {
        var discipleIds = selectedIds('disciple');
        var userIds = selectedIds('user');
        var manuelleIds = selectedIds('manuelle');
        if (discipleIds.length === 0 && userIds.length === 0 && manuelleIds.length === 0) return;
        var params = [];
        if (discipleIds.length) params.push('ids=' + discipleIds.join(','));
        if (userIds.length) params.push('user_ids=' + userIds.join(','));
        if (manuelleIds.length) params.push('manuelle_ids=' + manuelleIds.join(','));
        window.open(licencesUrl + '?' + params.join('&'), '_blank');
    });
    refresh();

    // Faire maître de salle : salle existante, ou nom d'une nouvelle salle.
    var modal = new bootstrap.Modal(document.getElementById('makeMaitreModal'));
    var salle = document.getElementById('mmSalle'), salleNom = document.getElementById('mmSalleNom');
    function toggleNew() { salleNom.classList.toggle('d-none', !!salle.value); salleNom.required = !salle.value; }
    salle.addEventListener('change', toggleNew);
    document.querySelectorAll('.btn-make-maitre').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('mmKind').value = b.dataset.kind;
            document.getElementById('mmId').value = b.dataset.id;
            document.getElementById('mmName').textContent = b.dataset.name;
            document.getElementById('mmPhone').value = b.dataset.phone || '';
            salle.value = ''; salleNom.value = ''; document.getElementById('mmMere').value = ''; toggleNew();
            modal.show();
        });
    });
});
</script>
@endsection
