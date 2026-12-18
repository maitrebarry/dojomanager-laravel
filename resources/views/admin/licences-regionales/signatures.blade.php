@extends('layouts.admin')

@section('actions')
    @if(auth()->user()->hasPermission('COTISATION_MANAGE'))
        <a href="{{ route('admin.licences-regionales.index') }}" class="btn btn-light shadow-sm"><i class="fas fa-arrow-left me-1"></i> {{ __('messages.licences_regionales.menu') }}</a>
    @endif
@endsection

@section('content')
{{-- Signatures de la licence régionale : président et DTN (téléversées ou dessinées), cachet (téléversé). --}}
<p class="text-muted small">{{ __('messages.licence_signatures.help') }}</p>

@if($ligues->count() > 1)
    <form method="GET" class="mb-3">
        <select name="ligue" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
            <option value="">{{ __('messages.bureau_ligue.choose_ligue') }}</option>
            @foreach($ligues as $l)<option value="{{ $l->id }}" @selected($ligue?->id === $l->id)>{{ $l->nom }}</option>@endforeach
        </select>
    </form>
@endif

@if(!$ligue)
    <div class="alert alert-light border">{{ __('messages.bureau_ligue.choose_ligue') }}</div>
@else
    <div class="row g-3">
        @foreach(['president' => 'fa-signature', 'cachet' => 'fa-stamp', 'dtn' => 'fa-pen-nib'] as $type => $icon)
            @php
                $holder = $type === 'president' ? $president : ($type === 'dtn' ? $dtn : null);
            @endphp
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">
                        <i class="fas {{ $icon }} me-1"></i> {{ __('messages.licence_signatures.type_' . $type) }}
                        @if($holder)<div class="small text-muted fw-normal">{{ $holder }}</div>@endif
                    </div>
                    <div class="card-body">
                        <div class="border rounded d-flex align-items-center justify-content-center mb-2" style="height: 130px; background: #fbfaf2;">
                            @if($images[$type])
                                <img src="{{ $images[$type] }}" alt="" style="max-height: 120px; max-width: 100%; object-fit: contain; {{ $type === 'cachet' ? 'mix-blend-mode: multiply;' : '' }}">
                            @else
                                <span class="text-muted small"><i class="fas fa-triangle-exclamation me-1 text-warning"></i>{{ __('messages.licence_signatures.none') }}</span>
                            @endif
                        </div>
                        <small class="text-muted d-block mb-2">{{ __('messages.licence_signatures.help_' . $type) }}</small>

                        @if($type === 'president' && !$canSignPresident)
                            <div class="alert alert-light border small mb-0"><i class="fas fa-lock me-1"></i>{{ __('messages.licence_signatures.president_only') }}
                                @unless($president)<div class="mt-1">{{ __('messages.licence_signatures.president_none') }} <a href="{{ route('admin.bureau-ligue.index') }}">{{ __('messages.bureau_ligue.menu') }}</a></div>@endunless
                            </div>
                        @elseif($canEdit)
                            <form method="POST" action="{{ route('admin.licences-regionales.signatures.store') }}" enctype="multipart/form-data" class="vstack gap-2 js-sign-form">
                                @csrf
                                <input type="hidden" name="ligue" value="{{ $ligue->id }}">
                                <input type="hidden" name="type" value="{{ $type }}">
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="form-control form-control-sm">
                                @if(in_array($type, \App\Http\Controllers\Admin\LigueSignatureController::DRAWABLE, true))
                                    <div class="text-center small text-muted">{{ __('messages.licence_signatures.or_draw') }}</div>
                                    <input type="hidden" name="drawing">
                                    <canvas class="border rounded bg-white js-sign-pad" width="600" height="220" style="width: 100%; height: 110px; touch-action: none; cursor: crosshair;"></canvas>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-sign-clear"><i class="fas fa-eraser me-1"></i> {{ __('messages.licence_signatures.clear') }}</button>
                                @endif
                                <button class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i> {{ __('messages.save') }}</button>
                            </form>
                            @if($images[$type])
                                <form method="POST" action="{{ route('admin.licences-regionales.signatures.destroy', $type) }}" class="mt-2" onsubmit="return dojoConfirmDelete(this, @js(__('messages.licence_signatures.remove_confirm')))">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="ligue" value="{{ $ligue->id }}">
                                    <button class="btn btn-sm btn-link text-danger p-0"><i class="fas fa-trash me-1"></i>{{ __('messages.licence_signatures.remove') }}</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif

<script>
document.querySelectorAll('.js-sign-pad').forEach(function (canvas) {
    var ctx = canvas.getContext('2d');
    var form = canvas.closest('form');
    var drawn = false, drawing = false;
    ctx.lineWidth = 4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0b2a6b';

    function pos(e) {
        var r = canvas.getBoundingClientRect();
        return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height];
    }
    canvas.addEventListener('pointerdown', function (e) {
        drawing = true; drawn = true; canvas.setPointerCapture(e.pointerId);
        var p = pos(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]);
    });
    canvas.addEventListener('pointermove', function (e) {
        if (!drawing) return;
        var p = pos(e); ctx.lineTo(p[0], p[1]); ctx.stroke();
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
        canvas.addEventListener(ev, function () { drawing = false; });
    });
    form.querySelector('.js-sign-clear').addEventListener('click', function () {
        ctx.clearRect(0, 0, canvas.width, canvas.height); drawn = false;
    });
    form.addEventListener('submit', function () {
        // Fond transparent : la signature se pose sur la carte sans cadre blanc.
        form.querySelector('input[name="drawing"]').value = drawn ? canvas.toDataURL('image/png') : '';
    });
});
</script>
@endsection
