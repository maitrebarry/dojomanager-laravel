@extends('layouts.admin')

@section('breadcrumbs')
    <nav aria-label="breadcrumb"><ol class="breadcrumb mb-1 small">
        <li class="breadcrumb-item"><a href="{{ route('admin.selections.index') }}">{{ __('messages.selections.title') }}</a></li>
        <li class="breadcrumb-item"><a href="{{ route('admin.selections.show', $selection) }}">{{ $selection->titre }}</a></li>
        <li class="breadcrumb-item active">{{ __('messages.selections.prospection') }}</li>
    </ol></nav>
@endsection

@section('content')
@php
    $L = 'messages.selections.';
    $medal = [
        'or' => ['🥇', 'warning text-dark'], 'argent' => ['🥈', 'secondary'], 'bronze' => ['🥉', 'danger-subtle text-danger-emphasis'], 'participant' => ['', 'light text-secondary border'],
    ];
    $same = fn ($a, $year) => collect($takenPeople)->contains(fn ($p) => \App\Services\Competition\KnownAthletes::samePerson($p, [
        'key' => \App\Services\Competition\KnownAthletes::nameKey($a->prenom, $a->nom),
        'year' => $a->date_naissance?->year ?? ($a->age ? $year - $a->age : null),
    ]));
    $year = $competition->referenceYear();
@endphp

<p class="text-muted small">{{ __($L . 'prospection_help') }}</p>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap align-items-end gap-3">
        <form method="GET" class="flex-grow-1" style="max-width: 520px;">
            <label class="form-label small text-muted mb-1">{{ __($L . 'source_competition') }}</label>
            <select name="competition_id" class="form-select" onchange="this.form.submit()">
                @foreach($sources as $c)
                    <option value="{{ $c->id }}" @selected($c->id === $competition->id)>{{ $c->nom }}{{ $c->date_competition ? ' — ' . $c->date_competition->format('d/m/Y') : '' }} ({{ $c->athletes_count }})</option>
                @endforeach
            </select>
        </form>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" id="medalistsOnly">
            <label class="form-check-label" for="medalistsOnly">{{ __($L . 'medalists_only') }}</label>
        </div>
        <input type="search" class="form-control mb-0" id="prospectSearch" placeholder="{{ __('messages.search') }}…" style="max-width: 240px;">
    </div>
</div>

<form method="POST" action="{{ route('admin.selections.prospection.add', $selection) }}" id="prospectForm">
    @csrf
    <input type="hidden" name="competition_id" value="{{ $competition->id }}">

    @forelse($categories as $cat)
        <div class="card border-0 shadow-sm mb-3 js-cat">
            <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold text-primary">{{ $cat['label'] }}</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ count($cat['rows']) }}</span>
                @unless($cat['complete'])<span class="badge bg-warning-subtle text-warning-emphasis"><i class="fas fa-hourglass-half me-1"></i>{{ __($L . 'category_pending') }}</span>@endunless
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 36px;"></th>
                            <th>{{ __($L . 'col_rank') }}</th>
                            <th>{{ __($L . 'col_athlete') }}</th>
                            <th class="text-center">{{ __($L . 'col_wins') }}</th>
                            <th class="text-end">{{ __($L . 'col_pesee') }}</th>
                            <th class="text-center">{{ __($L . 'col_age') }}</th>
                            <th>{{ __($L . 'col_club') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cat['rows'] as $r)
                            @php
                                $a = $r['athlete'];
                                $in = isset($taken[$a->id]) || $same($a, $year);
                            @endphp
                            <tr class="js-row {{ $in ? 'table-success' : '' }}" data-medal="{{ $r['resultat'] !== 'participant' ? 1 : 0 }}" data-search="{{ mb_strtolower(\Illuminate\Support\Str::ascii($a->prenom . ' ' . $a->nom . ' ' . $a->club)) }}">
                                <td>
                                    @if($in)
                                        <i class="fas fa-check-circle text-success" title="{{ __($L . 'in_selection') }}"></i>
                                    @else
                                        <input type="checkbox" class="form-check-input js-pick" name="athletes[]" value="{{ $a->id }}" aria-label="{{ $a->fullName() }}">
                                    @endif
                                </td>
                                <td><span class="badge bg-{{ $medal[$r['resultat']][1] }}">{{ $medal[$r['resultat']][0] }} {{ __($L . 'result_' . $r['resultat']) }}</span></td>
                                <td>
                                    <span class="fw-semibold">{{ $a->fullName() }}</span>
                                    @if($in)<span class="small text-success ms-1">{{ __($L . 'in_selection') }}</span>@endif
                                </td>
                                <td class="text-center">{{ $r['victoires'] }}</td>
                                <td class="text-end text-nowrap">{{ $a->poids !== null ? \App\Models\CompetitionCategory::formatKg((float) $a->poids) . ' kg' : '—' }}</td>
                                <td class="text-center">{{ $r['age'] ?? '—' }}</td>
                                <td class="small">{{ $a->club ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="alert alert-light border text-center text-muted">{{ __('messages.competitions.no_athletes') }}</div>
    @endforelse

    {{-- Barre d'action collante --}}
    <div class="position-sticky bottom-0 py-2" style="z-index: 5;">
        <div class="card border-0 shadow">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold"><span id="pickCount">0</span> <i class="fas fa-user-check text-primary"></i></span>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <label class="small text-muted text-nowrap" for="pickStatut">{{ __($L . 'add_as') }}</label>
                    <select name="statut" id="pickStatut" class="form-select form-select-sm" style="width: auto;">
                        <option value="titulaire">{{ __($L . 'titulaire') }}</option>
                        <option value="remplacant">{{ __($L . 'remplacant') }}</option>
                    </select>
                    <a href="{{ route('admin.selections.show', $selection) }}" class="btn btn-sm btn-outline-secondary">{{ __('messages.cancel') }}</a>
                    <button type="submit" class="btn btn-sm btn-primary" id="pickSubmit" disabled><i class="fas fa-plus me-1"></i> {{ __($L . 'add_checked') }}</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var picks = Array.prototype.slice.call(document.querySelectorAll('.js-pick'));
    function refresh() {
        var n = picks.filter(function (c) { return c.checked; }).length;
        document.getElementById('pickCount').textContent = n;
        document.getElementById('pickSubmit').disabled = n === 0;
    }
    picks.forEach(function (c) { c.addEventListener('change', refresh); });

    var only = document.getElementById('medalistsOnly'), search = document.getElementById('prospectSearch');
    function filter() {
        var q = (search.value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        document.querySelectorAll('.js-cat').forEach(function (card) {
            var visible = 0;
            card.querySelectorAll('.js-row').forEach(function (tr) {
                var show = (!only.checked || tr.dataset.medal === '1') && (!q || tr.dataset.search.indexOf(q) !== -1);
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            card.style.display = visible ? '' : 'none';
        });
    }
    only.addEventListener('change', filter);
    search.addEventListener('input', filter);
    refresh();
});
</script>
@endsection
