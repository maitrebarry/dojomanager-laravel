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
                    <option value="{{ $c->id }}" @selected($c->id === $competition->id)>{{ $c->nom }}{{ $c->datesLabel() ? ' — ' . $c->datesLabel() : '' }} ({{ $c->athletes_count }})</option>
                @endforeach
            </select>
        </form>
        <div style="min-width: 240px;">
            <label class="form-label small text-muted mb-1" for="catFilter">{{ __($L . 'filter_category') }}</label>
            <select id="catFilter" class="form-select">
                <option value="">{{ __($L . 'filter_all_categories') }} ({{ $categories->count() }})</option>
                @foreach($categories->groupBy(fn ($c) => $c['category']->groupLabel()) as $groupLabel => $cats)
                    <optgroup label="{{ $groupLabel }}">
                        @if($cats->count() > 1)<option value="g:{{ $groupLabel }}">{{ __($L . 'filter_whole_group', ['group' => $groupLabel]) }} ({{ $cats->sum(fn ($c) => count($c['rows'])) }})</option>@endif
                        @foreach($cats as $c)<option value="c:{{ $c['category']->id }}">{{ $c['label'] }} ({{ count($c['rows']) }})</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label small text-muted mb-1" for="resultFilter">{{ __($L . 'col_rank') }}</label>
            <select id="resultFilter" class="form-select">
                <option value="">{{ __($L . 'filter_all_results') }}</option>
                <option value="or">🥇 {{ __($L . 'result_or') }}</option>
                <option value="argent">🥈 {{ __($L . 'result_argent') }}</option>
                <option value="bronze">🥉 {{ __($L . 'result_bronze') }}</option>
                <option value="podium">{{ __($L . 'filter_podium') }}</option>
                <option value="participant">{{ __($L . 'result_participant') }}</option>
            </select>
        </div>
        <input type="search" class="form-control mb-0" id="prospectSearch" placeholder="{{ __('messages.search') }}…" style="max-width: 240px;">
    </div>
</div>

