@extends('layouts.admin')

@section('actions')
    <a href="{{ route('admin.pratiquants.index') }}" class="btn btn-outline-primary shadow-sm"><i class="fas fa-users me-1"></i> {{ __('messages.pratiquants.menu') }}</a>
@endsection

@section('content')
<p class="text-muted small">{{ __('messages.doublons.subtitle') }}</p>

@if($clusters->isEmpty())
    <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5"><i class="fas fa-circle-check text-success fa-2x mb-2 d-block"></i>{{ __('messages.doublons.none') }}</div></div>
@else
    <div class="alert alert-warning small"><i class="fas fa-clone me-1"></i> {{ __('messages.doublons.count', ['count' => $clusters->count(), 'fiches' => $clusters->flatten(1)->count()]) }} {{ __('messages.doublons.help') }}</div>

    @foreach($clusters as $index => $cluster)
        @php
            // Fiche proposée : celle qui a le plus d'informations et de paiements rattachés.
            $score = fn ($d) => collect(['sexe', 'date_naissance', 'date_lieu_naissance', 'adresse', 'telephone', 'photo', 'grade_id'])->filter(fn ($f) => filled($d->{$f}))->count()
                + 2 * ($licences->get($d->id)?->count() ?? 0) + ($counts[$d->id]->cotisations_count ?? 0) + ($counts[$d->id]->grade_historiques_count ?? 0)
                + ($d->salle?->isSansSalle() ? -5 : 0);
            $best = $cluster->sortByDesc($score)->first();
        @endphp
        <form method="POST" action="{{ route('admin.pratiquants.doublons.merge') }}" class="card border-0 shadow-sm mb-3"
              onsubmit="return dojoConfirmAction(this, @js(__('messages.doublons.confirm')))">
            @csrf
            <div class="card-header bg-white fw-semibold">
                {{ $cluster->first()->prenom }} {{ mb_strtoupper($cluster->first()->nom) }}
                <span class="badge text-bg-danger ms-1">{{ $cluster->count() }} {{ __('messages.doublons.fiches') }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;">{{ __('messages.doublons.keep') }}</th>
                            <th style="width: 48px;"></th>
                            <th>{{ __('messages.pratiquants.col_name') }}</th>
                            <th>{{ __('messages.pratiquants.col_salle') }}</th>
                            <th>{{ __('messages.doublons.birth') }}</th>
                            <th>{{ __('messages.pratiquants.col_grade') }}</th>
                            <th>{{ __('messages.pratiquants.col_phone') }}</th>
                            <th>{{ __('messages.doublons.linked') }}</th>
                            <th>{{ __('messages.doublons.created') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cluster as $d)
                            @php $years = $licences->get($d->id)?->pluck('annee')->sort()->implode(', '); @endphp
                            <tr>
                                <td>
                                    <input type="hidden" name="ids[]" value="{{ $d->id }}">
                                    <input type="radio" name="keep" value="{{ $d->id }}" class="form-check-input" id="keep{{ $d->id }}" @checked($d->id === $best->id) required>
                                </td>
                                <td>
                                    @if($d->photo_url)
                                        <img src="{{ $d->photo_url }}" alt="" class="rounded" style="width: 36px; height: 42px; object-fit: cover;">
                                    @else
                                        <span class="d-inline-flex align-items-center justify-content-center rounded bg-light text-muted" style="width: 36px; height: 42px;"><i class="fas fa-user"></i></span>
                                    @endif
                                </td>
                                <td><label for="keep{{ $d->id }}" class="fw-semibold mb-0">{{ $d->prenom }} {{ mb_strtoupper($d->nom) }}</label>
                                    <small class="text-muted d-block">{{ $d->nmle ?: '#' . $d->id }}@if($d->sexe) · {{ $d->sexe }}@endif</small></td>
                                <td>{{ $d->salle?->nom ?? '-' }}</td>
                                <td>{{ $d->date_naissance?->format('d/m/Y') ?? '-' }}</td>
                                <td class="small">{{ $d->grade?->nom_grade ?? '-' }}</td>
                                <td class="small">{{ $d->telephone ?: '-' }}</td>
                                <td class="small">
                                    @if($years)<span class="badge text-bg-success">{{ __('messages.doublons.licence_years', ['years' => $years]) }}</span>@endif
                                    @if($counts[$d->id]->cotisations_count ?? 0)<span class="badge text-bg-light border">{{ __('messages.doublons.cotisations', ['count' => $counts[$d->id]->cotisations_count]) }}</span>@endif
                                    @if($counts[$d->id]->grade_historiques_count ?? 0)<span class="badge text-bg-light border">{{ __('messages.doublons.grades', ['count' => $counts[$d->id]->grade_historiques_count]) }}</span>@endif
                                    @if(!$years && !($counts[$d->id]->cotisations_count ?? 0) && !($counts[$d->id]->grade_historiques_count ?? 0))<span class="text-muted">-</span>@endif
                                </td>
                                <td class="small text-muted">{{ $d->created_at?->format('d/m/Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if(Auth::user()->hasPermission('DISCIPLE_UPDATE'))
                <div class="card-footer bg-white d-flex flex-wrap align-items-center gap-2">
                    <small class="text-muted">{{ __('messages.doublons.merge_help') }}</small>
                    <button class="btn btn-sm btn-danger ms-auto"><i class="fas fa-code-merge me-1"></i> {{ __('messages.doublons.merge') }}</button>
                </div>
            @endif
        </form>
    @endforeach
@endif
@endsection
