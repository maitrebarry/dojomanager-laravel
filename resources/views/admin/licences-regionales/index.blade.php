@extends('layouts.admin')

@section('actions')
    <a href="{{ route('admin.licences-regionales.signatures') }}" class="btn btn-outline-dark shadow-sm"><i class="fas fa-signature me-1"></i> {{ __('messages.licence_signatures.menu') }}</a>
    <a href="{{ route('admin.pratiquants.doublons') }}" class="btn btn-outline-danger shadow-sm"><i class="fas fa-clone me-1"></i> {{ __('messages.doublons.menu') }}</a>
    <a href="{{ route('admin.pratiquants.index') }}" class="btn btn-outline-primary shadow-sm"><i class="fas fa-id-card me-1"></i> {{ __('messages.licences_regionales.to_cards') }}</a>
@endsection

@section('content')
@php
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
    $keep = array_filter(['ligue' => $ligues->count() > 1 ? $ligue->id : null, 'annee' => $annee]);
@endphp

<p class="text-muted small">{{ __('messages.licences_regionales.subtitle') }}</p>

@if(session('licenceReceipt'))
    <div class="alert alert-success d-flex flex-wrap align-items-center gap-2">
        <i class="fas fa-receipt"></i> {{ __('messages.licences_regionales.receipt_ready') }}
        <a href="{{ session('licenceReceipt') }}" target="_blank" class="btn btn-sm btn-success ms-auto" id="receiptLink"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.licences_regionales.open_receipt') }}</a>
    </div>
@endif

{{-- Ligue (fédération / superadmin), année et tarif de l'année --}}
<div class="row g-3 mb-3">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end mb-3">
                    @if($ligues->count() > 1)
                        <div class="col-7">
                            <label class="form-label small text-muted mb-1">{{ __('messages.licences_regionales.ligue') }}</label>
                            <select name="ligue" class="form-select form-select-sm" onchange="this.form.submit()">
                                @foreach($ligues as $l)<option value="{{ $l->id }}" @selected($l->id === $ligue->id)>{{ $l->nom }}</option>@endforeach
                            </select>
                        </div>
                    @else
                        <div class="col-7"><div class="small text-muted">{{ __('messages.licences_regionales.ligue') }}</div><div class="fw-semibold">{{ $ligue->nom }}</div></div>
                    @endif
                    <div class="col-5">
                        <label class="form-label small text-muted mb-1">{{ __('messages.licences_regionales.year') }}</label>
                        <select name="annee" class="form-select form-select-sm" onchange="this.form.submit()">
                            @foreach(range(now()->year + 1, now()->year - 4) as $y)<option value="{{ $y }}" @selected($y === $annee)>{{ $y }}</option>@endforeach
                        </select>
                    </div>
                </form>
                <form method="POST" action="{{ route('admin.licences-regionales.tarif') }}" class="row g-2 align-items-end">
                    @csrf
                    <input type="hidden" name="annee" value="{{ $annee }}">
                    @if($ligues->count() > 1)<input type="hidden" name="ligue" value="{{ $ligue->id }}">@endif
                    <div class="col-7">
                        <label class="form-label small text-muted mb-1">{{ __('messages.licences_regionales.tarif', ['annee' => $annee]) }}</label>
                        <div class="input-group input-group-sm">
                            <input type="number" name="montant" min="1" step="1" value="{{ $tarif ? (int) $tarif : '' }}" class="form-control {{ $tarif ? '' : 'is-invalid' }}" required>
                            <span class="input-group-text">FCFA</span>
                        </div>
                    </div>
                    <div class="col-5"><button class="btn btn-sm btn-outline-primary w-100"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button></div>
                    @unless($tarif)<div class="col-12 small text-danger">{{ __('messages.licences_regionales.tarif_missing') }}</div>@endunless
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="row g-3 h-100">
            <div class="col-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __('messages.licences_regionales.stat_total') }}</div><div class="h4 mb-0">{{ $totals['total'] }}</div></div></div></div>
            <div class="col-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __('messages.licences_regionales.stat_paid') }}</div><div class="h4 mb-0 text-success">{{ $totals['paid'] }}</div></div></div></div>
            <div class="col-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">{{ __('messages.licences_regionales.stat_unpaid') }}</div><div class="h4 mb-0 text-danger">{{ $totals['total'] - $totals['paid'] }}</div></div></div></div>
        </div>
    </div>
</div>

{{-- Filtres : une salle (dont « SANS SALLE »), statut, recherche --}}
<form method="GET" class="card border-0 shadow-sm mb-3">
    @foreach($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-4">
            <select name="salle" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('messages.licences_regionales.all_salles') }}</option>
                @foreach($salles as $s)
                    @php $stat = $perSalle[$s->id] ?? ['total' => 0, 'paid' => 0]; @endphp
                    @continue(!$stat['total'] && $s->id !== $salleId)
                    <option value="{{ $s->id }}" @selected($s->id === $salleId)>{{ $s->isSansSalle() ? '⚠ ' : '' }}{{ $s->nom }} ({{ $stat['paid'] }}/{{ $stat['total'] }} {{ __('messages.licences_regionales.paid_short') }})</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="statut" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('messages.licences_regionales.status_all') }}</option>
                <option value="impayes" @selected(request('statut') === 'impayes')>{{ __('messages.licences_regionales.status_unpaid') }}</option>
                <option value="payes" @selected(request('statut') === 'payes')>{{ __('messages.licences_regionales.status_paid') }}</option>
            </select>
        </div>
        <div class="col-md-3"><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="{{ __('messages.pratiquants.search') }}"></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-sm btn-primary flex-fill"><i class="fas fa-filter"></i></button><a href="{{ route('admin.licences-regionales.index', $keep) }}" class="btn btn-sm btn-light flex-fill">{{ __('messages.pratiquants.reset') }}</a></div>
    </div>
