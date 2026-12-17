<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12mm 12mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; margin: 0; }
    .official { text-align: center; font-size: 9px; color: #4b5563; line-height: 1.4; }
    .official .fed { font-size: 12px; font-weight: bold; color: #152645; text-transform: uppercase; }
    .official .ligue { font-size: 11px; font-weight: bold; color: #152645; text-transform: uppercase; }
    h1 { text-align: center; font-size: 14px; margin: 8px 0 2px; color: #fff; background: #4060a0; padding: 5px; text-transform: uppercase; letter-spacing: .5px; }
    .sub { text-align: center; color: #374151; margin-bottom: 8px; font-size: 10.5px; }
    table.list { width: 100%; border-collapse: collapse; }
    table.list th { background: #eef2f7; text-align: left; padding: 4px; border: 1px solid #cbd5e1; font-size: 9px; text-transform: uppercase; }
    table.list td { padding: 3px 4px; border: 1px solid #cbd5e1; vertical-align: top; }
    table.list td.c, table.list th.c { text-align: center; }
    table.list td.r, table.list th.r { text-align: right; white-space: nowrap; }
    table.list tr.cat td { background: #f1f5fb; font-weight: bold; color: #4060a0; font-size: 10px; }
    .name { font-weight: bold; color: #152645; }
    .muted { color: #6b7280; font-size: 8.5px; }
    .rem { color: #6b7280; font-style: italic; }
    .signs { width: 100%; margin-top: 16px; }
    .signs td { width: 50%; text-align: center; vertical-align: top; }
    .signs .label { font-size: 9px; text-transform: uppercase; color: #6b7280; letter-spacing: .4px; }
    .signs .box { height: 60px; position: relative; }
    .signs img.sig { max-height: 50px; max-width: 170px; }
    .signs img.cachet { max-height: 60px; max-width: 80px; opacity: .85; }
    .signs .line { border-bottom: 1px solid #9aa3b2; width: 70%; margin: 0 auto; }
    footer { margin-top: 12px; font-size: 8.5px; color: #6b7280; text-align: center; border-top: 1px dashed #9aa3b2; padding-top: 4px; }
</style>
</head>
<body>
<?php date_default_timezone_set('Africa/Bamako'); ?>
@php
    $L = 'messages.selections.';
    $ligue = $selection->ligue;
    $all = $selection->athletes;
    $titulaires = $all->where('statut', 'titulaire')->count();
    $year = $selection->referenceYear();
    $n = 0;
@endphp

<div class="official">
    {{ $official['ministry'] }}<br>
    <span class="fed">{{ $ligue?->federation?->nom ?: $official['federation'] }}</span><br>
    <span class="ligue">{{ $ligue?->nom }}</span>
</div>

<h1>{{ __($L . 'pdf_title') }}</h1>
<div class="sub">
    <strong>{{ $selection->competition?->nom ?? $selection->titre }}</strong>
    @if($selection->date_competition) — {{ $selection->date_competition->format('d/m/Y') }}@endif
    @if($selection->lieu) — {{ $selection->lieu }}@endif
    <br>{{ __($L . 'pdf_count', ['titulaires' => $titulaires, 'remplacants' => $all->count() - $titulaires]) }}@if($delegation->isNotEmpty()) — {{ __($L . 'delegation') }} : {{ $delegation->count() }}@endif
</div>

<table class="list">
    <thead>
        <tr>
            <th class="c">N°</th>
            <th>{{ __($L . 'col_athlete') }}</th>
            <th class="c">{{ __($L . 'sexe') }}</th>
            <th>{{ __($L . 'col_naissance') }}</th>
            <th class="r">{{ __($L . 'col_poids') }}</th>
            <th>{{ __($L . 'grade') }}</th>
            <th>{{ __($L . 'numero_licence') }}</th>
            <th>{{ __($L . 'col_club') }}</th>
            <th>{{ __($L . 'col_rank') }}</th>
            <th>{{ __($L . 'statut') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($groups as $label => $athletes)
            <tr class="cat"><td colspan="10">{{ $label }} ({{ $athletes->count() }})</td></tr>
            @foreach($athletes as $a)
                <tr>
                    <td class="c">{{ ++$n }}</td>
                    <td><span class="name">{{ $a->fullName() }}</span>@if($a->telephone)<br><span class="muted">{{ $a->telephone }}</span>@endif</td>
                    <td class="c">{{ $a->sexe ?? '—' }}</td>
                    <td>{{ $a->date_naissance?->format('d/m/Y') ?? '—' }}@if($a->date_naissance) <span class="muted">({{ $year - $a->date_naissance->year }} ans)</span>@endif @if($a->lieu_naissance)<br><span class="muted">{{ $a->lieu_naissance }}</span>@endif</td>
                    <td class="r">{{ $a->poids !== null ? \App\Models\CompetitionCategory::formatKg((float) $a->poids) . ' kg' : '—' }}</td>
                    <td>{{ $a->grade?->nom_grade ?? '—' }}</td>
                    <td>{{ $a->numero_licence ?? '—' }}</td>
                    <td>{{ $a->salle?->nom ?? $a->club ?? '—' }}</td>
                    <td>@if($a->source === 'combat'){{ __($L . 'result_' . ($a->resultat ?? 'participant')) }}@if($a->victoires) <span class="muted">({{ __($L . 'wins', ['count' => $a->victoires]) }})</span>@endif @else <span class="muted">{{ __($L . 'source_manuel') }}</span>@endif</td>
                    <td class="{{ $a->statut === 'remplacant' ? 'rem' : '' }}">{{ __($L . $a->statut) }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="10" class="c muted">{{ __($L . 'empty') }}</td></tr>
        @endforelse
    </tbody>
</table>

@if($delegation->isNotEmpty())
    <h2 style="font-size: 11px; color: #152645; text-transform: uppercase; margin: 12px 0 4px; border-bottom: 2px solid #4060a0; padding-bottom: 2px;">{{ __($L . 'pdf_delegation') }} ({{ $delegation->count() }})</h2>
    <table class="list">
        <thead>
            <tr>
                <th class="c">N°</th>
                <th>{{ __($L . 'fonction') }}</th>
                <th>{{ __($L . 'col_membre') }}</th>
                <th>{{ __($L . 'grade') }}</th>
                <th>{{ __($L . 'numero_licence') }}</th>
                <th>{{ __($L . 'telephone') }}</th>
                <th>{{ __($L . 'observations') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($delegation as $i => $m)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $m->fonctionLabel() }}</td>
                    <td><span class="name">{{ $m->fullName() }}</span></td>
                    <td>{{ $m->grade?->nom_grade ?? '—' }}</td>
                    <td>{{ $m->numero_licence ?? '—' }}</td>
                    <td>{{ $m->telephone ?? '—' }}</td>
                    <td>{{ $m->observations ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if($selection->observations)
    <p style="margin-top: 8px;"><strong>{{ __($L . 'observations') }} :</strong> {{ $selection->observations }}</p>
@endif

<table class="signs">
    <tr>
        <td></td>
        <td>
            <div class="label">{{ __($L . 'pdf_signer') }}</div>
            <div class="box">
                @if($cachet)<img class="cachet" src="{{ $cachet }}" alt="">@endif
                @if($signature)<img class="sig" src="{{ $signature }}" alt="">@endif
            </div>
            <div class="line"></div>
        </td>
    </tr>
</table>

<footer>{{ $ligue?->nom }} — {{ __($L . 'statut_' . $selection->statut) }} — édité le {{ now()->format('d/m/Y H:i') }}</footer>
</body>
</html>
