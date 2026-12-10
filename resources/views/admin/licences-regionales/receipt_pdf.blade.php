<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 14mm 16mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
    .official { text-align: center; font-size: 9.5px; color: #4b5563; line-height: 1.4; }
    .official .fed { font-size: 12px; font-weight: bold; color: #152645; text-transform: uppercase; }
    h1 { text-align: center; font-size: 15px; margin: 10px 0 2px; color: #fff; background: #4060a0; padding: 6px; text-transform: uppercase; letter-spacing: .5px; }
    .number { text-align: center; color: #6b7280; margin-bottom: 10px; }
    table.infos { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    table.infos td { padding: 3px 4px; vertical-align: top; }
    table.infos td.label { color: #6b7280; width: 28%; }
    table.infos td.value { font-weight: bold; color: #152645; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: #eef2f7; text-align: left; padding: 5px; border: 1px solid #cbd5e1; font-size: 10.5px; }
    table.list td { padding: 4px 5px; border: 1px solid #cbd5e1; }
    table.list td.num, table.list th.num { text-align: right; white-space: nowrap; }
    table.list tr.salle td { background: #f8fafc; font-weight: bold; color: #4060a0; }
    table.list tr.total td { font-weight: bold; font-size: 12px; background: #ecfdf5; color: #15803d; }
    .signature { width: 45%; margin-left: auto; margin-top: 18px; text-align: center; }
    .signature .label { font-size: 9.5px; text-transform: uppercase; color: #6b7280; letter-spacing: .4px; }
    .signature img { max-height: 45px; max-width: 160px; margin-top: 4px; }
    .signature .line { height: 40px; border-bottom: 1px solid #9aa3b2; }
    .signature .name { font-weight: bold; color: #152645; margin-top: 3px; text-transform: uppercase; }
    footer { margin-top: 16px; font-size: 9px; color: #6b7280; text-align: center; border-top: 1px dashed #9aa3b2; padding-top: 5px; }
</style>
</head>
<body>
<?php date_default_timezone_set('Africa/Bamako'); ?>
@php $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp

<div class="official">
    {{ $official['ministry'] }}<br>
    <span class="fed">{{ $ligue?->federation?->nom ?: $official['federation'] }}</span><br>
    <strong>{{ $ligue?->nom }}</strong>@if($ligue?->region) — {{ $ligue->region }}@endif
</div>

<h1>{{ __('messages.licences_regionales.receipt_title', ['annee' => $first->annee]) }}</h1>
<div class="number">{{ __('messages.licences_regionales.receipt_no') }} {{ $first->reference }} — {{ $first->date_paiement->format('d/m/Y') }}</div>

<table class="infos">
    <tr><td class="label">{{ __('messages.pratiquants.col_salle') }}</td><td class="value">{{ $salles->isEmpty() ? '-' : $salles->implode(', ') }}</td></tr>
    <tr><td class="label">{{ __('messages.licences_regionales.disciples') }}</td><td class="value">{{ $paiements->count() }}</td></tr>
    <tr><td class="label">{{ __('messages.cotisations.mode') }}</td><td class="value">{{ __('messages.licences_regionales.mode_' . $first->mode_paiement) }}@if($first->reference_paiement) — {{ $first->reference_paiement }}@endif</td></tr>
</table>

<table class="list">
    <thead><tr><th style="width: 6%;">#</th><th>{{ __('messages.pratiquants.col_name') }}</th><th style="width: 22%;">{{ __('messages.licences_regionales.matricule') }}</th><th class="num" style="width: 18%;">{{ __('messages.cotisations.amount') }}</th></tr></thead>
    <tbody>
        @php $i = 0; $current = false; @endphp
        @foreach($paiements as $p)
            @if($salles->count() > 1 && $p->salle_nom !== $current)
                @php $current = $p->salle_nom; @endphp
                <tr class="salle"><td colspan="4">{{ $current ?: '-' }}</td></tr>
            @endif
            <tr>
                <td>{{ ++$i }}</td>
                <td>{{ $p->disciple ? trim($p->disciple->prenom . ' ' . mb_strtoupper($p->disciple->nom)) : '-' }}</td>
                <td>{{ $p->disciple?->nmle ?: '-' }}</td>
                <td class="num">{{ $fmt($p->montant) }} FCFA</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="3">{{ __('messages.licences_regionales.total') }}</td><td class="num">{{ $fmt($total) }} FCFA</td></tr>
    </tbody>
</table>

<div class="signature">
    <div class="label">{{ __('messages.licences_regionales.receipt_signer') }}</div>
    @if($signature?->signature_data)
        <img src="{{ $signature->signature_data }}" alt="">
    @else
        <div class="line"></div>
    @endif
    @if($signature?->master_name)<div class="name">{{ $signature->master_name }}</div>@endif
</div>

<footer>
    {{ __('messages.licences_regionales.receipt_footer', ['name' => $first->createdBy?->name ?? '-', 'date' => now()->format('d/m/Y H:i')]) }}
</footer>
</body>
</html>