<form method="POST" action="{{ route('admin.selections.prospection.add', $selection) }}" id="prospectForm">
    @csrf
    <input type="hidden" name="competition_id" value="{{ $competition->id }}">

    @forelse($categories as $cat)
        <div class="card border-0 shadow-sm mb-3 js-cat" data-cat="{{ $cat['category']->id }}" data-group="{{ $cat['category']->groupLabel() }}">
            <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold text-primary">{{ $cat['label'] }}</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ count($cat['rows']) }}</span>
                @unless($cat['complete'])<span class="badge bg-warning-subtle text-warning-emphasis"><i class="fas fa-hourglass-half me-1"></i>{{ __($L . 'category_pending') }}</span>@endunless
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 36px;"><input type="checkbox" class="form-check-input js-pick-card" title="{{ __($L . 'check_category') }}" aria-label="{{ __($L . 'check_category') }}"></th>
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
                            <tr class="js-row {{ $in ? 'table-success' : '' }}" data-result="{{ $r['resultat'] }}" data-search="{{ mb_strtolower(\Illuminate\Support\Str::ascii($a->prenom . ' ' . $a->nom . ' ' . $a->club)) }}">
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
                <span class="small text-muted ms-1">{{ __($L . 'quick_check') }}</span>
                <div class="btn-group btn-group-sm" role="group" aria-label="{{ __($L . 'quick_check') }}">
                    <button type="button" class="btn btn-outline-warning text-dark js-quick" data-result="or" title="{{ __($L . 'quick_title', ['what' => __($L . 'result_or')]) }}">🥇 {{ __($L . 'result_or') }}</button>
                    <button type="button" class="btn btn-outline-secondary js-quick" data-result="argent" title="{{ __($L . 'quick_title', ['what' => __($L . 'result_argent')]) }}">🥈 {{ __($L . 'result_argent') }}</button>
                    <button type="button" class="btn btn-outline-danger js-quick" data-result="bronze" title="{{ __($L . 'quick_title', ['what' => __($L . 'result_bronze')]) }}">🥉 {{ __($L . 'result_bronze') }}</button>
                    <button type="button" class="btn btn-outline-primary js-quick" data-result="podium" title="{{ __($L . 'quick_title', ['what' => __($L . 'filter_podium')]) }}">{{ __($L . 'filter_podium') }}</button>
                    <button type="button" class="btn btn-outline-dark js-quick" data-result="" title="{{ __($L . 'check_visible') }}"><i class="fas fa-check-double me-1"></i>{{ __($L . 'quick_visible') }}</button>
                </div>
                <button type="button" class="btn btn-sm btn-link text-secondary" id="pickNone">{{ __($L . 'uncheck_all') }}</button>
                <span class="small text-muted" id="visibleInfo"></span>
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

    var resultSel = document.getElementById('resultFilter'), search = document.getElementById('prospectSearch'), catSel = document.getElementById('catFilter');
    var T = { visible: @json(__($L . 'visible_count')), checked: @json(__($L . 'quick_done')) };
    var KEY = 'prospection-{{ $competition->id }}';
    function matches(result, wanted) {
        return !wanted || (wanted === 'podium' ? result !== 'participant' : result === wanted);
    }
    function isShown(tr) { return tr.style.display !== 'none' && tr.closest('.js-cat').style.display !== 'none'; }
    function filter() {
        var q = (search.value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        var cat = catSel.value, res = resultSel.value, total = 0;
        document.querySelectorAll('.js-cat').forEach(function (card) {
            var inCat = !cat || (cat.indexOf('c:') === 0 ? card.dataset.cat === cat.slice(2) : card.dataset.group === cat.slice(2));
            var visible = 0;
            card.querySelectorAll('.js-row').forEach(function (tr) {
                var show = inCat && matches(tr.dataset.result, res) && (!q || tr.dataset.search.indexOf(q) !== -1);
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            card.style.display = visible ? '' : 'none';
            total += visible;
        });
        document.getElementById('visibleInfo').textContent = (cat || res || q) ? T.visible.replace(':count', total) : '';
        syncCards();
        try { sessionStorage.setItem(KEY, JSON.stringify({ cat: cat, res: res })); } catch (e) {}
    }
    // Case d'en-tête : cochée si tous les affichés de la catégorie le sont.
    function syncCards() {
        document.querySelectorAll('.js-cat').forEach(function (card) {
            var box = card.querySelector('.js-pick-card'); if (!box) return;
            var shown = [].slice.call(card.querySelectorAll('.js-pick')).filter(function (c) { return isShown(c.closest('.js-row')); });
            var on = shown.filter(function (c) { return c.checked; }).length;
            box.checked = shown.length > 0 && on === shown.length;
            box.indeterminate = on > 0 && on < shown.length;
            box.disabled = shown.length === 0;
        });
    }
    try {
        var saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
        if (saved) {
            if (saved.cat && catSel.querySelector('option[value="' + CSS.escape(saved.cat) + '"]')) catSel.value = saved.cat;
            if (saved.res) resultSel.value = saved.res;
        }
    } catch (e) {}
    resultSel.addEventListener('change', filter);
    search.addEventListener('input', filter);
    catSel.addEventListener('change', function () { filter(); window.scrollTo({ top: 0, behavior: 'smooth' }); });

    // Coche rapide : or / argent / bronze / podium / tous, parmi les athlètes affichés.
    document.querySelectorAll('.js-quick').forEach(function (b) {
        b.addEventListener('click', function () {
            var n = 0;
            picks.forEach(function (c) {
                var tr = c.closest('.js-row');
                if (isShown(tr) && matches(tr.dataset.result, b.dataset.result) && !c.checked) { c.checked = true; n++; }
            });
            refresh(); syncCards();
            window.dojoToast && dojoToast(n ? 'success' : 'info', T.checked.replace(':count', n));
        });
    });
    document.querySelectorAll('.js-pick-card').forEach(function (box) {
        box.addEventListener('change', function () {
            box.closest('.js-cat').querySelectorAll('.js-pick').forEach(function (c) { if (isShown(c.closest('.js-row'))) c.checked = box.checked; });
            refresh();
        });
    });
    picks.forEach(function (c) { c.addEventListener('change', syncCards); });
    document.getElementById('pickNone').addEventListener('click', function () { picks.forEach(function (c) { c.checked = false; }); refresh(); syncCards(); });
    filter();
    refresh();
});
</script>
@endsection
