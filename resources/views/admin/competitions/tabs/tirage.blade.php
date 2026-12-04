{{-- Onglet Tirage : tirer, vérifier, valider (verrouiller), imprimer. --}}
<style>
    /* Tablette (écran étroit, ou tactile jusqu'à 1400 px en paysage) : chaque combat en bloc — n° et tour, puis les deux combattants
       côte à côte, puis la saisie sur toute la largeur. */
    @media (max-width: 991.98px), (pointer: coarse) and (max-width: 1400px) {
        .results-table thead { display: none; }
        .results-table tr.fight-row { display: grid; grid-template-columns: 1fr 1fr; border-bottom: 2px solid #dee2e6; padding: 6px 0; }
        .results-table tr.fight-row > td { border: 0; padding: 3px 6px; }
        .results-table .fight-no::before { content: 'N° '; font-weight: normal; color: #6c757d; }
        .results-table .fight-stage { text-align: right; }
        .results-table .fight-athlete { border-left: 4px solid var(--corner) !important; font-size: 15px; }
        .results-table .fight-result { grid-column: 1 / -1; }
        .results-table tr.js-rounds > td { display: block; }
    }
    /* Catégorie rechargée car modifiée sur un autre poste. */
    .js-category-card.live-updated { box-shadow: 0 0 0 3px #0dcaf0 !important; transition: box-shadow .4s; }
    /* Écran tactile : boutons et cases plus grands. */
    @media (pointer: coarse) {
        .results-table .js-result-form .btn, .results-table .js-result-form .form-control, .results-table .js-result-form .form-select,
        .results-table .js-rounds .btn, .results-table .js-rounds .form-control, .results-table .js-rounds .form-select { min-height: 42px; font-size: 15px; }
        .results-table .js-score { max-width: 110px !important; }
    }
</style>

@php $drawn = $categories->contains(fn ($c) => $c->tirage_at); @endphp
<div class="alert alert-light border small"><i class="fas fa-scale-balanced me-1"></i> {{ __('messages.competitions.draw_rules') }} {{ __($competition->bronze === 'match' ? 'messages.competitions.bronze_note_match' : 'messages.competitions.bronze_note') }}</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <form method="POST" action="{{ route('admin.competitions.draw.all', $competition) }}" onsubmit="return dojoConfirmAction(this, @js(__('messages.competitions.redraw_confirm')))">
        @csrf
        <button class="btn btn-primary" @disabled($categories->isEmpty())><i class="fas fa-shuffle me-1"></i> {{ __('messages.competitions.draw_all') }}</button>
    </form>
    <button type="button" class="btn btn-dark js-chrono-open"><i class="fas fa-stopwatch me-1"></i> {{ __('messages.competitions.chrono') }}</button>
    @if($drawn)
        <a class="btn btn-outline-dark" target="_blank" href="{{ route('admin.competitions.draw.pdf', $competition) }}"><i class="fas fa-file-pdf me-1"></i> {{ __('messages.competitions.draw_pdf') }}</a>
        <a class="btn btn-outline-dark" target="_blank" href="{{ route('admin.competitions.fights.pdf', $competition) }}"><i class="fas fa-list-ol me-1"></i> {{ __('messages.competitions.fights_pdf') }}</a>
        {{-- Sans les combats déjà joués : à réimprimer en cours de journée. --}}
        <a class="btn btn-success" target="_blank" href="{{ route('admin.competitions.order.pdf', [$competition, 'restants' => 1]) }}" title="{{ __('messages.competitions.remaining_order_help') }}"><i class="fas fa-print me-1"></i> {{ __('messages.competitions.remaining_order_pdf') }}</a>
        <a class="btn btn-outline-success" target="_blank" href="{{ route('admin.competitions.fights.pdf', [$competition, 'restants' => 1]) }}"><i class="fas fa-print me-1"></i> {{ __('messages.competitions.remaining_fights_pdf') }}</a>
        <a class="btn btn-outline-success" target="_blank" href="{{ route('admin.competitions.draw.pdf', [$competition, 'restants' => 1]) }}" title="{{ __('messages.competitions.remaining_draw_help') }}"><i class="fas fa-print me-1"></i> {{ __('messages.competitions.remaining_draw_pdf') }}</a>
    @endif
    @if($categories->contains(fn ($c) => $c->athletes_count > 0))
        <a class="btn btn-outline-warning text-dark" target="_blank" href="{{ route('admin.competitions.palmares.pdf', $competition) }}" title="{{ __('messages.competitions.palmares_help') }}"><i class="fas fa-trophy me-1"></i> {{ __('messages.competitions.palmares_pdf') }}</a>
    @endif
</div>

<div id="liveNotice" class="alert alert-info d-none d-flex flex-wrap align-items-center gap-2">
    <i class="fas fa-rotate"></i> {{ __('messages.competitions.live_reload_needed') }}
    <button type="button" class="btn btn-sm btn-primary ms-auto" onclick="location.reload()">{{ __('messages.competitions.live_reload') }}</button>
</div>
<div class="small text-muted mb-2"><i class="fas fa-tower-broadcast me-1 text-success"></i> {{ __('messages.competitions.live_help') }}</div>

<div id="medals">@include('admin.competitions.tabs._medals')</div>

{{-- Filtres : une catégorie, ou les catégories d'un athlète (nom, prénom ou club). Gardés sur l'appareil. --}}
@php $withAthletes = $categories->filter(fn ($c) => $c->athletes_count > 0); @endphp
@if($withAthletes->count() > 1)
    <div class="card border-0 shadow-sm mb-3 position-sticky" style="top: 0; z-index: 5;">
        <div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
            <i class="fas fa-filter text-muted"></i>
            <select id="filterCategory" class="form-select form-select-sm w-auto" style="max-width: 320px;">
                <option value="">{{ __('messages.competitions.filter_all_categories') }}</option>
                @foreach($withAthletes as $c)<option value="{{ $c->id }}">{{ $categoryLabels[$c->id] }}</option>@endforeach
            </select>
            <input type="search" id="filterAthlete" class="form-control form-control-sm w-auto" style="min-width: 220px;" placeholder="{{ __('messages.competitions.filter_athlete') }}">
            <button type="button" id="filterClear" class="btn btn-sm btn-light">{{ __('messages.competitions.filter_clear') }}</button>
            <span id="filterCount" class="small text-muted ms-auto"></span>
        </div>
    </div>
@endif
<div id="filterEmpty" class="alert alert-light border text-center d-none">{{ __('messages.competitions.filter_none') }}</div>

@forelse($categories->filter(fn ($c) => $c->athletes_count > 0) as $c)
    @include('admin.competitions.tabs._category_card', ['c' => $c, 'podium' => $podiums[$c->id]])
@empty
    <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">{{ __('messages.competitions.no_athletes') }}</div></div>
@endforelse

@if($legacyCombats->isNotEmpty())
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-white fw-semibold">{{ __('messages.competitions.legacy_fights') }}</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>{{ __('messages.competitions.round') }}</th><th>{{ __('messages.competitions.fighter1') }}</th><th>{{ __('messages.competitions.fighter2') }}</th><th>{{ __('messages.competitions.winner') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach($legacyCombats as $combat)
                        <tr>
                            <td>{{ $combat->tour }}</td>
                            <td>{{ $combat->combattant1?->full_name ?? '-' }}</td>
                            <td>{{ $combat->combattant2?->full_name ?? '-' }}</td>
                            <td>{{ $combat->vainqueur?->full_name ?? '-' }}</td>
                            <td class="text-end">
                                <form action="{{ route('admin.competitions.combats.remove', [$competition, $combat]) }}" method="POST" onsubmit="return dojoConfirmDelete(this)">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<script>
    // Résultats saisis sans recharger la page : la carte de la catégorie et les médailles
    // sont remplacées par la version renvoyée par le serveur, puis le curseur va au
    // combat suivant. Score chiffré + Entrée : le vainqueur est déduit du score.
    (function () {
        var competitionId = @json($competition->id);

        // ---------- Brouillons de score : tapés mais pas encore enregistrés ----------
        // Gardés sur l'appareil par combat, remis à leur place au retour sur la page.
        var drafts = (function () {
            var KEY = 'tirage.drafts.' + competitionId;
            var read = function () { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; } };
            var write = function (all) { try { localStorage.setItem(KEY, JSON.stringify(all)); } catch (e) {} };
            return {
                all: read,
                set: function (id, value) { var all = read(); if (value) { all[id] = value; } else { delete all[id]; } write(all); },
                remove: function (id) { var all = read(); delete all[id]; write(all); },
                restore: function (root) {
                    var all = read();
                    (root || document).querySelectorAll('.js-score').forEach(function (input) {
                        var value = all[input.dataset.combat];
                        if (value && !input.value) {
                            input.value = value;
                            input.classList.add('border-warning', 'border-2');
                            input.title = @js(__('messages.competitions.draft_restored'));
                        }
                    });
                }
            };
        })();

        document.addEventListener('input', function (event) {
            var input = event.target;
            if (!input.classList || !input.classList.contains('js-score')) { return; }
            drafts.set(input.dataset.combat, input.value.trim());
            rememberCategory(input);
        });

        // Clic sur un lien de l'application avec un score tapé mais pas enregistré : confirmation
        // SweetAlert. (La fenêtre native du navigateur n'est pas utilisée : on ne peut pas la
        // personnaliser, et le brouillon est de toute façon gardé et remis au retour.)
        document.addEventListener('click', function (event) {
            var link = event.target.closest && event.target.closest('a[href]');
            if (!link || link.target === '_blank' || link.getAttribute('href').charAt(0) === '#' || event.ctrlKey || event.metaKey) { return; }
            var pending = Array.prototype.filter.call(document.querySelectorAll('.js-score'), function (i) { return i.value.trim() !== ''; });
            var chronoRunning = window.dojoTirageChrono && window.dojoTirageChrono.isRunning();
            if ((!pending.length && !chronoRunning) || !window.Swal) { return; }
            event.preventDefault();
            Swal.fire({
                title: @js(__('messages.competitions.leave_title')),
                text: chronoRunning ? @js(__('messages.competitions.chrono_leave_text')) : @js(__('messages.competitions.leave_text')),
                icon: 'warning', showCancelButton: true, reverseButtons: true,
                confirmButtonColor: '#6c757d', cancelButtonColor: '#0f5132',
                confirmButtonText: @js(__('messages.competitions.leave_anyway')),
                cancelButtonText: @js(__('messages.competitions.leave_stay'))
            }).then(function (r) {
                if (r.isConfirmed) { window.location.href = link.href; }
                else if (pending.length) { pending[0].scrollIntoView({ block: 'center' }); pending[0].focus(); }
            });
        });

        // ---------- Retour à la catégorie où l'on était ----------
        var LAST = 'tirage.last.' + competitionId;
        function rememberCategory(element) {
            var card = element.closest('.js-category-card');
            if (card) { try { localStorage.setItem(LAST, card.dataset.category); } catch (e) {} }
        }
        document.addEventListener('focusin', function (event) { if (event.target.classList && event.target.classList.contains('js-score')) { rememberCategory(event.target); } });

        // ---------- Filtres par catégorie et par athlète ----------
        var FILTER = 'tirage.filter.' + competitionId;
        var category = document.getElementById('filterCategory');
        var athlete = document.getElementById('filterAthlete');
        var simplify = function (v) { return (v || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); };

        function applyFilter() {
            var cat = category ? category.value : '';
            var term = athlete ? simplify(athlete.value) : '';
            var shown = 0;
            document.querySelectorAll('.js-category-card').forEach(function (card) {
                var visible = (!cat || card.dataset.category === cat) && (!term || card.dataset.search.indexOf(term) !== -1);
                card.classList.toggle('d-none', !visible);
                if (visible) { shown++; }
                // L'athlète cherché est surligné dans le tableau et dans la liste des combats.
                card.querySelectorAll('.bracket div, table td').forEach(function (cell) {
                    var hit = term && cell.children.length <= 2 && simplify(cell.textContent).indexOf(term) !== -1;
                    cell.style.outline = hit ? '2px solid #f59e0b' : '';
                    cell.style.backgroundColor = hit && cell.tagName === 'TD' ? '#fef3c7' : '';
                });
            });
            var total = document.querySelectorAll('.js-category-card').length;
            var counter = document.getElementById('filterCount');
            if (counter) { counter.textContent = (cat || term) ? shown + ' / ' + total + ' ' + @js(__('messages.competitions.filter_shown')) : ''; }
            document.getElementById('filterEmpty').classList.toggle('d-none', shown > 0 || (!cat && !term));
            try { localStorage.setItem(FILTER, JSON.stringify({ category: cat, athlete: athlete ? athlete.value : '' })); } catch (e) {}
        }

        if (category) {
            try {
                var saved = JSON.parse(localStorage.getItem(FILTER)) || {};
                if (saved.category && category.querySelector('option[value="' + saved.category + '"]')) { category.value = saved.category; }
                athlete.value = saved.athlete || '';
            } catch (e) {}
            category.addEventListener('change', applyFilter);
            athlete.addEventListener('input', applyFilter);
            document.getElementById('filterClear').addEventListener('click', function () { category.value = ''; athlete.value = ''; applyFilter(); });
        }

        document.addEventListener('tirage:card-updated', function (event) {
            drafts.restore(document.getElementById('categorie-' + event.detail.category));
            roundDrafts.restore(document.getElementById('categorie-' + event.detail.category));
            applyFilter();
        });

        applyFilter();
        drafts.restore();
        // Retour sur la page : on revient à la catégorie où l'on saisissait (sauf lien direct #categorie-…).
        try {
            var last = localStorage.getItem(LAST);
            var lastCard = last && document.getElementById('categorie-' + last);
            if (!location.hash && lastCard && !lastCard.classList.contains('d-none')) { lastCard.scrollIntoView({ block: 'start' }); }
        } catch (e) {}

        function toast(type, message) {
            if (window.dojoToast) { window.dojoToast(type, message); } else { alert(message); }
        }

        function send(form) {
            // Grille de manches repliée : ses cases ne sont pas envoyées (score seul).
            var hidden = form.id ? document.querySelectorAll('.js-rounds.d-none [form="' + form.id + '"]') : [];
            hidden.forEach(function (i) { i.disabled = true; });
            var body = new FormData(form);
            hidden.forEach(function (i) { i.disabled = false; });
            var buttons = form.querySelectorAll('button');
            buttons.forEach(function (b) { b.disabled = true; });
            fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: body
            }).then(function (response) {
                return response.json().then(function (data) { return { ok: response.ok, data: data }; });
            }).then(function (result) {
                var data = result.data;
                if (!result.ok) {
                    var errors = data.errors ? [].concat.apply([], Object.values(data.errors)) : [data.message];
                    toast('error', errors.join(' '));
                    buttons.forEach(function (b) { b.disabled = false; });
                    return;
                }
                // Avant de remplacer la carte : relâcher la case active (son dernier « change » part
                // maintenant) et arrêter les enregistrements automatiques en attente.
                var oldCard = document.getElementById('categorie-' + data.category);
                if (document.activeElement && oldCard && oldCard.contains(document.activeElement)) { document.activeElement.blur(); }
                if (oldCard) { oldCard.querySelectorAll('.js-rounds').forEach(function (r) { clearTimeout(r._autoSave); }); }
                var holder = document.createElement('div');
                holder.innerHTML = data.card.trim();
                var combat = (form.querySelector('.js-score') || {}).dataset;
                if (combat && combat.combat) { drafts.remove(combat.combat); roundDrafts.remove(combat.combat); }
                document.getElementById('categorie-' + data.category).replaceWith(holder.firstElementChild);
                document.getElementById('medals').innerHTML = data.medals;
                if (data.version) { live.versions[data.category] = data.version; }
                document.dispatchEvent(new CustomEvent('tirage:card-updated', { detail: { category: data.category } }));
                toast('success', data.message);
                var next = document.querySelector('#categorie-' + data.category + ' .js-score');
                if (next) { next.focus(); }
            }).catch(function () {
                buttons.forEach(function (b) { b.disabled = false; });
                toast('error', @js(__('messages.competitions.network_error')));
            });
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form.classList || !form.classList.contains('js-result-form')) { return; }
            event.preventDefault();
            if (!form.dataset.confirm) { send(form); return; }
            if (!window.Swal) { if (confirm(form.dataset.confirm)) { send(form); } return; }
            Swal.fire({
                text: form.dataset.confirm, icon: 'question', showCancelButton: true,
                confirmButtonColor: '#0f5132', cancelButtonColor: '#6c757d',
                confirmButtonText: @js(__('messages.confirm')), cancelButtonText: @js(__('messages.cancel'))
            }).then(function (r) { if (r.isConfirmed) { send(form); } });
        });

        // Notes par manche : ouvrir la grille sous le combat, et calculer en direct le vainqueur
        // de chaque manche puis du combat (premier à « rounds_to_win » manches).
        var corners = { 1: @js($profile['corners'][1]['short']), 2: @js($profile['corners'][2]['short']) };
        document.addEventListener('click', function (event) {
            // Modifier un combat joué : ligne de modification sous le combat.
            var edit = event.target.closest && event.target.closest('.js-edit-toggle');
            if (edit) {
                var editRow = document.getElementById('modifier-' + edit.dataset.combat);
                var grid = document.getElementById('modifier-manches-' + edit.dataset.combat);
                editRow.classList.toggle('d-none');
                if (editRow.classList.contains('d-none')) {
                    if (grid) { grid.classList.add('d-none'); }
                } else {
                    if (grid && grid.querySelector('.js-round-a').value !== '') { grid.classList.remove('d-none'); updateRounds(grid, false); }
                    editRow.querySelector('input[name="score"]').focus();
                }
                return;
            }
            var toggle = event.target.closest && event.target.closest('.js-rounds-toggle');
            if (!toggle) { return; }
            var row = document.getElementById(toggle.dataset.target || 'manches-' + toggle.dataset.combat);
            row.classList.toggle('d-none');
            toggle.textContent = (row.classList.contains('d-none') ? '▸ ' : '▾ ') + toggle.textContent.replace(/^[▸▾]\s*/, '');
            if (!row.classList.contains('d-none')) { updateRounds(row, false); row.querySelector('.js-round-a').focus(); }
        });
        // Notes gardées sur l'appareil tant qu'elles ne sont pas enregistrées (combat → champs).
        var roundDrafts = (function () {
            var KEY = 'tirage.rounds.' + competitionId;
            var read = function () { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; } };
            var write = function (all) { try { localStorage.setItem(KEY, JSON.stringify(all)); } catch (e) {} };
            return {
                save: function (row) {
                    var all = read(), values = {}, any = false;
                    row.querySelectorAll('input, select').forEach(function (i) { if (i.value) { values[i.name] = i.value; any = true; } });
                    if (any) { all[row.id] = values; } else { delete all[row.id]; }
                    write(all);
                },
                remove: function (combatId) { var all = read(); delete all['manches-' + combatId]; write(all); },
                restore: function (root) {
                    var all = read();
                    (root || document).querySelectorAll('.js-rounds:not([data-edit])').forEach(function (row) {
                        if (row.dataset.shared === '1') { updateRounds(row, false); return; } // notes du serveur : elles priment
                        var values = all[row.id];
                        if (!values) { return; }
                        row.querySelectorAll('input, select').forEach(function (i) { if (values[i.name] !== undefined) { i.value = values[i.name]; } });
                        row.classList.remove('d-none');
                        updateRounds(row, false);
                    });
                }
            };
        })();

        // Calcul en direct ; quand les notes désignent un vainqueur (et rien n'est incomplet),
        // le résultat s'enregistre tout seul après 2 s sans frappe (le temps de finir un nombre).
        var AUTO_DELAY = 2000;
        function updateRounds(row, autoSave) {
            var toWin = +row.dataset.toWin, wins = { 1: 0, 2: 0 }, done = false, ok = true;
            row.querySelectorAll('.js-round').forEach(function (r) {
                var a = r.querySelector('.js-round-a').value.trim(), b = r.querySelector('.js-round-b').value.trim();
                var tie = r.querySelector('.js-round-tie'), out = r.querySelector('.js-round-winner'), w = 0;
                var dec = r.querySelector('.js-round-dec'), byDecision = dec && dec.value !== 'points';
                r.classList.toggle('opacity-50', done);
                // Vainqueur à désigner : égalité aux points, ou manche gagnée autrement (PTG, PUN…).
                tie.classList.toggle('d-none', !(byDecision || (a !== '' && b !== '' && +a === +b)));
                if (byDecision) { w = +tie.value; }
                else if (a !== '' && b !== '') { w = +a > +b ? 1 : (+b > +a ? 2 : +tie.value); }
                if (byDecision ? !w : ((a === '') !== (b === '') || (a !== '' && b !== '' && !w))) { ok = false; } // vainqueur manquant ou manche incomplète
                if (done && (a !== '' || b !== '')) { ok = false; } // manche jouée après la victoire
                out.textContent = w ? '→ ' + corners[w] + (byDecision ? ' (' + dec.selectedOptions[0].textContent + ')' : '') : '';
                if (done && byDecision) { ok = false; } // manche après la victoire
                if (w && !done) { wins[w]++; done = wins[w] >= toWin; }
            });
            var winner = wins[1] >= toWin ? 1 : (wins[2] >= toWin ? 2 : 0);
            var summary = row.querySelector('.js-rounds-summary');
            summary.textContent = (wins[1] || wins[2]) ? wins[1] + '-' + wins[2] + (winner ? ' : ' + corners[winner] + ' gagne' : '') : '';
            clearTimeout(row._autoSave);
            if (autoSave !== false && winner && ok) {
                summary.textContent += ' — ' + @js(__('messages.competitions.rounds_autosave'));
                row._autoSave = setTimeout(function () {
                    var save = row.querySelector('.js-rounds-save');
                    if (!row.isConnected || !save || !save.form) { return; }
                    save.form.vainqueur.value = '';
                    save.form.requestSubmit ? save.form.requestSubmit(save) : save.click();
                }, AUTO_DELAY);
            }
        }
        function onRoundsInput(e) {
            var row = e.target.closest && e.target.closest('.js-rounds');
            // Case retirée de la page (carte remplacée après l'enregistrement) : on ignore son
            // dernier « change », sinon le brouillon effacé serait réécrit.
            if (!row || !row.isConnected) { return; }
            if (row.dataset.edit) { updateRounds(row, false); return; } // modification : on enregistre à la main
            roundDrafts.save(row);
            updateRounds(row, true);
            shareRounds(row);
        }

        // Chaque note est envoyée au serveur (0,6 s après la dernière frappe) : les autres postes
        // voient la manche 1 dès qu'elle est notée, sans attendre la fin du combat.
        function shareRounds(row) {
            clearTimeout(row._shareTimer);
            row._shareTimer = setTimeout(function () {
                row._shareTimer = null;
                if (!row.isConnected) { return; }
                var body = new FormData();
                body.append('_token', @js(csrf_token()));
                row.querySelectorAll('input, select').forEach(function (i) { body.append(i.name, i.value); });
                row._sharing = true;
                fetch(row.dataset.draftUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: body })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) {
                        var card = row.closest('.js-category-card');
                        // Seule notre écriture a changé la catégorie : pas besoin de recharger notre carte.
                        if (data && card && live.versions[card.dataset.category] === data.before) { live.versions[card.dataset.category] = data.version; }
                    })
                    .catch(function () {})
                    .then(function () { row._sharing = false; });
            }, 600);
        }
        document.addEventListener('input', onRoundsInput);
        document.addEventListener('change', onRoundsInput);

        // Clavier numérique de la tablette : la case touchée remonte au-dessus du clavier.
        function keepVisible(el) { if (el && el.scrollIntoView) { el.scrollIntoView({ block: 'center', behavior: 'smooth' }); } }
        document.addEventListener('focusin', function (e) {
            if (e.target.closest && e.target.closest('.js-rounds, .js-result-form')) { setTimeout(function () { keepVisible(e.target); }, 350); }
        });
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', function () {
                var el = document.activeElement;
                if (el && el.closest && el.closest('.js-rounds, .js-result-form')) { keepVisible(el); }
            });
        }
        roundDrafts.restore(); // notes tapées avant de quitter la page

        // ---------- Saisie à plusieurs postes : actualisation automatique ----------
        // Toutes les quelques secondes, la page demande l'empreinte de chaque catégorie ; une
        // catégorie modifiée ailleurs est rechargée seule. Les scores et notes tapés mais pas
        // enregistrés sont remis après (brouillons). Une carte où l'on est en train de saisir
        // (case active, enregistrement automatique en attente, « Autre victoire » choisie)
        // attend que la saisie soit finie.
        var live = { versions: @json(\App\Services\Competition\LiveState::versions($competition)), busy: false, notice: false };
        var LIVE_DELAY = 3000;
        function cardBusy(card) {
            if (card.contains(document.activeElement)) { return true; }
            if (card.querySelector('.js-edit-row:not(.d-none)')) { return true; } // modification d'un combat en cours
            if (document.querySelector('.swal2-container')) { return true; }
            var waiting = Array.prototype.some.call(card.querySelectorAll('.js-rounds'), function (r) { return r._autoSave && r.textContent.indexOf(@js(__('messages.competitions.rounds_autosave'))) !== -1; });
            var decided = Array.prototype.some.call(card.querySelectorAll('.js-decision'), function (d) { return d.value && d.value !== 'points'; });
            var sending = card.querySelector('.js-result-form button:disabled');
            var sharing = Array.prototype.some.call(card.querySelectorAll('.js-rounds'), function (r) { return r._shareTimer || r._sharing; });
            return waiting || decided || sharing || !!sending;
        }
        function refreshCard(id) {
            return fetch(@js(route('admin.competitions.draw.card', [$competition, '__ID__'])).replace('__ID__', id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    var old = document.getElementById('categorie-' + id);
                    if (!data || !old || cardBusy(old)) { return; } // saisie commencée entre-temps : au prochain tour
                    var openRounds = Array.prototype.map.call(old.querySelectorAll('.js-rounds:not(.d-none)'), function (r) { return r.id; });
                    var holder = document.createElement('div');
                    holder.innerHTML = data.card.trim();
                    var fresh = holder.firstElementChild;
                    openRounds.forEach(function (rid) { var r = fresh.querySelector('#' + rid); if (r) { r.classList.remove('d-none'); } });
                    // Combat enregistré sur l'autre poste : son brouillon ici n'a plus lieu d'être.
                    old.querySelectorAll('.js-score').forEach(function (i) {
                        if (!fresh.querySelector('.js-score[data-combat="' + i.dataset.combat + '"]')) { drafts.remove(i.dataset.combat); roundDrafts.remove(i.dataset.combat); }
                    });
                    old.replaceWith(fresh);
                    document.getElementById('medals').innerHTML = data.medals;
                    live.versions[id] = data.version;
                    document.dispatchEvent(new CustomEvent('tirage:card-updated', { detail: { category: id } }));
                    fresh.classList.add('live-updated');
                    setTimeout(function () { fresh.classList.remove('live-updated'); }, 2500);
                });
        }
        function showNotice() {
            if (live.notice) { return; }
            live.notice = true;
            var bar = document.getElementById('liveNotice');
            if (bar) { bar.classList.remove('d-none'); }
        }
        function poll() {
            if (live.busy || document.hidden) { return; }
            live.busy = true;
            fetch(@js(route('admin.competitions.draw.state', $competition)), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data) { return; }
                    var jobs = [];
                    Object.keys(data.versions).forEach(function (id) {
                        if (live.versions[id] === data.versions[id]) { return; }
                        var card = document.getElementById('categorie-' + id);
                        if (!card) { showNotice(); return; } // nouvelle catégorie : page à recharger
                        if (!cardBusy(card)) { jobs.push(refreshCard(id)); }
                    });
                    Object.keys(live.versions).forEach(function (id) { if (!(id in data.versions)) { showNotice(); } });
                    return Promise.all(jobs);
                })
                .catch(function () {})
                .then(function () { live.busy = false; });
        }
        setInterval(poll, LIVE_DELAY);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });

        document.addEventListener('keydown', function (event) {
            // Entrée dans une note de manche : case suivante (pas d'envoi).
            if (event.key === 'Enter' && event.target.closest && event.target.closest('.js-rounds')) {
                event.preventDefault();
                var inputs = Array.prototype.slice.call(event.target.closest('.js-rounds').querySelectorAll('input'));
                var next = inputs[inputs.indexOf(event.target) + 1];
                if (next) { next.focus(); } else { event.target.closest('.js-rounds').querySelector('.js-rounds-save').focus(); }
                return;
            }
            if (event.key !== 'Enter' || !event.target.classList || !event.target.classList.contains('js-score')) { return; }
            event.preventDefault();
            event.target.form.vainqueur.value = '';
            send(event.target.form);
        });
    })();
</script>

@include('admin.competitions.tabs._chrono_panel')
