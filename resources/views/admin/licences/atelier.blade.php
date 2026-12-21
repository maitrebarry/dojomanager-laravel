@extends('layouts.admin')

@section('content')
{{-- Atelier des cartes de licence : modèle, disciples, puis génération du PDF avec progression
     (comme les cartes scolaires et les bulletins de KalanNet), téléchargement, impression, envoi. --}}
@php
    $L = 'messages.licence_atelier.';
    $modelInfo = fn ($m) => ['name' => __($L . 'model_' . $m), 'desc' => __($L . 'model_' . $m . '_desc')];
@endphp

<p class="text-muted small mb-3">{{ __($L . ($isSalle ? 'help_salle' : 'help_ligue')) }}</p>

{{-- 1. Modèle --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold"><span class="atelier-step">1</span> {{ __($L . 'step_model') }} <span class="text-muted fw-normal small ms-1">· {{ $meta['badge_type'] }}</span></div>
    <div class="card-body">
        <div class="row g-3">
            @foreach($modeles as $m)
                <div class="col-sm-6 col-xl-3">
                    <label class="model-option h-100 d-flex flex-column">
                        <img src="{{ asset('images/licences/modeles/' . $m . '.png') }}" alt="" class="model-thumb mb-2" loading="lazy">
                        <span class="d-flex align-items-center">
                            <input type="radio" name="modele" value="{{ $m }}" class="form-check-input me-2" @checked($modele === $m)>
                            <span class="fw-bold">{{ $modelInfo($m)['name'] }}</span>
                        </span>
                        <small class="text-muted mt-1 mb-2">{{ $modelInfo($m)['desc'] }}</small>
                        <span class="d-flex align-items-center mt-auto">
                            <span class="small fw-semibold text-success model-check"><i class="fas fa-circle-check me-1"></i>{{ __($L . 'chosen') }}</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto js-model-preview" data-model="{{ $m }}" data-name="{{ $modelInfo($m)['name'] }}">
                                <i class="fas fa-eye me-1"></i>{{ __($L . 'preview') }}
                            </button>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- 2. Disciples --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold d-flex flex-wrap align-items-center gap-2">
        <span><span class="atelier-step">2</span> {{ __($L . 'step_people') }}</span>
        <span class="badge bg-primary" id="selCount">0</span>
        <span class="ms-auto d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="selAll">{{ __($L . 'select_all') }}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="selNone">{{ __($L . 'select_none') }}</button>
        </span>
    </div>
    <div class="card-body">
        @unless($isSalle)
            <form method="GET" class="row g-2 mb-3" id="salleForm">
                <div class="col-md-5">
                    <select name="salle_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">{{ __($L . 'choose_salle') }}</option>
                        @foreach($salles as $s)
                            <option value="{{ $s->id }}" @selected($salleId === $s->id && !$fromSelection)>{{ $s->nom }}</option>
                        @endforeach
                    </select>
                </div>
                @if($fromSelection)
                    <div class="col-md-7 small text-muted d-flex align-items-center"><i class="fas fa-list-check me-1"></i>{{ __($L . 'from_selection') }}</div>
                @endif
            </form>
        @endunless

        @if($disciples->isEmpty() && $others->isEmpty())
            <div class="text-center text-muted py-4">
                <i class="fas fa-id-card fa-2x mb-2 opacity-50"></i>
                <div>{{ __($L . ($isSalle ? 'empty_salle' : 'empty_ligue')) }}</div>
            </div>
        @else
            <input type="search" class="form-control form-control-sm mb-2" id="peopleSearch" placeholder="{{ __($L . 'search') }}" style="max-width: 320px;">
            <div class="table-responsive" style="max-height: 420px;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light position-sticky top-0">
                        <tr>
                            <th style="width: 34px;"></th>
                            <th>{{ __('messages.full_name') }}</th>
                            <th>{{ __('messages.grade') }}</th>
                            <th>{{ __('messages.salle') }}</th>
                            @if($paid !== null)<th>{{ __($L . ($isSalle ? 'card_status' : 'licence_status')) }}</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($disciples as $d)
                            @php $ok = $paid === null || isset($paid[$d->id]); @endphp
                            <tr class="js-row {{ $ok ? '' : 'text-muted' }}" data-search="{{ mb_strtolower($d->prenom . ' ' . $d->nom . ' ' . $d->nmle) }}">
                                <td><input type="checkbox" class="form-check-input js-pick" data-kind="disciple" value="{{ $d->id }}" @checked($ok) @disabled(!$ok)></td>
                                <td class="fw-semibold">{{ $d->prenom }} {{ mb_strtoupper($d->nom) }} <span class="text-muted small fw-normal">{{ $d->nmle }}</span></td>
                                <td class="small">{{ $d->grade?->nom_grade ?? '—' }}</td>
                                <td class="small">{{ $d->salle?->nom ?? '—' }}</td>
                                @if($paid !== null)
                                    <td class="small">
                                        @if($ok)
                                            <span class="badge bg-success-subtle text-success-emphasis"><i class="fas fa-check me-1"></i>{{ __($L . 'paid') }}</span>
                                        @else
                                            <a href="{{ route($payRoute, ['ids' => $d->id]) }}" class="badge bg-warning text-dark text-decoration-none"><i class="fas fa-coins me-1"></i>{{ __($L . 'unpaid') }}</a>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        @foreach($others as $o)
                            @php $ok = ($o['paid'] ?? null) !== false; @endphp
                            <tr class="js-row {{ $ok ? '' : 'text-muted' }}" data-search="{{ mb_strtolower($o['name']) }}">
                                <td><input type="checkbox" class="form-check-input js-pick" data-kind="{{ $o['kind'] }}" value="{{ $o['id'] }}" @checked($ok) @disabled(!$ok)></td>
                                <td class="fw-semibold">{{ $o['name'] }}</td>
                                <td class="small" colspan="{{ $paid !== null && isset($o['paid']) ? 2 : ($paid !== null ? 3 : 2) }}"><span class="badge text-bg-dark">{{ __($L . 'black_belt') }}</span></td>
                                @if(isset($o['paid']))
                                    <td class="small">
                                        @if($o['paid'])
                                            <span class="badge bg-success-subtle text-success-emphasis"><i class="fas fa-check me-1"></i>{{ __($L . 'paid') }}</span>
                                        @else
                                            <a href="{{ route('admin.licences-regionales.index', ['cn_ids' => $o['id']]) }}" class="badge bg-warning text-dark text-decoration-none"><i class="fas fa-coins me-1"></i>{{ __($L . 'unpaid') }}</a>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($paid !== null && count($paid) < $disciples->count())
                <div class="small text-muted mt-2"><i class="fas fa-circle-info me-1"></i>{{ __($L . ($isSalle ? 'unpaid_help_salle' : 'unpaid_help')) }}</div>
            @endif
        @endif
    </div>
</div>

{{-- 3. Génération --}}
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <span class="fw-semibold"><span class="atelier-step">3</span> {{ __($L . 'step_generate') }}</span>
        <span class="small text-muted">{{ __($L . ($isSalle ? 'print_help_salle' : 'print_help_ligue')) }}</span>
        <button type="button" class="btn btn-success fw-semibold ms-auto" id="btnGenerate" disabled>
            <i class="fas fa-file-pdf me-1"></i> {{ __($L . 'generate') }} (<span id="genCount">0</span>)
        </button>
    </div>
</div>

{{-- Aperçu d'un modèle --}}
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">{{ __($L . 'preview') }} · <span id="previewName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0" style="height: 74vh;"><iframe id="previewFrame" title="" style="width: 100%; height: 100%; border: 0;"></iframe></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __($L . 'close') }}</button>
                <button type="button" class="btn btn-primary" id="previewChoose"><i class="fas fa-check me-1"></i>{{ __($L . 'choose_model') }}</button>
            </div>
        </div>
    </div>
</div>

{{-- Générateur (plein écran) --}}
<div class="gen" id="gen" aria-hidden="true">
    <header class="gen-head">
        <div class="gen-mark"><i class="fas fa-id-card"></i></div>
        <div><h1>{{ __($L . 'gen_title') }}</h1><p id="genSub"></p></div>
    </header>
    <div class="gen-progress">
        <svg class="gen-spinner" viewBox="0 0 140 140" aria-hidden="true">
            <circle class="arc arc-green" cx="70" cy="70" r="60" fill="none" stroke="#16a34a" stroke-width="12" stroke-dasharray="265 112" stroke-linecap="round"/>
            <circle class="arc arc-amber" cx="70" cy="70" r="46" fill="none" stroke="#f59e0b" stroke-width="12" stroke-dasharray="185 103" stroke-linecap="round"/>
            <circle class="arc arc-red" cx="70" cy="70" r="32" fill="none" stroke="#ef4444" stroke-width="12" stroke-dasharray="115 87" stroke-linecap="round"/>
            <circle cx="70" cy="70" r="18" fill="#0a3d20"/>
            <text x="70" y="75" text-anchor="middle" fill="#fff" font-size="12" font-weight="900" font-family="Arial Black, Arial, sans-serif">DM</text>
        </svg>
        <div class="gen-info">
            <div class="gen-label" id="genLabel"></div>
            <div class="gen-track"><div class="gen-fill" id="genFill"></div></div>
            <div class="gen-stats"><span id="genStats"></span><span id="genPct">0%</span></div>
        </div>
    </div>
    <div class="gen-main">
        <div class="gen-col gen-col-pending">
            <div class="gen-col-title">{{ __($L . 'gen_pending') }} <span class="gen-badge pending" id="genBadgePending">0</span></div>
            <div class="gen-scroll" id="genPending"></div>
        </div>
        <div class="gen-col gen-col-done">
            <div class="gen-col-title">{{ __($L . 'gen_done') }} <span class="gen-badge done" id="genBadgeDone">0</span></div>
            <div class="gen-scroll" id="genDone"><div class="gen-empty" id="genDoneEmpty">{{ __($L . 'gen_done_empty') }}</div></div>
        </div>
        <div class="gen-col gen-col-preview">
            <div class="gen-col-title">{{ __($L . 'gen_preview') }}</div>
            <div class="gen-preview">
                <div class="gen-placeholder" id="genPlaceholder"><i class="fas fa-file-pdf"></i><p>{{ __($L . 'gen_preview_hint') }}</p></div>
                <img id="genPreviewImg" alt="">
                <iframe id="genPreviewPdf" title=""></iframe>
            </div>
        </div>
    </div>
    <footer class="gen-foot">
        <div class="gen-status" id="genStatus"></div>
        <div class="gen-actions">
            <button type="button" class="gen-btn gen-btn-main" id="genDownload" disabled><i class="fas fa-download"></i> {{ __($L . 'download') }}</button>
            <button type="button" class="gen-btn gen-btn-print" id="genPrint" disabled><i class="fas fa-print"></i> {{ __($L . 'print') }}</button>
            <button type="button" class="gen-btn gen-btn-send" id="genSend" disabled><i class="fas fa-paper-plane"></i> {{ __($L . 'send') }}</button>
            <button type="button" class="gen-btn gen-btn-close" id="genClose"><i class="fas fa-xmark"></i> {{ __($L . 'close') }}</button>
        </div>
    </footer>
</div>
<iframe id="genSource" title="" aria-hidden="true" style="position: fixed; left: -12000px; top: 0; width: 1100px; height: 1400px; border: 0;"></iframe>
<iframe id="genPrintFrame" title="" aria-hidden="true" style="position: fixed; right: 0; bottom: 0; width: 0; height: 0; border: 0;"></iframe>

<style>
    .atelier-step { display: inline-flex; width: 22px; height: 22px; border-radius: 50%; background: var(--primary-color, #4060a0); color: #fff; font-size: 12px; align-items: center; justify-content: center; margin-right: 4px; }
    .model-option { border: 2px solid #e5e7eb; border-radius: 12px; padding: 10px; cursor: pointer; transition: border-color .15s, box-shadow .15s; background: #fff; }
    .model-option:hover { border-color: #cbd5e1; }
    .model-option:has(input:checked) { border-color: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, .15); }
    .model-thumb { width: 100%; aspect-ratio: 86 / 54; object-fit: contain; border-radius: 8px; background: #eef2f7; }
    .model-option .model-check { visibility: hidden; }
    .model-option:has(input:checked) .model-check { visibility: visible; }

    /* Générateur — même esprit que celui des bulletins de KalanNet. */
    .gen { --g: #16a34a; --a: #f59e0b; --r: #ef4444; --bg: #0b2416; --card: #112a1b; --bd: #1e4330; --tx: #e8f5ee; --mu: #7eaa8e;
        position: fixed; inset: 0; z-index: 2000; display: none; flex-direction: column; background: var(--bg); color: var(--tx); font-family: 'Segoe UI', Arial, sans-serif; }
    .gen.show { display: flex; }
    .gen-head { display: flex; align-items: center; gap: 14px; padding: 12px 20px; background: var(--card); border-bottom: 1px solid var(--bd); }
    .gen-mark { width: 40px; height: 40px; border-radius: 9px; background: linear-gradient(135deg, #0a3d20, #198754); display: flex; align-items: center; justify-content: center; color: #fff; font-size: 18px; }
    .gen-head h1 { font-size: 15px; font-weight: 700; color: #fff; margin: 0; }
    .gen-head p { font-size: 11px; color: var(--mu); margin: 1px 0 0; }
    .gen-progress { display: flex; align-items: center; gap: 20px; padding: 14px 20px; background: var(--card); border-bottom: 1px solid var(--bd); }
    .gen-spinner { width: 72px; height: 72px; flex: none; }
    @keyframes gen-cw { to { transform: rotate(360deg); } }
    @keyframes gen-ccw { to { transform: rotate(-360deg); } }
    .gen .arc { transform-origin: 70px 70px; }
    .gen .arc-green { animation: gen-cw 1.6s linear infinite; }
    .gen .arc-amber { animation: gen-ccw 1.1s linear infinite; }
    .gen .arc-red { animation: gen-cw .7s linear infinite; }
    .gen.done .arc { animation-play-state: paused; }
    .gen-info { flex: 1; min-width: 0; }
    .gen-label { font-size: 13px; font-weight: 600; color: #fff; margin-bottom: 7px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gen-track { height: 13px; background: rgba(255,255,255,.08); border-radius: 99px; overflow: hidden; }
    .gen-fill { height: 100%; width: 0; border-radius: 99px; background: linear-gradient(90deg, var(--g) 0%, var(--a) 55%, var(--r) 100%); transition: width .4s ease; position: relative; }
    .gen-fill::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, transparent, rgba(255,255,255,.22), transparent); background-size: 200% 100%; animation: gen-shimmer 1.6s infinite; }
    @keyframes gen-shimmer { 0% { background-position: -200% 0; } 100% { background-position: 200% 0; } }
    .gen-stats { margin-top: 5px; font-size: 11px; color: var(--mu); display: flex; justify-content: space-between; }
    .gen-main { display: flex; flex: 1; min-height: 0; overflow: hidden; }
    .gen-col { display: flex; flex-direction: column; overflow: hidden; }
    .gen-col + .gen-col { border-left: 1px solid var(--bd); }
    .gen-col-pending { width: 250px; } .gen-col-done { width: 270px; } .gen-col-preview { flex: 1; background: #111; }
    .gen-col-title { padding: 8px 14px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .9px; color: var(--mu); border-bottom: 1px solid var(--bd); display: flex; align-items: center; gap: 6px; }
    .gen-badge { margin-left: auto; border-radius: 99px; padding: 1px 8px; font-size: 10px; font-weight: 700; }
    .gen-badge.pending { background: rgba(245,158,11,.2); color: var(--a); }
    .gen-badge.done { background: rgba(22,163,74,.2); color: var(--g); }
    .gen-scroll { flex: 1; overflow-y: auto; padding: 4px 0; }
    .gen-item { display: flex; align-items: center; gap: 9px; padding: 7px 14px; border-bottom: 1px solid rgba(255,255,255,.03); }
    .gen-item.active { background: rgba(245,158,11,.08); }
    .gen-item .dot { width: 20px; height: 20px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; flex: none; background: rgba(255,255,255,.07); color: var(--mu); }
    .gen-item.active .dot { background: rgba(245,158,11,.18); color: var(--a); animation: gen-pulse .9s infinite; }
    .gen-item.ok .dot { background: rgba(22,163,74,.2); color: var(--g); }
    .gen-item.ko .dot { background: rgba(239,68,68,.15); color: var(--r); }
    @keyframes gen-pulse { 50% { opacity: .4; } }
    .gen-item .txt { min-width: 0; flex: 1; }
    .gen-item .txt b { display: block; font-size: 12px; font-weight: 600; }
    .gen-item .txt small { display: block; font-size: 10.5px; color: var(--mu); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gen-item button { flex: none; width: 28px; height: 28px; border-radius: 7px; border: 0; background: rgba(255,255,255,.06); color: var(--mu); cursor: pointer; }
    .gen-item button:hover { background: rgba(255,255,255,.12); color: #fff; }
    .gen-empty { padding: 28px 14px; text-align: center; font-size: 12px; color: var(--mu); line-height: 1.6; }
    .gen-empty.success { color: var(--g); font-weight: 600; }
    .gen-preview { flex: 1; position: relative; overflow: hidden; }
    .gen-placeholder { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; color: #555; text-align: center; padding: 20px; }
    .gen-placeholder i { font-size: 44px; opacity: .35; }
    .gen-placeholder p { font-size: 12px; max-width: 240px; }
    #genPreviewImg { position: absolute; inset: 12px; width: calc(100% - 24px); height: calc(100% - 24px); object-fit: contain; display: none; background: #fff; }
    #genPreviewPdf { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; display: none; }
    .gen-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 20px; background: var(--card); border-top: 1px solid var(--bd); flex-wrap: wrap; }
    .gen-status { font-size: 12px; color: var(--mu); }
    .gen-status.ok { color: var(--g); font-weight: 600; } .gen-status.ko { color: var(--a); }
    .gen-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .gen-btn { padding: 7px 16px; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer; border: 0; display: inline-flex; align-items: center; gap: 6px; }
    .gen-btn:disabled { opacity: .35; cursor: not-allowed; }
    .gen-btn-main { background: linear-gradient(135deg, #16a34a, #15803d); color: #fff; }
    .gen-btn-print { background: rgba(22,163,74,.12); color: #86efac; border: 1px solid rgba(22,163,74,.35); }
    .gen-btn-send { background: rgba(245,158,11,.12); color: #fbbf24; border: 1px solid rgba(245,158,11,.3); }
    .gen-btn-close { background: rgba(255,255,255,.07); color: var(--tx); border: 1px solid var(--bd); }
    @media (max-width: 768px) { .gen-col-pending, .gen-col-done { width: 50%; } .gen-col-preview { display: none; } }
</style>

<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var T = @json(__('messages.licence_atelier.js'));
    var SOURCE = @json(route('admin.licences.disciples'));
    var SHARE = @json(route('admin.licences.share'));
    var FILE = @json(\Illuminate\Support\Str::slug(($isSalle ? 'licences-salle' : 'licences') . '-' . now()->format('Y-m-d')));
    var $ = function (id) { return document.getElementById(id); };
    var picks = Array.prototype.slice.call(document.querySelectorAll('.js-pick'));
    var model = function () { var r = document.querySelector('input[name="modele"]:checked'); return r ? r.value : ''; };

    // ---- Sélection ----
    function chosen(kind) { return picks.filter(function (c) { return c.checked && !c.disabled && c.dataset.kind === kind; }).map(function (c) { return c.value; }); }
    function refresh() {
        var n = picks.filter(function (c) { return c.checked && !c.disabled; }).length;
        $('selCount').textContent = n; $('genCount').textContent = n; $('btnGenerate').disabled = n === 0;
    }
    picks.forEach(function (c) { c.addEventListener('change', refresh); });
    function visiblePicks() { return picks.filter(function (c) { return !c.disabled && c.closest('tr').style.display !== 'none'; }); }
    $('selAll').addEventListener('click', function () { visiblePicks().forEach(function (c) { c.checked = true; }); refresh(); });
    $('selNone').addEventListener('click', function () { picks.forEach(function (c) { c.checked = false; }); refresh(); });
    var search = $('peopleSearch');
    if (search) search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        document.querySelectorAll('.js-row').forEach(function (tr) { tr.style.display = !q || tr.dataset.search.indexOf(q) !== -1 ? '' : 'none'; });
    });
    refresh();

    function sourceUrl(extra) {
        var p = new URLSearchParams();
        var d = chosen('disciple'), u = chosen('user'), m = chosen('manuelle');
        if (d.length) p.set('ids', d.join(','));
        if (u.length) p.set('user_ids', u.join(','));
        if (m.length) p.set('manuelle_ids', m.join(','));
        p.set('modele', model()); p.set('embed', '1');
        Object.keys(extra || {}).forEach(function (k) { p.set(k, extra[k]); });
        return SOURCE + '?' + p.toString();
    }

    // ---- Aperçu d'un modèle (premier disciple coché ; le choix n'est pas enregistré) ----
    var previewModal = new bootstrap.Modal($('previewModal')), previewModel = null;
    document.querySelectorAll('.js-model-preview').forEach(function (b) {
        b.addEventListener('click', function (e) {
            e.preventDefault();
            var first = picks.find(function (c) { return c.checked && !c.disabled; });
            if (!first) { window.dojoToast && dojoToast('warning', T.pick_first); return; }
            previewModel = b.dataset.model;
            $('previewName').textContent = b.dataset.name;
            var p = new URLSearchParams({ modele: previewModel, embed: '1', apercu: '1' });
            p.set(first.dataset.kind === 'user' ? 'user_ids' : (first.dataset.kind === 'manuelle' ? 'manuelle_ids' : 'ids'), first.value);
            $('previewFrame').src = SOURCE + '?' + p.toString();
            previewModal.show();
        });
    });
    $('previewChoose').addEventListener('click', function () {
        var r = document.querySelector('input[name="modele"][value="' + previewModel + '"]'); if (r) r.checked = true;
        previewModal.hide();
    });

    // ---- Générateur ----
    var gen = $('gen'), pdfBlob = null, pdfUrl = null;
    function progress(done, total, label) {
        var pct = total ? Math.round(done / total * 100) : 0;
        $('genFill').style.width = pct + '%'; $('genPct').textContent = pct + '%';
        $('genStats').textContent = T.count.replace(':done', done).replace(':total', total);
        if (label) $('genLabel').textContent = label;
    }
    function status(text, cls) { var s = $('genStatus'); s.textContent = text; s.className = 'gen-status ' + (cls || ''); }
    function item(page, i) {
        var el = document.createElement('div'); el.className = 'gen-item'; el.id = 'gp-' + i;
        el.innerHTML = '<span class="dot">○</span><span class="txt"><b></b><small></small></span>';
        el.querySelector('b').textContent = page.title; el.querySelector('small').textContent = page.names;
        return el;
    }
    function showImage(src) { $('genPlaceholder').style.display = 'none'; $('genPreviewPdf').style.display = 'none'; var im = $('genPreviewImg'); im.src = src; im.style.display = 'block'; }
    function showPdf(url) { $('genPlaceholder').style.display = 'none'; $('genPreviewImg').style.display = 'none'; var f = $('genPreviewPdf'); f.src = url; f.style.display = 'block'; }
    // Une promesse qui échoue (timeout) si elle n'aboutit pas à temps : jamais de roue sans fin.
    function within(promise, ms) {
        return new Promise(function (resolve, reject) {
            var t = setTimeout(function () { reject(new Error('timeout')); }, ms);
            promise.then(function (v) { clearTimeout(t); resolve(v); }, function (e) { clearTimeout(t); reject(e); });
        });
    }
    function waitLoaded(frame) {
        return new Promise(function (resolve, reject) {
            frame.onload = function () {
                var w = frame.contentWindow, doc = frame.contentDocument;
                if (!w || !w.DojoCards) { reject(new Error('source')); return; }
                var imgs = Array.prototype.slice.call(doc.images).map(function (img) {
                    return img.complete ? Promise.resolve() : new Promise(function (r) { img.onload = img.onerror = r; });
                });
                Promise.all(imgs).then(function () { return doc.fonts ? doc.fonts.ready : null; }).then(function () { setTimeout(function () { resolve(w); }, 300); });
            };
            frame.onerror = function () { reject(new Error('source')); };
        });
    }
    function reset() {
        pdfBlob = null; if (pdfUrl) { URL.revokeObjectURL(pdfUrl); pdfUrl = null; }
        ['genDownload', 'genPrint', 'genSend'].forEach(function (id) { $(id).disabled = true; });
        $('genPending').innerHTML = ''; $('genDone').innerHTML = '<div class="gen-empty" id="genDoneEmpty">' + T.done_empty + '</div>';
        $('genBadgePending').textContent = '0'; $('genBadgeDone').textContent = '0';
        $('genPlaceholder').style.display = ''; $('genPreviewImg').style.display = 'none'; $('genPreviewPdf').style.display = 'none';
        gen.classList.remove('done'); progress(0, 0, T.loading); status(T.generating);
    }

    $('btnGenerate').addEventListener('click', function () {
        reset();
        var checkedModel = document.querySelector('input[name="modele"]:checked');
        var modelName = checkedModel ? checkedModel.closest('label').querySelector('.fw-bold').textContent : '';
        $('genSub').textContent = T.sub.replace(':count', $('genCount').textContent).replace(':model', modelName);
        gen.classList.add('show'); document.body.style.overflow = 'hidden';
        var frame = $('genSource');
        var loaded = within(waitLoaded(frame), 120000);
        frame.src = sourceUrl();
        loaded.then(function (w) { return run(w); }).catch(function (e) {
            var slow = e && e.message === 'timeout';
            frame.src = 'about:blank';
            gen.classList.add('done');
            progress(0, 0, slow ? T.error_timeout : T.error_source); status(slow ? T.error_timeout : T.error_source, 'ko');
            $('genPending').innerHTML = '<div class="gen-empty" style="color: var(--r)">' + (slow ? T.error_timeout_help : T.error_source_help) + '</div>';
        });
    });

    function run(w) {
        var pages = w.DojoCards.pages(), total = pages.length, done = 0, remaining = total;
        if (!total) { throw new Error('empty'); }
        pages.forEach(function (p, i) { $('genPending').appendChild(item(p, i)); });
        $('genBadgePending').textContent = remaining;
        progress(0, total, T.preparing.replace(':count', total));
        var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });

        return pages.reduce(function (chain, page, i) {
            return chain.then(function () {
                var row = $('gp-' + i); row.classList.add('active'); row.querySelector('.dot').textContent = '⟳';
                progress(done, total, T.capturing.replace(':page', page.title));
                return within(w.DojoCards.capture(i), 90000).then(function (shot) {
                    if (i > 0) doc.addPage();
                    doc.addImage(shot.img, 'JPEG', 8, 8, 194, 194 * shot.height / shot.width);
                    done++;
                    row.classList.remove('active'); row.classList.add('ok'); row.querySelector('.dot').textContent = '✓';
                    setTimeout(function () { row.remove(); remaining--; $('genBadgePending').textContent = remaining; if (!remaining) $('genPending').innerHTML = '<div class="gen-empty success">' + T.all_done + '</div>'; }, 450);
                    var empty = $('genDoneEmpty'); if (empty) empty.remove();
                    var ok = item(page, 'd' + i); ok.classList.add('ok'); ok.querySelector('.dot').textContent = '✓';
                    var eye = document.createElement('button'); eye.type = 'button'; eye.title = T.view; eye.innerHTML = '<i class="fas fa-eye"></i>';
                    eye.addEventListener('click', function () { showImage(shot.img); }); ok.appendChild(eye);
                    $('genDone').insertBefore(ok, $('genDone').firstChild); $('genBadgeDone').textContent = done;
                    showImage(shot.img);
                    progress(done, total);
                });
            });
        }, Promise.resolve()).then(function () {
            progress(done, total, T.finalizing);
            pdfBlob = doc.output('blob'); pdfUrl = URL.createObjectURL(pdfBlob);
            showPdf(pdfUrl);
            ['genDownload', 'genPrint', 'genSend'].forEach(function (id) { $(id).disabled = false; });
            gen.classList.add('done');
            progress(done, total, T.success.replace(':count', total));
            status(T.success_status, 'ok');
        });
    }

    $('genClose').addEventListener('click', function () { gen.classList.remove('show'); document.body.style.overflow = ''; $('genSource').src = 'about:blank'; });
    $('genDownload').addEventListener('click', function () {
        var a = document.createElement('a'); a.href = pdfUrl; a.download = FILE + '.pdf'; document.body.appendChild(a); a.click(); a.remove();
    });
    $('genPrint').addEventListener('click', function () {
        var f = $('genPrintFrame');
        f.onload = function () { try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { window.open(pdfUrl, '_blank'); } };
        f.src = pdfUrl;
    });

    // ---- Envoi à un tiers : partage natif (fichier joint) ou lien de téléchargement de 7 jours ----
    $('genSend').addEventListener('click', function () {
        var file = new File([pdfBlob], FILE + '.pdf', { type: 'application/pdf' });
        var canShare = navigator.canShare && navigator.canShare({ files: [file] });
        Swal.fire({
            title: T.send_title, text: T.send_text, icon: 'question',
            showDenyButton: !!canShare, showCancelButton: true,
            confirmButtonText: '<i class="fas fa-link me-1"></i>' + T.send_link,
            denyButtonText: '<i class="fas fa-share-nodes me-1"></i>' + T.send_native,
            cancelButtonText: T.cancel, denyButtonColor: '#16a34a', confirmButtonColor: '#2563eb',
        }).then(function (r) {
            if (r.isDenied) { navigator.share({ files: [file], title: T.send_subject, text: T.send_subject }).catch(function () {}); return; }
            if (!r.isConfirmed) return;
            Swal.fire({ title: T.uploading, allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
            var fd = new FormData(); fd.append('pdf', file);
            fetch(SHARE, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' } })
                .then(function (res) { if (!res.ok) throw new Error('upload'); return res.json(); })
                .then(function (data) {
                    var msg = T.send_subject + ' : ' + data.url;
                    Swal.fire({
                        title: T.link_ready, icon: 'success', width: 620,
                        html: '<p class="small text-muted">' + T.link_help.replace(':date', data.expires) + '</p>' +
                            '<input class="form-control form-control-sm mb-3" readonly id="shareLink">' +
                            '<div class="d-flex flex-wrap gap-2 justify-content-center">' +
                            '<button type="button" class="btn btn-sm btn-outline-secondary" id="shareCopy"><i class="fas fa-copy me-1"></i>' + T.copy + '</button>' +
                            '<a class="btn btn-sm btn-success" target="_blank" id="shareWa"><i class="fab fa-whatsapp me-1"></i>WhatsApp</a>' +
                            '<a class="btn btn-sm btn-primary" id="shareMail"><i class="fas fa-envelope me-1"></i>' + T.email + '</a></div>',
                        showConfirmButton: false, showCloseButton: true,
                        didOpen: function () {
                            var input = document.getElementById('shareLink'); input.value = data.url;
                            document.getElementById('shareWa').href = 'https://wa.me/?text=' + encodeURIComponent(msg);
                            document.getElementById('shareMail').href = 'mailto:?subject=' + encodeURIComponent(T.send_subject) + '&body=' + encodeURIComponent(msg);
                            document.getElementById('shareCopy').addEventListener('click', function () {
                                (navigator.clipboard ? navigator.clipboard.writeText(data.url) : Promise.reject()).catch(function () { input.select(); document.execCommand('copy'); });
                                this.innerHTML = '<i class="fas fa-check me-1"></i>' + T.copied;
                            });
                        },
                    });
                })
                .catch(function () { Swal.fire({ icon: 'error', text: T.upload_error }); });
        });
    });
});
</script>
@endsection
