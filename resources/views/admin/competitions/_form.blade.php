@csrf
@if(($mode ?? 'create') === 'edit')
    @method('PUT')
@endif

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.name') }} <span class="text-danger">*</span></label>
                <input type="text" name="nom" class="form-control" value="{{ old('nom', $competition->nom) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">{{ __('messages.competitions.date') }}</label>
                <input type="date" name="date_competition" class="form-control" value="{{ old('date_competition', optional($competition->date_competition)->format('Y-m-d')) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">{{ __('messages.competitions.date_fin') }}</label>
                <input type="date" name="date_fin" class="form-control @error('date_fin') is-invalid @enderror" value="{{ old('date_fin', optional($competition->date_fin)->format('Y-m-d')) }}">
                @error('date_fin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">{{ __('messages.competitions.date_fin_help') }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.place') }}</label>
                <input type="text" name="lieu" class="form-control" value="{{ old('lieu', $competition->lieu) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.bronze_rule') }}</label>
                <select name="bronze" class="form-select">
                    <option value="deux" @selected(old('bronze', $competition->bronze) === 'deux')>{{ __('messages.competitions.bronze_two') }}</option>
                    <option value="match" @selected(old('bronze', $competition->bronze) === 'match')>{{ __('messages.competitions.bronze_match') }}</option>
                </select>
                <small class="text-muted">{{ __('messages.competitions.bronze_rule_help') }}</small>
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.tolerance') }}</label>
                <div class="input-group">
                    <input type="number" name="tolerance_g" class="form-control" min="0" max="5000" step="1" value="{{ old('tolerance_g', $competition->tolerance_g ?? 500) }}">
                    <span class="input-group-text">g</span>
                </div>
                <small class="text-muted">{{ __('messages.competitions.tolerance_help') }}</small>
            </div>
            @php $chronoDefault = $competition->profile()['chrono']; @endphp
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.durations') }}</label>
                <div class="input-group">
                    <span class="input-group-text">{{ __('messages.competitions.round_time') }}</span>
                    <input type="text" name="manche" class="form-control" inputmode="numeric" value="{{ old('manche', \App\Support\Duration::format($competition->manche_s)) }}" placeholder="{{ \App\Support\Duration::format($chronoDefault['round']) }}">
                    <span class="input-group-text">{{ __('messages.competitions.rest_time') }}</span>
                    <input type="text" name="repos" class="form-control" inputmode="numeric" value="{{ old('repos', \App\Support\Duration::format($competition->repos_s)) }}" placeholder="{{ \App\Support\Duration::format($chronoDefault['rest']) }}">
                    <span class="input-group-text">×</span>
                    <input type="number" name="manches" class="form-control" min="1" max="10" style="max-width: 80px;" value="{{ old('manches', $competition->manches) }}" placeholder="{{ $chronoDefault['rounds'] }}">
                </div>
                <small class="text-muted">{{ __('messages.competitions.durations_help') }}</small>
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('messages.competitions.type') }}</label>
                <input type="text" name="type" class="form-control" value="{{ old('type', $competition->type) }}" placeholder="{{ __('messages.competitions.type_placeholder') }}">
            </div>
        </div>
        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
            <a href="{{ route('admin.competitions.index') }}" class="btn btn-light">{{ __('messages.cancel') }}</a>
        </div>
    </div>
</div>