</form>

@if($selected)
    <div class="alert alert-warning small d-flex align-items-center gap-2">
        <i class="fas fa-id-card"></i> {{ __('messages.licences_regionales.selection', ['count' => $disciples->count() + $ceinturesNoires->count()]) }}
        <a href="{{ route('admin.licences-regionales.index', $keep) }}" class="ms-auto">{{ __('messages.licences_regionales.selection_clear') }}</a>
    </div>
@endif

{{-- Paiement groupé : les disciples cochés, au tarif de l'année, sur un seul reçu --}}
<form method="POST" action="{{ route('admin.licences-regionales.pay') }}" class="card border-0 shadow-sm mb-4" id="payForm">
    @csrf
    <input type="hidden" name="annee" value="{{ $annee }}">
    @if($ligues->count() > 1)<input type="hidden" name="ligue" value="{{ $ligue->id }}">@endif
    @if($salleId)<input type="hidden" name="salle" value="{{ $salleId }}">@endif
    <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="checkUnpaid">{{ __('messages.licences_regionales.check_unpaid') }}</button>
        <span class="small text-muted">{{ $disciples->count() + $ceinturesNoires->count() }} {{ __('messages.licences_regionales.listed') }}</span>
    </div>
    <div class="table-responsive" style="max-height: 60vh;">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                <tr>
                    <th style="width: 32px;"></th>
                    <th>{{ __('messages.pratiquants.col_name') }}</th>
                    <th>{{ __('messages.pratiquants.col_salle') }}</th>
                    <th>{{ __('messages.pratiquants.col_grade') }}</th>
                    <th>{{ __('messages.licences_regionales.col_licence', ['annee' => $annee]) }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($disciples as $d)
                    @php $payments = $paid->get($d->id); @endphp
                    <tr class="{{ $payments ? 'table-success' : '' }}">
                        <td>@unless($payments)<input type="checkbox" name="ids[]" value="{{ $d->id }}" class="form-check-input js-pay" @checked($ids && in_array($d->id, $ids, true))>@endunless</td>
                        <td>
                            <span class="fw-semibold">{{ $d->prenom }} {{ mb_strtoupper($d->nom) }}</span>
                            @if($d->nmle)<small class="text-muted">· {{ $d->nmle }}</small>@endif
                            @if($d->date_naissance)<small class="text-muted">· {{ $d->date_naissance->format('d/m/Y') }}</small>@endif
                            @if(isset($duplicateIds[$d->id]))
                                <a href="{{ route('admin.pratiquants.doublons') }}" class="badge text-bg-danger text-decoration-none" title="{{ __('messages.doublons.badge_help') }}"><i class="fas fa-clone me-1"></i>{{ __('messages.doublons.badge') }}</a>
                            @endif
                        </td>
                        <td>{{ $d->salle?->nom ?? '-' }}</td>
                        <td class="small">{{ $d->grade?->nom_grade ?? '-' }}</td>
                        <td class="small">
                            @if($payments)
                                @foreach($payments as $p)
                                    <span class="badge text-bg-success">{{ __('messages.licences_regionales.paid_on', ['date' => $p->date_paiement->format('d/m/Y')]) }}</span>
                                    <a href="{{ route('admin.licences-regionales.receipt', $p->reference) }}" target="_blank" class="text-decoration-none">{{ $p->reference }}</a>
                                @endforeach
                                @if($payments->count() > 1)<span class="badge text-bg-danger">{{ __('messages.licences_regionales.paid_twice') }}</span>@endif
                            @else
                                <span class="badge text-bg-secondary">{{ __('messages.licences_regionales.status_unpaid_one') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    @if($ceinturesNoires->isEmpty())
                        <tr><td colspan="5" class="text-center text-muted py-5">{{ __('messages.licences_regionales.none') }}</td></tr>
                    @endif
                @endforelse
                {{-- Ceintures noires du registre (sans fiche disciple) : même licence, même tarif --}}
                @foreach($ceinturesNoires as $m)
                    @php $payments = $paidCn->get($m->id); @endphp
                    <tr class="{{ $payments ? 'table-success' : '' }}">
                        <td>@unless($payments)<input type="checkbox" name="cn_ids[]" value="{{ $m->id }}" class="form-check-input js-pay" @checked($cnIds && in_array($m->id, $cnIds, true))>@endunless</td>
                        <td>
                            <span class="fw-semibold">{{ $m->prenom }} {{ mb_strtoupper($m->nom) }}</span>
                            @if($m->nmle)<small class="text-muted">· {{ $m->nmle }}</small>@endif
                            @if($m->date_naissance)<small class="text-muted">· {{ $m->date_naissance->format('d/m/Y') }}</small>@endif
                            <span class="badge text-bg-dark">{{ __('messages.licences_regionales.black_belt_register') }}</span>
                        </td>
                        <td>{{ $m->salle?->nom ?? '-' }}</td>
                        <td class="small">{{ $m->grade?->nom_grade ?? '-' }}</td>
                        <td class="small">
                            @if($payments)
                                @foreach($payments as $p)
                                    <span class="badge text-bg-success">{{ __('messages.licences_regionales.paid_on', ['date' => $p->date_paiement->format('d/m/Y')]) }}</span>
                                    <a href="{{ route('admin.licences-regionales.receipt', $p->reference) }}" target="_blank" class="text-decoration-none">{{ $p->reference }}</a>
                                @endforeach
                                @if($payments->count() > 1)<span class="badge text-bg-danger">{{ __('messages.licences_regionales.paid_twice') }}</span>@endif
                            @else
                                <span class="badge text-bg-secondary">{{ __('messages.licences_regionales.status_unpaid_one') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">{{ __('messages.cotisations.mode') }}</label>
                <select name="mode_paiement" class="form-select form-select-sm">
                    @foreach($modes as $mode)<option value="{{ $mode }}">{{ __('messages.licences_regionales.mode_' . $mode) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Date</label>
                <input type="date" name="date_paiement" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">{{ __('messages.cotisations.reference') }}</label>
                <input type="text" name="reference_paiement" maxlength="100" class="form-control form-control-sm" placeholder="{{ __('messages.pratiquants.optional') }}">
            </div>
            <div class="col-md-4">
                <button class="btn btn-success w-100" id="payButton" disabled>
                    <i class="fas fa-hand-holding-dollar me-1"></i>
                    {{ __('messages.licences_regionales.pay_button') }} <span id="payCount">0</span> × {{ $tarif ? $fmt($tarif) : '?' }} = <strong id="payTotal">0</strong> FCFA
                </button>
            </div>
        </div>
    </div>
</form>

{{-- Reçus de l'année --}}
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold"><i class="fas fa-receipt me-1"></i> {{ __('messages.licences_regionales.receipts', ['annee' => $annee]) }}</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('messages.licences_regionales.receipt_no') }}</th><th>Date</th><th>{{ __('messages.pratiquants.col_salle') }}</th><th class="text-center">{{ __('messages.licences_regionales.disciples') }}</th><th class="text-end">{{ __('messages.licences_regionales.total') }}</th><th></th></tr></thead>
            <tbody>
                @forelse($receipts as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->reference }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($r->date_paiement)->format('d/m/Y') }}</td>
                        <td>{{ $r->salle_min === $r->salle_max ? ($r->salle_min ?? '-') : __('messages.licences_regionales.several_salles') }}</td>
                        <td class="text-center">{{ $r->nombre }}</td>
                        <td class="text-end">{{ $fmt($r->total) }} FCFA</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.licences-regionales.receipt', $r->reference) }}" target="_blank" class="btn btn-sm btn-outline-success" title="PDF"><i class="fas fa-file-pdf"></i></a>
                            <form method="POST" action="{{ route('admin.licences-regionales.destroy', $r->reference) }}" class="d-inline" onsubmit="return dojoConfirmDelete(this, @js(__('messages.licences_regionales.cancel_confirm', ['reference' => $r->reference, 'count' => $r->nombre])))">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="{{ __('messages.licences_regionales.cancel') }}"><i class="fas fa-ban"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('messages.licences_regionales.no_receipts') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var tarif = {{ (int) ($tarif ?? 0) }};
    var checks = Array.from(document.querySelectorAll('.js-pay'));
    var button = document.getElementById('payButton');
    function refresh() {
        var n = checks.filter(function (c) { return c.checked; }).length;
        document.getElementById('payCount').textContent = n;
        document.getElementById('payTotal').textContent = new Intl.NumberFormat('fr-FR').format(n * tarif);
        button.disabled = !n || !tarif;
    }
    checks.forEach(function (c) { c.addEventListener('change', refresh); });
    document.getElementById('checkUnpaid').addEventListener('click', function () {
        var all = checks.length && checks.every(function (c) { return c.checked; });
        checks.forEach(function (c) { c.checked = !all; });
        refresh();
    });
    document.getElementById('payForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var n = checks.filter(function (c) { return c.checked; }).length;
        var msg = @js(__('messages.licences_regionales.pay_confirm')).replace(':count', n).replace(':total', new Intl.NumberFormat('fr-FR').format(n * tarif));
        dojoConfirmAction(this, msg);
    });
    refresh();

    // Reçu du paiement qui vient d'être fait : ouvert d'office (sinon, le bouton reste là).
    var receipt = document.getElementById('receiptLink');
    if (receipt) { window.open(receipt.href, '_blank'); }
});
</script>
@endsection
