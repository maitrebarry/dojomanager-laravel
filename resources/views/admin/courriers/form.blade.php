@extends('layouts.admin')

@section('actions')
    <a href="{{ route('admin.courriers.index') }}" class="btn btn-light shadow-sm"><i class="fas fa-arrow-left me-1"></i> {{ __('messages.courriers.menu') }}</a>
@endsection

@section('content')
@php
    $L = 'messages.courriers.';
    $c = $courrier;
    $val = fn ($field) => old($field, $c->{$field});
@endphp

<form method="POST" action="{{ $c->exists ? route('admin.courriers.update', $c) : route('admin.courriers.store') }}" class="card border-0 shadow-sm" id="courrierForm">
    @csrf
    @if($c->exists) @method('PUT') @endif
    <input type="hidden" name="modele" value="{{ $c->modele }}">
    <div class="card-header bg-white fw-semibold"><i class="fas fa-envelope-open-text text-primary me-1"></i> {{ $modeleLabel }}</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small mb-1">{{ __($L . 'numero') }}</label>
                <input type="text" value="{{ $nextNumero }}" class="form-control bg-light" readonly>
                @unless($c->exists)<div class="form-text">{{ __($L . 'numero_auto') }}</div>@endunless
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">{{ __($L . 'fait_a') }}</label>
                <input type="text" name="fait_a" value="{{ $val('fait_a') }}" maxlength="80" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">{{ __($L . 'date') }} *</label>
                <input type="date" name="date_courrier" value="{{ old('date_courrier', $c->date_courrier?->toDateString()) }}" class="form-control @error('date_courrier') is-invalid @enderror" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">{{ __($L . 'expediteur') }} *</label>
                <input type="text" name="expediteur" value="{{ $val('expediteur') }}" maxlength="255" class="form-control @error('expediteur') is-invalid @enderror" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">{{ __($L . 'destinataire') }} *</label>
                <textarea name="destinataire" rows="2" maxlength="500" class="form-control @error('destinataire') is-invalid @enderror" required>{{ $val('destinataire') }}</textarea>
                <div class="form-text">{{ __($L . 'destinataire_help') }}</div>
            </div>
            <div class="col-12">
                <label class="form-label small mb-1">{{ __($L . 'objet') }} *</label>
                <input type="text" name="objet" value="{{ $val('objet') }}" maxlength="255" class="form-control @error('objet') is-invalid @enderror" required>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">{{ __($L . 'references') }}</label>
                <textarea name="references" rows="2" maxlength="1000" class="form-control">{{ $val('references') }}</textarea>
                <div class="form-text">{{ __($L . 'references_help') }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">{{ __($L . 'pieces_jointes') }}</label>
                <textarea name="pieces_jointes" rows="2" maxlength="1000" class="form-control">{{ $val('pieces_jointes') }}</textarea>
                <div class="form-text">{{ __($L . 'pieces_jointes_help') }}</div>
            </div>
            <div class="col-12">
                <label class="form-label small mb-1">{{ __($L . 'corps') }} *</label>
                <textarea name="corps" rows="14" maxlength="20000" class="form-control @error('corps') is-invalid @enderror" id="courrierCorps" required style="font-family: Georgia, serif; line-height: 1.6;">{{ $val('corps') }}</textarea>
                <div class="form-text">{{ __($L . 'corps_help') }}</div>
                <div class="small text-warning-emphasis mt-1 d-none" id="bracketsLeft"><i class="fas fa-triangle-exclamation me-1"></i>{{ __($L . 'brackets_left') }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small mb-1">{{ __($L . 'ampliations') }}</label>
                <textarea name="ampliations" rows="3" maxlength="1000" class="form-control">{{ $val('ampliations') }}</textarea>
                <div class="form-text">{{ __($L . 'ampliations_help') }}</div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2">
        <a href="{{ route('admin.courriers.index') }}" class="btn btn-light">{{ __('messages.cancel') }}</a>
        <button type="submit" class="btn btn-primary"><i class="fas fa-file-pdf me-1"></i> {{ __($L . 'save') }}</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Rappel : des passages du modèle entre crochets [ … ] restent à compléter.
    var corps = document.getElementById('courrierCorps'), warn = document.getElementById('bracketsLeft');
    function check() { warn.classList.toggle('d-none', !/\[[^\]]*\]/.test(corps.value)); }
    corps.addEventListener('input', check);
    check();
});
</script>
@endsection
