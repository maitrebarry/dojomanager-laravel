{{-- Onglet Athlètes : saisie, import, liste par catégorie. --}}
@if($categories->isEmpty())
    <div class="alert alert-warning">
        <i class="fas fa-triangle-exclamation me-1"></i> {{ __('messages.competitions.no_categories') }}
        <a href="{{ route('admin.competitions.show', [$competition, 'tab' => 'categories']) }}" class="alert-link">{{ __('messages.competitions.tab_categories') }} →</a>
    </div>
@endif

<div class="d-flex flex-wrap gap-2 mb-3">
    <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#addAthlete"><i class="fas fa-user-plus me-1"></i> {{ __('messages.competitions.add_athlete') }}</button>
    @if($disciples->isNotEmpty())
        <button class="btn btn-info text-white" type="button" data-bs-toggle="modal" data-bs-target="#pickDisciples"><i class="fas fa-users me-1"></i> {{ __('messages.competitions.pick_disciples') }}</button>
    @endif
    <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#importList"><i class="fas fa-file-import me-1"></i> {{ __('messages.competitions.import') }}</button>
    <a class="btn btn-outline-secondary" href="{{ route('admin.competitions.athletes.template', $competition) }}"><i class="fas fa-file-excel me-1"></i> {{ __('messages.competitions.import_template') }}</a>
    <a class="btn btn-outline-success" target="_blank" href="{{ route('admin.competitions.athletes.blank-weigh', $competition) }}"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.competitions.blank_weigh') }}</a>
    @if($competition->athletes->isNotEmpty())
        <a class="btn btn-outline-dark" target="_blank" href="{{ route('admin.competitions.athletes.pdf', $competition) }}"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.competitions.list_pdf') }}</a>
    @endif
    @if($unclassified->isNotEmpty() && $categories->isNotEmpty())
        <form method="POST" action="{{ route('admin.competitions.athletes.assign', $competition) }}">
            @csrf
            <button class="btn btn-outline-warning"><i class="fas fa-wand-magic-sparkles me-1"></i> {{ __('messages.competitions.assign') }}</button>
        </form>
    @endif
</div>

{{-- Ajout manuel en tableau : une ligne par athlète, « Ajouter une ligne » ou Entrée pour la suivante.
     Les lignes passent par la même vérification que l'import (lignes en erreur → écran d'aperçu). --}}
<div class="collapse" id="addAthlete">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.competitions.athletes.confirm', $competition) }}" id="addRowsForm">
                @csrf
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-2" id="addRowsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40px;">#</th>
                                <th>{{ __('messages.competitions.first_name') }} <span class="text-danger">*</span></th>
                                <th>{{ __('messages.competitions.last_name') }} <span class="text-danger">*</span></th>
                                <th style="width: 100px;">{{ __('messages.competitions.weight') }}</th>
                                <th style="width: 80px;">{{ __('messages.competitions.sex') }}</th>
                                <th style="width: 160px;">{{ __('messages.competitions.birth') }}</th>
                                <th>{{ __('messages.competitions.club') }}</th>
                                <th style="width: 40px;"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <template id="addRowTemplate">
                    <tr>
                        <td class="text-muted small row-number"></td>
                        <td><input name="rows[__i__][prenom]" class="form-control form-control-sm" maxlength="100"></td>
                        <td><input name="rows[__i__][nom]" class="form-control form-control-sm" maxlength="100"></td>
                        <td><input name="rows[__i__][poids]" class="form-control form-control-sm" inputmode="decimal" placeholder="kg"></td>
                        <td>
                            <select name="rows[__i__][sexe]" class="form-select form-select-sm">
                                <option value="">-</option><option value="M">M</option><option value="F">F</option>
                            </select>
                        </td>
                        <td><input name="rows[__i__][naissance]" class="form-control form-control-sm" placeholder="15 / 2009 / 12/03/2009"></td>
                        <td><input name="rows[__i__][club]" class="form-control form-control-sm" maxlength="150"></td>
                        <td><button type="button" class="btn btn-sm btn-outline-danger remove-row" title="{{ __('messages.delete') }}"><i class="fas fa-times"></i></button></td>
                    </tr>
                </template>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="addRowButton"><i class="fas fa-plus me-1"></i> {{ __('messages.competitions.add_row') }}</button>
                    <select name="groupe" class="form-select form-select-sm w-auto">
                        <option value="">{{ __('messages.competitions.category_auto') }}</option>
                        @foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                    <button class="btn btn-primary btn-sm ms-auto"><i class="fas fa-save me-1"></i> {{ __('messages.competitions.save_rows') }}</button>
                </div>
            </form>
            <small class="text-muted d-block mt-2">{{ __('messages.competitions.required_hint') }} {{ __('messages.competitions.add_rows_help') }}</small>
        </div>
    </div>
