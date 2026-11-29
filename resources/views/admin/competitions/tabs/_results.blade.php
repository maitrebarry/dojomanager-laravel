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
                                    @if($canClear($f))
                                        <form method="POST" action="{{ route('admin.competitions.fights.clear', [$competition, $f]) }}" class="ms-auto js-result-form" data-no-spinner="1" data-confirm="{{ __('messages.competitions.cancel_result_confirm') }}">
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
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap js-rounds-toggle" data-combat="{{ $f->id }}">▸ {{ __('messages.competitions.rounds_notes') }}</button>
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
                        {{-- Notes par manche : cases rattachées au formulaire du combat (attribut form). --}}
                        <tr class="d-none js-rounds" id="manches-{{ $f->id }}" data-to-win="{{ $toWin }}">
                            <td colspan="5" class="bg-light">
                                <div class="d-flex flex-wrap align-items-center gap-3 small">
                                    @for($r = 1; $r <= $toWin * 2 - 1; $r++)
                                        <div class="d-flex align-items-center gap-1 js-round" data-round="{{ $r }}">
                                            <span class="fw-semibold">{{ __('messages.competitions.round_n', ['n' => $r]) }}</span>
                                            <input form="resultat-{{ $f->id }}" name="manches[{{ $r }}][1]" class="form-control form-control-sm text-center js-round-a" style="width: 54px; border-color: {{ $profile['corners'][1]['color'] }};" inputmode="numeric" placeholder="{{ $profile['corners'][1]['short'] }}">
                                            <span>-</span>
                                            <input form="resultat-{{ $f->id }}" name="manches[{{ $r }}][2]" class="form-control form-control-sm text-center js-round-b" style="width: 54px; border-color: {{ $profile['corners'][2]['color'] }};" inputmode="numeric" placeholder="{{ $profile['corners'][2]['short'] }}">
                                            {{-- Manche gagnée autrement qu'aux points (PTG, GDP, SUP, PUN…) : vainqueur à désigner. --}}
                                            <select form="resultat-{{ $f->id }}" name="manches[{{ $r }}][decision]" class="form-select form-select-sm js-round-dec text-muted" style="width: auto; max-width: 110px;" title="{{ __('messages.competitions.round_decision') }}">
                                                @foreach($profile['round_decisions'] as $key => $d)<option value="{{ $key }}" title="{{ $d['label'] }}">{{ $key === 'points' ? __('messages.competitions.round_decision_points') : ($d['short'] ?: $d['label']) }}</option>@endforeach
                                            </select>
                                            <select form="resultat-{{ $f->id }}" name="manches[{{ $r }}][gagnant]" class="form-select form-select-sm d-none js-round-tie" style="width: auto;" title="{{ __('messages.competitions.round_tie_pick') }}">
                                                <option value="">{{ __('messages.competitions.round_tie_pick') }}</option>
                                                <option value="1">{{ $profile['corners'][1]['short'] }}</option>
                                                <option value="2">{{ $profile['corners'][2]['short'] }}</option>
                                            </select>
                                            <span class="js-round-winner fw-bold"></span>
                                        </div>
                                    @endfor
                                    <span class="fw-bold js-rounds-summary"></span>
                                    <button form="resultat-{{ $f->id }}" class="btn btn-sm btn-primary ms-auto js-rounds-save" onclick="this.form.vainqueur.value = ''"><i class="fas fa-save me-1"></i> {{ __('messages.competitions.rounds_save') }}</button>
                                </div>
                                <div class="small text-muted mt-1">{{ __('messages.competitions.rounds_help') }}</div>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
@endif
