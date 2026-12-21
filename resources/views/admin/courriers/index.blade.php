@extends('layouts.admin')

@section('content')
@php $L = 'messages.courriers.'; @endphp

<p class="text-muted small">{{ __($L . 'subtitle') }}</p>

@if(session('courrierPdf'))
    <div class="alert alert-success d-flex flex-wrap align-items-center gap-2">
        <i class="fas fa-envelope-circle-check"></i> {{ __($L . 'pdf_ready') }}
        <a href="{{ session('courrierPdf') }}" target="_blank" class="btn btn-sm btn-success ms-auto" id="courrierPdfLink"><i class="fas fa-file-pdf me-1"></i> {{ __($L . 'open_pdf') }}</a>
    </div>
@endif

@if($canEdit)
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold"><i class="fas fa-plus-circle text-primary me-1"></i> {{ __($L . 'new') }} · <span class="text-muted fw-normal small">{{ __($L . 'choose') }}</span></div>
        <div class="card-body">
            <div class="row g-2">
                @foreach($modeles as $key => $m)
                    <div class="col-sm-6 col-lg">
                        <a href="{{ route('admin.courriers.create', ['modele' => $key]) }}" class="btn btn-outline-primary w-100 h-100 py-3 d-flex flex-column align-items-center gap-2">
                            <i class="fas {{ $m['icon'] }} fa-lg"></i><span class="small fw-semibold">{{ $m['label'] }}</span>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold"><i class="fas fa-envelope me-1"></i> {{ __($L . 'list') }} <span class="badge bg-secondary ms-1">{{ $courriers->count() }}</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>{{ __($L . 'numero') }}</th><th>{{ __($L . 'date') }}</th><th>{{ __($L . 'destinataire') }}</th><th>{{ __($L . 'objet') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($courriers as $c)
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $c->numero }}</td>
                        <td class="text-nowrap">{{ $c->date_courrier->format('d/m/Y') }}</td>
                        <td class="small">{{ \Illuminate\Support\Str::limit(str_replace("\n", ' · ', $c->destinataire), 80) }}</td>
                        <td>{{ $c->objet }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.courriers.pdf', $c) }}" target="_blank" class="btn btn-sm btn-outline-success" title="PDF"><i class="fas fa-file-pdf"></i></a>
                            @if($canEdit)
                                <a href="{{ route('admin.courriers.edit', $c) }}" class="btn btn-sm btn-outline-primary" title="{{ __($L . 'edit') }}"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="{{ route('admin.courriers.destroy', $c) }}" class="d-inline" onsubmit="return dojoConfirmDelete(this, @js(__($L . 'delete_confirm', ['numero' => $c->numero])))">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" title="{{ __('messages.delete') }}"><i class="fas fa-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ __($L . 'none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Lettre qui vient d'être enregistrée : ouverte d'office (sinon, le bouton reste là).
    var link = document.getElementById('courrierPdfLink');
    if (link) { window.open(link.href, '_blank'); }
});
</script>
@endsection