</div>

{{-- Import : fichier ou copier-coller, puis écran d'aperçu --}}
<div class="collapse" id="importList">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.competitions.athletes.import', $competition) }}" enctype="multipart/form-data" class="row g-3">
                @csrf
                <div class="col-md-6">
                    <label class="form-label fw-semibold">{{ __('messages.competitions.import_file') }}</label>
                    <input type="file" name="fichier" class="form-control" accept=".xlsx,.xls,.csv,.ods,.txt,.pdf">
                    <label class="form-label fw-semibold mt-3">{{ __('messages.competitions.import_paste') }}</label>
                    <div class="small text-muted mb-1"><i class="fas fa-camera me-1"></i> {{ __('messages.competitions.import_photo_tip') }}</div>
                    <textarea name="texte" class="form-control font-monospace" rows="5" placeholder="{{ __('messages.competitions.import_paste_placeholder') }}"></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">{{ __('messages.competitions.import_order') }}</label>
                    <select name="ordre" class="form-select mb-1">
                        @foreach($orders as $key => $columns)
                            <option value="{{ $key }}">{{ collect($columns)->map(fn ($c) => __('messages.competitions.col_' . $c))->implode(', ') }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted d-block mb-3">{{ __('messages.competitions.import_order_help') }}</small>
                    <label class="form-label fw-semibold">{{ __('messages.competitions.import_group') }}</label>
                    <select name="groupe" class="form-select">
                        <option value="">{{ __('messages.competitions.import_group_auto') }}</option>
                        @foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                    <small class="text-muted d-block mt-1">{{ __('messages.competitions.import_group_help') }}</small>
                    <small class="text-muted d-block mt-2">{{ __('messages.competitions.required_hint') }}</small>
                    <button class="btn btn-success mt-3"><i class="fas fa-eye me-1"></i> {{ __('messages.competitions.import_read') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Liste par catégorie --}}
@php
    $sections = $categories->filter(fn ($c) => isset($byCategory[$c->id]))->map(fn ($c) => ['id' => $c->id, 'label' => $categoryLabels[$c->id], 'athletes' => $byCategory[$c->id], 'locked' => $c->tirage_valide, 'group' => $c->groupKey()]);
    if ($unclassified->isNotEmpty()) {
        $sections->prepend(['id' => 0, 'label' => __('messages.competitions.unclassified'), 'athletes' => $unclassified, 'locked' => false, 'help' => __('messages.competitions.unclassified_help')]);
    }
    if ($toWeigh->isNotEmpty()) {
        $sections->prepend(['id' => 0, 'label' => __('messages.competitions.to_weigh'), 'athletes' => $toWeigh, 'locked' => false, 'help' => __('messages.competitions.to_weigh_help')]);
    }
@endphp
{{-- Suppression en masse : les cases (attribut form=) visent ce formulaire placé hors du tableau,
     car le tableau contient déjà un formulaire par ligne. --}}
@if($competition->athletes->isNotEmpty())
    <div class="d-flex flex-wrap gap-2 mb-2">
        <form method="POST" action="{{ route('admin.competitions.athletes.destroy-many', $competition) }}" id="bulkDeleteForm" onsubmit="return dojoConfirmDelete(this, @js(__('messages.competitions.delete_selected_confirm')))">
            @csrf @method('DELETE')
            <button class="btn btn-sm btn-outline-danger" id="bulkDeleteButton" disabled>
                <i class="fas fa-trash me-1"></i> {{ __('messages.competitions.delete_selected') }} (<span id="bulkCount">0</span>)
            </button>
        </form>
        <form method="POST" action="{{ route('admin.competitions.athletes.destroy-many', $competition) }}" onsubmit="return dojoConfirmDelete(this, @js(__('messages.competitions.delete_all_confirm')))">
            @csrf @method('DELETE')
            <input type="hidden" name="tout" value="1">
            <button class="btn btn-sm btn-danger"><i class="fas fa-trash-can me-1"></i> {{ __('messages.competitions.delete_all') }}</button>
        </form>
    </div>
@endif

{{-- Filtres de la liste : groupe, catégorie, nom / club. Gardés sur l'appareil. --}}
@if($competition->athletes->isNotEmpty())
    <div class="card border-0 shadow-sm mb-2">
        <div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
            <i class="fas fa-filter text-muted"></i>
            <select class="form-select form-select-sm w-auto" id="athFilterGroup">
                <option value="">{{ __('messages.competitions.weigh_all_groups') }}</option>
                @foreach($groups as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select>
            <select class="form-select form-select-sm w-auto" id="athFilterSection">
                <option value="">{{ __('messages.competitions.filter_all_categories') }}</option>
                @foreach($sections as $i => $section)<option value="{{ $loop->index }}">{{ $section['label'] }} ({{ $section['athletes']->count() }})</option>@endforeach
            </select>
            <input type="search" class="form-control form-control-sm w-auto" id="athFilterText" placeholder="{{ __('messages.competitions.weigh_search') }}">
            <button type="button" class="btn btn-sm btn-light" id="athFilterClear">{{ __('messages.competitions.filter_clear') }}</button>
            <span class="small text-muted ms-auto" id="athFilterCount"></span>
        </div>
    </div>
@endif

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" id="athletesTable">
            <thead class="table-light">
                <tr>
                    <th style="width: 32px;"></th>
                    <th>{{ __('messages.competitions.first_name') }}</th>
                    <th>{{ __('messages.competitions.last_name') }}</th>
                    <th class="text-center">{{ __('messages.competitions.age') }}</th>
                    <th class="text-center">{{ __('messages.competitions.sex') }}</th>
                    <th>{{ __('messages.competitions.club') }}</th>
                    <th class="text-end">{{ __('messages.competitions.weight') }}</th>
                    <th class="text-center">{{ __('messages.competitions.seed') }}</th>
                    <th class="text-end" style="width: 100px;">{{ __('messages.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sections as $section)
                    <tr class="{{ $section['id'] ? 'table-secondary' : 'table-warning' }} js-section-row" data-section="{{ $loop->index }}">
                        <td>
                            @unless($section['locked'])
                                <input type="checkbox" class="form-check-input section-check" data-section="{{ $loop->index }}" title="{{ __('messages.competitions.select_section') }}">
                            @endunless
                        </td>
                        <td colspan="8" class="fw-bold">
                            {{ $section['label'] }} <span class="badge bg-dark ms-1">{{ $section['athletes']->count() }}</span>
                            @if($section['locked'])<span class="badge bg-success ms-1"><i class="fas fa-lock"></i> {{ __('messages.competitions.draw_status_valid') }}</span>@endif
                            @if($section['id'])
                                <a class="small ms-2" target="_blank" href="{{ route('admin.competitions.athletes.pdf', [$competition, 'category' => $section['id']]) }}"><i class="fas fa-file-pdf"></i> PDF</a>
                            @else
                                <div class="small fw-normal">{{ $section['help'] }}</div>
                            @endif
                        </td>
                    </tr>
                    @foreach($section['athletes'] as $a)
                        @php
                            $editData = [
                                'nom' => $a->nom, 'prenom' => $a->prenom, 'poids' => $a->poids !== null ? (float) $a->poids : null, 'sexe' => $a->sexe,
                                'naissance' => $a->date_naissance ? $a->date_naissance->format('d/m/Y') : $a->age,
                                'club' => $a->club, 'tete_de_serie' => $a->tete_de_serie, 'category_id' => $a->category_id,
                            ];
                        @endphp
                        <tr class="js-athlete-row" data-section="{{ $loop->parent->index }}" data-group="{{ $section['group'] ?? $a->groupe }}" data-search="{{ mb_strtolower($a->prenom . ' ' . $a->nom . ' ' . $a->club) }}">
                            <td>
                                @unless($section['locked'])
                                    <input type="checkbox" class="form-check-input athlete-check" name="ids[]" value="{{ $a->id }}" form="bulkDeleteForm" data-section="{{ $loop->parent->index }}">
                                @endunless
                            </td>
                            <td>{{ $a->prenom }}</td>
                            <td class="fw-semibold">{{ $a->nom }}</td>
                            <td class="text-center">{{ $a->sportAge($year) ?? '-' }}</td>
                            <td class="text-center">{{ $a->sexe ?? '-' }}</td>
                            <td>{{ $a->club ?? '-' }}</td>
                            <td class="text-end">{{ $a->poids !== null ? \App\Models\CompetitionCategory::formatKg((float) $a->poids) : '-' }}</td>
                            <td class="text-center">{{ $a->tete_de_serie ?? '' }}</td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    {{-- Tirage validé : correction seulement (poids mal saisi, nom…), catégorie et place gardées. --}}
                                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editAthlete"
                                        data-action="{{ route('admin.competitions.athletes.update', [$competition, $a]) }}"
                                        data-athlete="{{ json_encode($editData) }}" data-locked="{{ $section['locked'] ? 1 : 0 }}"
                                        title="{{ $section['locked'] ? __('messages.competitions.correct_locked') : '' }}">
                                        <i class="fas {{ $section['locked'] ? 'fa-pen-to-square' : 'fa-edit' }}"></i>
                                    </button>
                                    @unless($section['locked'])
                                        <form method="POST" action="{{ route('admin.competitions.athletes.destroy', [$competition, $a]) }}" onsubmit="return dojoConfirmDelete(this, @js(__('messages.competitions.delete_athlete_confirm')))">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash"></i></button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-5">{{ __('messages.competitions.no_athletes') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Modification d'un athlète --}}
<div class="modal fade" id="editAthlete" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content" id="editAthleteForm">
            @csrf @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">{{ __('messages.competitions.edit_athlete') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-12 d-none" id="editLockedNote"><div class="alert alert-warning small mb-1"><i class="fas fa-lock me-1"></i> {{ __('messages.competitions.correct_locked_note') }}</div></div>
                @include('admin.competitions.tabs._athlete_fields', ['athlete' => null, 'withCategory' => true])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.getElementById('editAthlete').addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var data = JSON.parse(button.getAttribute('data-athlete'));
        var form = document.getElementById('editAthleteForm');
        form.action = button.getAttribute('data-action');
        Object.keys(data).forEach(function (key) {
            var field = form.querySelector('[name="' + key + '"]');
            if (field) { field.value = data[key] === null ? '' : data[key]; }
        });
        // Tirage validé : la catégorie ne change pas (correction seulement).
        var locked = button.getAttribute('data-locked') === '1';
        document.getElementById('editLockedNote').classList.toggle('d-none', !locked);
        var category = form.querySelector('[name="category_id"]');
        if (category) { category.disabled = locked; }
    });

    // Filtres de la liste (groupe, catégorie, texte), gardés sur l'appareil.
    (function () {
        var table = document.getElementById('athletesTable'), group = document.getElementById('athFilterGroup');
        if (!table || !group) { return; }
        var section = document.getElementById('athFilterSection'), text = document.getElementById('athFilterText');
        var KEY = 'athletes.filter.' + @js($competition->id);
        try { var saved = JSON.parse(localStorage.getItem(KEY)) || {}; group.value = saved.g || ''; section.value = saved.s || ''; text.value = saved.t || ''; } catch (e) {}
        function apply() {
            var g = group.value, sec = section.value, t = text.value.trim().toLowerCase(), shown = 0, total = 0, visibleSections = {};
            table.querySelectorAll('.js-athlete-row').forEach(function (row) {
                total++;
                var ok = (!g || row.dataset.group === g) && (sec === '' || row.dataset.section === sec) && (!t || row.dataset.search.indexOf(t) !== -1);
                row.style.display = ok ? '' : 'none';
                if (ok) { shown++; visibleSections[row.dataset.section] = true; }
            });
            table.querySelectorAll('.js-section-row').forEach(function (row) { row.style.display = visibleSections[row.dataset.section] ? '' : 'none'; });
            document.getElementById('athFilterCount').textContent = shown + ' / ' + total;
            try { localStorage.setItem(KEY, JSON.stringify({ g: g, s: sec, t: text.value })); } catch (e) {}
        }
        [group, section].forEach(function (el) { el.addEventListener('change', apply); });
        text.addEventListener('input', apply);
        document.getElementById('athFilterClear').addEventListener('click', function () { group.value = ''; section.value = ''; text.value = ''; apply(); });
        apply();
    })();

    // Cases de suppression : une catégorie entière d'un clic, compteur sur le bouton.
    (function () {
        var table = document.getElementById('athletesTable');
        var button = document.getElementById('bulkDeleteButton');
        if (!table || !button) { return; }

        function refresh() {
            var count = table.querySelectorAll('.athlete-check:checked').length;
            document.getElementById('bulkCount').textContent = count;
            button.disabled = count === 0;
        }

        table.addEventListener('change', function (event) {
            var box = event.target;
            if (box.classList.contains('section-check')) {
                table.querySelectorAll('.athlete-check[data-section="' + box.dataset.section + '"]').forEach(function (c) { c.checked = box.checked; });
            }
            refresh();
        });
    })();

    // Saisie en tableau : ajouter / retirer des lignes, Entrée passe à une nouvelle ligne.
    (function () {
        var tbody = document.querySelector('#addRowsTable tbody');
        var template = document.getElementById('addRowTemplate');
        var counter = 0;

        function renumber() {
            tbody.querySelectorAll('.row-number').forEach(function (cell, index) { cell.textContent = index + 1; });
        }

        function addRow(focus) {
            var html = template.innerHTML.replace(/__i__/g, counter++);
            tbody.insertAdjacentHTML('beforeend', html);
            renumber();
            if (focus) { tbody.lastElementChild.querySelector('input').focus(); }
        }

        function isEmpty(row) {
            return Array.prototype.every.call(row.querySelectorAll('input, select'), function (field) { return field.value.trim() === ''; });
        }

        document.getElementById('addRowButton').addEventListener('click', function () { addRow(true); });

        tbody.addEventListener('click', function (event) {
            var button = event.target.closest('.remove-row');
            if (!button) { return; }
            button.closest('tr').remove();
            if (!tbody.children.length) { addRow(false); }
            renumber();
        });

        tbody.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') { return; }
            event.preventDefault();
            var row = event.target.closest('tr');
            if (row === tbody.lastElementChild && !isEmpty(row)) { addRow(true); }
            else if (row.nextElementSibling) { row.nextElementSibling.querySelector('input').focus(); }
        });

        // Les lignes laissées vides ne sont pas envoyées.
        document.getElementById('addRowsForm').addEventListener('submit', function () {
            Array.prototype.forEach.call(tbody.querySelectorAll('tr'), function (row) {
                if (isEmpty(row)) { row.remove(); }
            });
        });

        for (var i = 0; i < 3; i++) { addRow(false); }
    })();
</script>

{{-- Choisir parmi les disciples des salles de la ligue : fiche reprise, il ne reste que la pesée. --}}
@if($disciples->isNotEmpty())
@php
    $groupFilters = $categories->groupBy(fn ($c) => $c->groupKey())->map(fn ($list) => [
        'label' => $list->first()->groupLabel(), 'sexe' => $list->first()->sexe,
        'min' => $list->first()->age_min, 'max' => $list->first()->age_max,
    ]);
    $salles = $disciples->pluck('salle')->filter()->unique()->sort()->values();
@endphp
<div class="modal fade" id="pickDisciples" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('admin.competitions.athletes.disciples', $competition) }}" class="modal-content" id="pickDisciplesForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-users me-1"></i> {{ __('messages.competitions.pick_disciples') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <select class="form-select form-select-sm" data-pick="salle">
                            <option value="">{{ __('messages.competitions.pick_all_salles') }}</option>
                            @foreach($salles as $salle)<option>{{ $salle }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <select class="form-select form-select-sm" data-pick="group" name="groupe">
                            <option value="">{{ __('messages.competitions.pick_all_groups') }}</option>
                            @foreach($groupFilters as $key => $g)<option value="{{ $key }}" data-sexe="{{ $g['sexe'] }}" data-min="{{ $g['min'] }}" data-max="{{ $g['max'] }}">{{ $g['label'] }}@if($g['min'] || $g['max']) ({{ $g['min'] }}{{ $g['max'] ? '-' . $g['max'] : '+' }} ans)@endif</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <input type="search" class="form-control form-control-sm" data-pick="search" placeholder="{{ __('messages.competitions.pick_search') }}">
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center small mb-1">
                    <label class="form-check-label"><input type="checkbox" class="form-check-input me-1" data-pick="all"> {{ __('messages.competitions.pick_check_visible') }}</label>
                    <span class="text-muted" data-pick="count"></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th style="width: 32px;"></th><th>{{ __('messages.competitions.athlete') }}</th><th>{{ __('messages.competitions.sex') }}</th><th>{{ __('messages.competitions.age') }}</th><th>{{ __('messages.competitions.club') }}</th><th>{{ __('messages.competitions.pick_grade_source') }}</th></tr></thead>
                        <tbody>
                            @foreach($disciples as $d)
                                @php [$kind, $refId] = explode(':', $d['ref']); @endphp
                                <tr data-salle="{{ $d['salle'] }}" data-sexe="{{ $d['sexe'] }}" data-age="{{ $d['age'] }}" data-text="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($d['name'] . ' ' . $d['salle'])) }}" class="{{ $d['in'] ? 'text-muted' : '' }}">
                                    <td>@if($d['in'])<i class="fas fa-check text-success" title="{{ __('messages.competitions.pick_already') }}"></i>@else<input type="checkbox" class="form-check-input js-known" name="{{ $kind === 'd' ? 'disciples' : 'athletes' }}[]" value="{{ $refId }}">@endif</td>
                                    <td class="fw-semibold">{{ $d['name'] }}@if($d['in']) <small class="text-success fw-normal">· {{ __('messages.competitions.pick_already') }}</small>@endif</td>
                                    <td>{{ $d['sexe'] ?: '-' }}</td>
                                    <td>{{ $d['age'] ?? '-' }}</td>
                                    <td>{{ $d['salle'] ?: '-' }}</td>
                                    <td class="small">@if($kind === 'd'){{ $d['grade'] ?: '-' }}@else<span class="badge text-bg-light border">{{ __('messages.competitions.pick_source_competition') }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <small class="text-muted d-block mt-2">{{ __('messages.competitions.pick_help') }}</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('messages.cancel') }}</button>
                <button class="btn btn-primary" data-pick="submit" disabled><i class="fas fa-user-plus me-1"></i> <span>{{ __('messages.competitions.pick_add') }}</span></button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        var form = document.getElementById('pickDisciplesForm');
        var q = function (n) { return form.querySelector('[data-pick="' + n + '"]'); };
        var rows = Array.from(form.querySelectorAll('tbody tr'));
        var label = q('submit').querySelector('span'), base = label.textContent;
        function visible(row) { return row.style.display !== 'none'; }
        function refresh() {
            var checked = form.querySelectorAll('input.js-known:checked').length;
            q('submit').disabled = !checked;
            label.textContent = base + (checked ? ' (' + checked + ')' : '');
            q('count').textContent = rows.filter(visible).length + ' / ' + rows.length;
        }
        function filter() {
            var salle = q('salle').value, g = q('group').selectedOptions[0], text = q('search').value.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            rows.forEach(function (row) {
                var age = row.dataset.age === '' ? null : +row.dataset.age, ok = true;
                if (salle && row.dataset.salle !== salle) { ok = false; }
                if (g && g.value) {
                    if (g.dataset.sexe && row.dataset.sexe && row.dataset.sexe !== g.dataset.sexe) { ok = false; }
                    if (age !== null && ((g.dataset.min && age < +g.dataset.min) || (g.dataset.max && age > +g.dataset.max))) { ok = false; }
                }
                if (text && row.dataset.text.indexOf(text) === -1) { ok = false; }
                row.style.display = ok ? '' : 'none';
                // Caché par un filtre : décoché (sinon il serait ajouté avec le groupe choisi).
                var box = row.querySelector('input[type=checkbox]');
                if (!ok && box) { box.checked = false; }
            });
            q('all').checked = false;
            refresh();
        }
        ['salle', 'group'].forEach(function (n) { q(n).addEventListener('change', filter); });
        q('search').addEventListener('input', filter);
        q('all').addEventListener('change', function () {
            var on = this.checked;
            rows.filter(visible).forEach(function (row) { var box = row.querySelector('input[type=checkbox]'); if (box) { box.checked = on; } });
            refresh();
        });
        form.addEventListener('change', function (e) { if (e.target.classList.contains('js-known')) { refresh(); } });
        filter();
    })();
</script>
@endif
