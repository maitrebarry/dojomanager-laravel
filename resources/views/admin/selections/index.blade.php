@extends('layouts.admin')

@section('content')
@php
    $L = 'messages.selections.';
    $badge = ['brouillon' => 'secondary', 'envoyee' => 'warning text-dark', 'inscrite' => 'success'];
@endphp

<p class="text-muted small">{{ $canCreate ? __($L . 'subtitle') : __($L . 'subtitle_federation') }}</p>

<div class="row g-3">
    @if($canCreate)
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold"><i class="fas fa-plus-circle text-primary me-1"></i> {{ __($L . 'new') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.selections.store') }}" id="newSelection">
                        @csrf
                        @if($ligues->isNotEmpty())
                            <div class="mb-2">
                                <label class="form-label small mb-1">{{ __($L . 'ligue') }}</label>
                                <select name="ligue_id" class="form-select form-select-sm" required>
                                    @foreach($ligues as $l)<option value="{{ $l->id }}">{{ $l->nom }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                        <div class="mb-2">
                            <label class="form-label small mb-1">{{ __($L . 'titre') }} *</label>
                            <input type="text" name="titre" value="{{ old('titre') }}" class="form-control form-control-sm @error('titre') is-invalid @enderror" placeholder="{{ __($L . 'titre_placeholder') }}" required maxlength="180">
                            @error('titre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        @if($nationales->isNotEmpty())
                            <div class="mb-2">
                                <label class="form-label small mb-1">{{ __($L . 'national') }}</label>
                                <select name="competition_id" class="form-select form-select-sm" id="newNational">
                                    <option value="">{{ __($L . 'national_none') }}</option>
                                    @foreach($nationales as $c)
                                        <option value="{{ $c->id }}" data-nom="{{ $c->nom }}" data-date="{{ $c->date_competition?->toDateString() }}" data-fin="{{ $c->date_fin?->toDateString() }}" data-lieu="{{ $c->lieu }}">{{ $c->nom }}{{ $c->datesLabel() ? ' — ' . $c->datesLabel() : '' }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">{{ __($L . 'national_help') }}</div>
                            </div>
                        @endif
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small mb-1">{{ __($L . 'date_debut') }}</label>
                                <input type="date" name="date_competition" value="{{ old('date_competition') }}" class="form-control form-control-sm">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">{{ __($L . 'date_fin') }}</label>
                                <input type="date" name="date_fin" value="{{ old('date_fin') }}" class="form-control form-control-sm @error('date_fin') is-invalid @enderror">
                                @error('date_fin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1">{{ __($L . 'lieu') }}</label>
                                <input type="text" name="lieu" value="{{ old('lieu') }}" class="form-control form-control-sm" maxlength="180">
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm w-100"><i class="fas fa-check me-1"></i> {{ __($L . 'new') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="{{ $canCreate ? 'col-lg-8' : 'col-12' }}">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __($L . 'titre') }}</th>
                            @unless($canCreate && $ligues->isEmpty())<th>{{ __($L . 'ligue') }}</th>@endunless
                            <th>{{ __($L . 'date') }}</th>
                            <th class="text-center">{{ __($L . 'col_athletes') }}</th>
                            <th>{{ __($L . 'col_statut') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($selections as $s)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.selections.show', $s) }}" class="fw-semibold text-decoration-none">{{ $s->titre }}</a>
                                    @if($s->competition)<div class="small text-muted"><i class="fas fa-trophy me-1"></i>{{ $s->competition->nom }}</div>@endif
                                </td>
                                @unless($canCreate && $ligues->isEmpty())<td>{{ $s->ligue?->nom }}</td>@endunless
                                <td class="small">{{ $s->datesLabel() ?? '—' }}@if($s->lieu)<div class="text-muted">{{ $s->lieu }}</div>@endif</td>
                                <td class="text-center"><span class="fw-semibold">{{ $s->athletes_count }}</span> <span class="small text-muted">({{ $s->titulaires_count }} {{ mb_strtolower(__($L . 'col_titulaires')) }})</span>@if($s->delegues_count)<div class="small text-muted"><i class="fas fa-user-tie me-1"></i>{{ __($L . 'delegation') }} : {{ $s->delegues_count }}</div>@endif</td>
                                <td>
                                    <span class="badge bg-{{ $badge[$s->statut] ?? 'secondary' }}">{{ __($L . 'statut_' . $s->statut) }}</span>
                                    @if($s->statut === 'envoyee' && $s->envoyee_at)<div class="small text-muted">{{ __($L . 'sent_on', ['date' => $s->envoyee_at->format('d/m/Y')]) }}</div>@endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.selections.pdf', $s) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="{{ __($L . 'pdf') }}"><i class="fas fa-print"></i></a>
                                    <a href="{{ route('admin.selections.pdf', [$s, 'version' => 'federation']) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="{{ __($L . 'pdf_federation') }}"><i class="fas fa-file-pdf"></i></a>
                                    <a href="{{ route('admin.selections.show', $s) }}" class="btn btn-sm btn-outline-primary">{{ __($L . 'open') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4"><i class="fas fa-people-group fa-2x d-block mb-2 opacity-50"></i>{{ __($L . 'empty_list') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Compétition nationale choisie : sa date et son lieu complètent le formulaire.
    var sel = document.getElementById('newNational'), form = document.getElementById('newSelection');
    if (!sel || !form) return;
    sel.addEventListener('change', function () {
        var o = sel.selectedOptions[0];
        if (!o || !o.value) return;
        if (!form.titre.value) form.titre.value = o.dataset.nom;
        if (o.dataset.date) form.date_competition.value = o.dataset.date;
        form.date_fin.value = o.dataset.fin || '';
        if (o.dataset.lieu && !form.lieu.value) form.lieu.value = o.dataset.lieu;
    });
});
</script>
@endsection
