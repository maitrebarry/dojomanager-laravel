{{-- Notes par manche d'un combat : cases rattachées au formulaire $formId (attribut form).
     Saisie d'un combat à jouer : notes partagées avec les autres postes (data-shared) et
     enregistrement automatique. Modification d'un combat joué ($edit) : ni l'un ni l'autre. --}}
@php $values = $values ?? []; $edit = $edit ?? false; @endphp
<tr class="{{ $open ? '' : 'd-none' }} js-rounds" id="{{ $rowId }}" data-to-win="{{ $toWin }}" data-combat="{{ $f->id }}"
    @if($edit) data-edit="1" @else data-shared="{{ $values ? 1 : 0 }}" data-draft-url="{{ route('admin.competitions.fights.rounds-draft', [$competition, $f]) }}" @endif>
    <td colspan="5" class="bg-light">
        <div class="d-flex flex-wrap align-items-center gap-3 small">
            @for($r = 1; $r <= $toWin * 2 - 1; $r++)
                <div class="d-flex align-items-center gap-1 js-round" data-round="{{ $r }}">
                    <span class="fw-semibold">{{ __('messages.competitions.round_n', ['n' => $r]) }}</span>
                    <input form="{{ $formId }}" name="manches[{{ $r }}][1]" value="{{ $values[$r][1] ?? '' }}" class="form-control form-control-sm text-center js-round-a" style="width: 54px; border-color: {{ $profile['corners'][1]['color'] }};" inputmode="numeric" placeholder="{{ $profile['corners'][1]['short'] }}">
                    <span>-</span>
                    <input form="{{ $formId }}" name="manches[{{ $r }}][2]" value="{{ $values[$r][2] ?? '' }}" class="form-control form-control-sm text-center js-round-b" style="width: 54px; border-color: {{ $profile['corners'][2]['color'] }};" inputmode="numeric" placeholder="{{ $profile['corners'][2]['short'] }}">
                    {{-- Manche gagnée autrement qu'aux points (PTG, GDP, SUP, PUN…) : vainqueur à désigner. --}}
                    <select form="{{ $formId }}" name="manches[{{ $r }}][decision]" class="form-select form-select-sm js-round-dec text-muted" style="width: auto; max-width: 110px;" title="{{ __('messages.competitions.round_decision') }}">
                        @foreach($profile['round_decisions'] as $key => $d)<option value="{{ $key }}" title="{{ $d['label'] }}" @selected(($values[$r]['decision'] ?? 'points') === $key)>{{ $key === 'points' ? __('messages.competitions.round_decision_points') : ($d['short'] ?: $d['label']) }}</option>@endforeach
                    </select>
                    <select form="{{ $formId }}" name="manches[{{ $r }}][gagnant]" class="form-select form-select-sm d-none js-round-tie" style="width: auto;" title="{{ __('messages.competitions.round_tie_pick') }}">
                        <option value="">{{ __('messages.competitions.round_tie_pick') }}</option>
                        <option value="1" @selected(($values[$r]['gagnant'] ?? '') == 1)>{{ $profile['corners'][1]['short'] }}</option>
                        <option value="2" @selected(($values[$r]['gagnant'] ?? '') == 2)>{{ $profile['corners'][2]['short'] }}</option>
                    </select>
                    <span class="js-round-winner fw-bold"></span>
                </div>
            @endfor
            <span class="fw-bold js-rounds-summary"></span>
            <button form="{{ $formId }}" class="btn btn-sm btn-primary ms-auto js-rounds-save" onclick="this.form.vainqueur.value = ''"><i class="fas fa-save me-1"></i> {{ __('messages.competitions.rounds_save') }}</button>
        </div>
        <div class="small text-muted mt-1">{{ __('messages.competitions.rounds_help') }}</div>
    </td>
</tr>
