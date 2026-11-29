{{-- Résultats d'une catégorie : un vainqueur par combat, qui passe au combat suivant ; podium à la fin. --}}
@php
    $profile = $competition->profile();
    $fights = $category->combats->where('exempt', false)->sortBy('numero');
    $thirdFight = $category->combats->first(fn ($c) => $c->troisieme_place);
    $nextOf = fn ($f) => $f->troisieme_place ? null : $category->combats->first(fn ($c) => !$c->troisieme_place && $c->round === $f->round + 1 && $c->position === intdiv($f->position, 2));
    // Combat d'où vient un combattant encore inconnu ; pour la 3e place, le perdant d'une demi-finale.
    $feeder = fn ($f, $side) => $category->combats->first(fn ($c) => !$c->troisieme_place && $c->round === $f->round - 1 && $c->position === ($f->troisieme_place ? $side : $f->position * 2 + $side));
    // Un résultat s'annule tant que les combats où il envoie ses athlètes ne sont pas joués.
    $canClear = fn ($f) => !$nextOf($f)?->vainqueur_athlete_id && !($thirdFight && !$f->troisieme_place && $thirdFight->round === $f->round + 1 && $thirdFight->vainqueur_athlete_id);
@endphp

@if($podium['complete'])
    <div class="d-flex flex-wrap gap-2 mt-3">
        <span class="badge text-bg-warning fs-6">🥇 {{ $podium['gold']?->fullName() }}</span>
        @if($podium['silver'])<span class="badge text-bg-secondary fs-6">🥈 {{ $podium['silver']->fullName() }}</span>@endif
        @foreach($podium['bronze'] as $b)<span class="badge fs-6" style="background: #b4774a;">🥉 {{ $b->fullName() }}</span>@endforeach
    </div>
@endif

@if(!$category->tirage_valide)
    <div class="small text-muted mt-3"><i class="fas fa-lock me-1"></i> {{ __('messages.competitions.results_locked_hint') }}</div>
@else
    <h6 class="mt-4 mb-1 fw-semibold">{{ __('messages.competitions.results') }}</h6>
    {{-- Aide repliée : elle prenait beaucoup de place, répétée sous chaque catégorie. --}}
    <details class="small text-muted mb-2">
        <summary class="text-primary" style="cursor: pointer;">ⓘ {{ __('messages.competitions.results_how') }}</summary>
        {{ __('messages.competitions.results_help', ['order' => $profile['corners'][1]['short'] . '-' . $profile['corners'][2]['short'], 'example' => $profile['score_example']]) }} {{ __('messages.competitions.results_enter_tip') }}
        @if($toWin = $profile['rounds_to_win'] ?? null)
            <strong>{{ __('messages.competitions.results_rounds_tip', ['rounds' => $toWin, 'examples' => collect(range(0, $toWin - 1))->map(fn ($l) => $toWin . '-' . $l)->implode(', ')]) }}</strong>
        @endif
    </details>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 results-table">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;">{{ __('messages.competitions.fight_no') }}</th>
                    <th style="width: 130px;">{{ __('messages.competitions.round') }}</th>
                    <th style="color: {{ $profile['corners'][1]['color'] }};">{{ $profile['corners'][1]['name'] }}</th>
                    <th style="color: {{ $profile['corners'][2]['color'] }};">{{ $profile['corners'][2]['name'] }}</th>
                    <th style="width: 360px;">{{ __('messages.competitions.winner_to_fill') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fights as $f)
                    @php
                        $won = fn ($id) => $f->vainqueur_athlete_id && $f->vainqueur_athlete_id === $id;
                        $lost = fn ($id) => $f->vainqueur_athlete_id && $id && $f->vainqueur_athlete_id !== $id;
                    @endphp
                    <tr class="fight-row {{ $f->isReady() ? 'table-warning' : '' }}">
                        <td class="fw-bold fight-no">{{ $f->numero }}</td>
                        <td class="small fight-stage">{{ $f->tour }}</td>
                        @foreach([[$f->athlete1, 0], [$f->athlete2, 1]] as [$athlete, $side])
                            <td style="--corner: {{ $profile['corners'][$side + 1]['color'] }};" class="fight-athlete {{ $athlete && $won($athlete->id) ? 'fw-bold text-success' : '' }} {{ $athlete && $lost($athlete->id) ? 'text-muted text-decoration-line-through' : '' }}">
                                @if($athlete)
                                    {{ $athlete->fullName() }} @if($athlete->club)<small class="text-muted">· {{ $athlete->club }}</small>@endif
                                @else
                                    <span class="text-muted fst-italic small">
                                        @if($f->troisieme_place){{ __('messages.competitions.loser_of', ['numero' => $feeder($f, $side)?->numero]) }}@else{{ __('messages.competitions.waiting') }} (n° {{ $feeder($f, $side)?->numero }})@endif
                                    </span>
                                @endif
                            </td>
                        @endforeach
                        <td class="fight-result">
                            @if($f->vainqueur_athlete_id)
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge" style="background: {{ $profile['corners'][$f->vainqueur_athlete_id === $f->athlete1_id ? 1 : 2]['color'] }};"><i class="fas fa-trophy me-1"></i>{{ $f->vainqueurAthlete?->fullName() }}</span>
                                    @if($f->resultText($profile))<span class="small" title="{{ $f->resultText($profile, true) }}">{{ $f->resultText($profile) }}</span>@endif
                                    @if(!$f->exempt && $f->athlete1_id && $f->athlete2_id)
                                        <button type="button" class="btn btn-sm btn-link text-primary p-0 ms-auto js-edit-toggle" data-combat="{{ $f->id }}" title="{{ __('messages.competitions.edit_result_help') }}"><i class="fas fa-pen"></i></button>
                                    @endif
                                    @if($canClear($f))
                                        <form method="POST" action="{{ route('admin.competitions.fights.clear', [$competition, $f]) }}" class="js-result-form" data-no-spinner="1" data-confirm="{{ __('messages.competitions.cancel_result_confirm') }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-link text-muted p-0" title="{{ __('messages.competitions.cancel_result') }}"><i class="fas fa-rotate-left"></i></button>
                                        </form>
                                    @endif
                                </div>
                            @elseif($f->isReady())
                                {{-- Enregistré sans recharger la page (script de l'onglet Tirage). Score + Entrée :
                                     le vainqueur est déduit du score chiffré. --}}
                                <form method="POST" action="{{ route('admin.competitions.fights.result', [$competition, $f]) }}" class="d-flex flex-wrap gap-1 js-result-form" id="resultat-{{ $f->id }}" data-no-spinner="1">
                                    @csrf
                                    <input type="hidden" name="vainqueur">
                                    {{-- ⏱ : charge ce combat dans le chrono flottant (noms + durée de manche de la catégorie). --}}
                                    <button type="button" class="btn btn-sm btn-dark js-chrono-load" title="{{ __('messages.competitions.chrono_load') }}"
                                        data-combat="{{ $f->id }}" data-one="{{ $f->athlete1->fullName() }}" data-two="{{ $f->athlete2->fullName() }}" data-round="{{ $category->roundSeconds() }}">⏱</button>
                                    <input name="score" data-combat="{{ $f->id }}" class="form-control form-control-sm js-score" style="max-width: 90px;" placeholder="{{ $profile['corners'][1]['short'] }}-{{ $profile['corners'][2]['short'] }}" maxlength="40" autocomplete="off">
                                    @foreach([1, 2] as $corner)
                                        <button class="btn btn-sm text-white text-nowrap" style="background: {{ $profile['corners'][$corner]['color'] }};" onclick="this.form.vainqueur.value = '{{ $corner }}'">{{ __('messages.competitions.corner_wins', ['corner' => $profile['corners'][$corner]['short']]) }}</button>
                                    @endforeach
                                    {{-- Second choix : notes par manche (grille sous le combat), et autre mode de victoire. --}}
                                    @if($profile['rounds_to_win'] ?? null)
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap js-rounds-toggle" data-combat="{{ $f->id }}">{{ $f->manches_saisie ? '▾' : '▸' }} {{ __('messages.competitions.rounds_notes') }}</button>
                                    @endif
                                    <select name="decision" class="form-select form-select-sm js-decision text-muted" style="width: auto; max-width: 150px;" title="{{ __('messages.competitions.decision_help') }}">
                                        @foreach($profile['decisions'] as $key => $d)<option value="{{ $key }}" title="{{ $d['label'] }}">{{ $key === 'points' ? __('messages.competitions.decision_other') . '…' : ($d['short'] ? $d['short'] . ' — ' : '') . $d['label'] }}</option>@endforeach
                                    </select>
                                </form>
                            @else
                                <span class="text-muted small">{{ __('messages.competitions.waiting') }}</span>
                            @endif
                        </td>
                    </tr>
                    @if($f->isReady() && !$f->vainqueur_athlete_id && ($toWin = $profile['rounds_to_win'] ?? null))
                        @include('admin.competitions.tabs._rounds_grid', ['formId' => 'resultat-' . $f->id, 'rowId' => 'manches-' . $f->id, 'values' => $f->manches_saisie ?? [], 'open' => (bool) $f->manches_saisie])
                    @endif
                    @if($f->vainqueur_athlete_id && !$f->exempt && $f->athlete1_id && $f->athlete2_id)
                        {{-- Modifier un combat joué (score, mode de victoire, notes par manche), même ancien :
                             le vainqueur ne change que si les combats suivants ne sont pas joués. --}}
                        @php
                            $winCorner = $f->vainqueur_athlete_id === $f->athlete1_id ? 1 : 2;
                            $editRounds = collect($f->manches ?? [])->mapWithKeys(fn ($m, $i) => [$i + 1 => [
                                1 => $m[0] ?? null, 2 => $m[1] ?? null,
                                'gagnant' => (!empty($m[3]) || ($m[0] ?? null) === ($m[1] ?? null)) ? ($m[2] ?? null) : null,
                                'decision' => $m[3] ?? 'points',
                            ]])->all();
                        @endphp
                        <tr class="d-none js-edit-row" id="modifier-{{ $f->id }}">
                            <td colspan="5" class="bg-light border-start border-4 border-primary">
                                <form method="POST" action="{{ route('admin.competitions.fights.result', [$competition, $f]) }}" class="d-flex flex-wrap align-items-center gap-1 js-result-form" id="modifier-form-{{ $f->id }}" data-no-spinner="1">
                                    @csrf
                                    <input type="hidden" name="vainqueur" value="{{ $winCorner }}">
                                    <span class="small fw-semibold me-1"><i class="fas fa-pen me-1"></i>{{ __('messages.competitions.edit_result', ['numero' => $f->numero]) }}</span>
                                    <input name="score" value="{{ $f->score }}" class="form-control form-control-sm" style="max-width: 90px;" placeholder="{{ $profile['corners'][1]['short'] }}-{{ $profile['corners'][2]['short'] }}" maxlength="40" autocomplete="off">
                                    <select name="decision" class="form-select form-select-sm" style="width: auto; max-width: 170px;">
                                        @foreach($profile['decisions'] as $key => $d)<option value="{{ $key }}" @selected(($f->decision ?? 'points') === $key)>{{ $key === 'points' ? $d['label'] : ($d['short'] ? $d['short'] . ' — ' : '') . $d['label'] }}</option>@endforeach
                                    </select>
                                    @foreach([1, 2] as $corner)
                                        @if($canClear($f) || $corner === $winCorner)
                                            <button class="btn btn-sm text-white text-nowrap" style="background: {{ $profile['corners'][$corner]['color'] }};" onclick="this.form.vainqueur.value = '{{ $corner }}'">{{ __('messages.competitions.corner_wins', ['corner' => $profile['corners'][$corner]['short']]) }}</button>
                                        @endif
                                    @endforeach
                                    @if(!$canClear($f))<span class="small text-muted">{{ __('messages.competitions.edit_winner_locked') }}</span>@endif
                                    @if($profile['rounds_to_win'] ?? null)
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap js-rounds-toggle" data-target="modifier-manches-{{ $f->id }}">{{ $editRounds ? '▾' : '▸' }} {{ __('messages.competitions.rounds_notes') }}</button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-light ms-auto js-edit-toggle" data-combat="{{ $f->id }}">{{ __('messages.cancel') }}</button>
                                </form>
                            </td>
                        </tr>
                        @if($toWin = $profile['rounds_to_win'] ?? null)
                            @include('admin.competitions.tabs._rounds_grid', ['formId' => 'modifier-form-' . $f->id, 'rowId' => 'modifier-manches-' . $f->id, 'values' => $editRounds, 'open' => false, 'edit' => true])
                        @endif
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
@endif
