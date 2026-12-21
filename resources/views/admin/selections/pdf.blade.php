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
    /* Signature posée en travers du cachet, puis le nom du président. */
    .signs .box { height: 70px; position: relative; }
    .signs img.cachet { position: absolute; left: 120px; top: 2px; max-height: 60px; max-width: 170px; opacity: .9; }
    .signs img.sig { position: absolute; left: 170px; top: 2px; width: 200px; max-height: 66px; }
    .signs .name { font-weight: bold; text-decoration: underline; }
    .signs .line { border-bottom: 1px solid #9aa3b2; width: 70%; margin: 0 auto; }
    /* Liste à imprimer : moins de colonnes, donc des caractères plus grands, lisibles une fois imprimés. */
    body.print { font-size: 13px; }
    body.print .official { font-size: 11px; }
    body.print .official .fed { font-size: 14px; }
    body.print .official .ligue { font-size: 13px; }
    body.print h1 { font-size: 18px; padding: 7px; }
    body.print .sub { font-size: 13px; }
    body.print h2 { font-size: 14px !important; }
    body.print table.list th { font-size: 11.5px; padding: 6px; }
    body.print table.list td { padding: 6px 7px; }
    body.print table.list tr.cat td { font-size: 13px; padding: 5px 7px; }
    body.print .name { font-size: 13.5px; }
    body.print .muted { font-size: 11px; }
    body.print .signs .label { font-size: 11px; }
    footer { margin-top: 12px; font-size: 8.5px; color: #6b7280; text-align: center; border-top: 1px dashed #9aa3b2; padding-top: 4px; }
</style>
</head>
<body class="{{ $full ? 'full' : 'print' }}">
<?php date_default_timezone_set('Africa/Bamako'); ?>
@php
    $L = 'messages.selections.';
    $ligue = $selection->ligue;
    $all = $selection->athletes;
    $titulaires = $all->where('statut', 'titulaire')->count();
    $year = $selection->referenceYear();
    // Liste à imprimer : l'essentiel ; version fédération : licence, club, résultat, statut, observations.
    $cols = $full ? 10 : 6;
@endphp

<div class="official">
    {{ $official['ministry'] }}<br>
    <span class="fed">{{ $ligue?->federation?->nom ?: $official['federation'] }}</span><br>
    <span class="ligue">{{ $ligue?->nom }}</span>
</div>

<h1>{{ __($L . 'pdf_title') }}</h1>
<div class="sub">
    <strong>{{ $selection->competition?->nom ?? $selection->titre }}</strong>
    @if($selection->datesLabel()) — {{ $selection->datesLabel() }}@endif
    @if($selection->lieu) — {{ $selection->lieu }}@endif
    <br>{{ __($L . 'pdf_count', ['titulaires' => $titulaires, 'remplacants' => $all->count() - $titulaires]) }}@if($delegation->isNotEmpty()) — {{ __($L . 'delegation') }} : {{ $delegation->count() }}@endif
</div>

@foreach(['combat' => __($L . 'section_combat'), 'forme' => $forms['label']] as $epreuve => $title)
    @php $sectionGroups = $groups[$epreuve]; $isForme = $epreuve === 'forme'; @endphp
    @continue($isForme && $sectionGroups->isEmpty())
    <h2 style="font-size: 11px; color: #152645; text-transform: uppercase; margin: 10px 0 4px; border-bottom: 2px solid #4060a0; padding-bottom: 2px;">{{ $title }} ({{ $sectionGroups->flatten()->count() }})</h2>
    <table class="list">
        <thead>
            <tr>
                <th class="c">N°</th>
                <th>{{ __($L . 'col_athlete') }}</th>
                <th class="c">{{ __($L . 'sexe') }}</th>
                <th>{{ __($L . 'col_naissance') }}</th>
                @if($isForme)<th>{{ __($L . 'equipe') }}</th>@else<th class="r">{{ __($L . 'col_poids') }}</th>@endif
                <th>{{ __($L . 'grade') }}</th>
                @if($full)
                    <th>{{ __($L . 'numero_licence') }}</th>
                    <th>{{ __($L . 'col_club') }}</th>
                    <th>{{ __($L . 'col_rank') }}</th>
                    <th>{{ __($L . 'statut') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php $n = 0; @endphp
            @forelse($sectionGroups as $label => $athletes)
                <tr class="cat"><td colspan="{{ $cols }}">{{ $label }} ({{ $athletes->count() }})</td></tr>
                @foreach($athletes as $a)
                    <tr>
                        <td class="c">{{ ++$n }}</td>
                        <td><span class="name">{{ $a->fullName() }}</span>@if($a->telephone)<br><span class="muted">{{ $a->telephone }}</span>@endif</td>
                        <td class="c">{{ $a->sexe ?? '—' }}</td>
                        <td>{{ $a->date_naissance?->format('d/m/Y') ?? '—' }}@if($a->date_naissance) <span class="muted">({{ $year - $a->date_naissance->year }} ans)</span>@endif @if($a->lieu_naissance)<br><span class="muted">{{ $a->lieu_naissance }}</span>@endif</td>
                        @if($isForme)
                            <td>{{ $a->equipe ?? '—' }}</td>
                        @else
                            <td class="r">{{ $a->poids !== null ? \App\Models\CompetitionCategory::formatKg((float) $a->poids) . ' kg' : '—' }}</td>
                        @endif
                        <td>{{ $a->grade?->nom_grade ?? '—' }}</td>
                        @if($full)
                        <td>{{ $a->numero_licence ?? '—' }}</td>
                        <td>{{ $a->salle?->nom ?? $a->club ?? '—' }}</td>
                        <td>@if($a->source === 'combat'){{ __($L . 'result_' . ($a->resultat ?? 'participant')) }}@if($a->victoires) <span class="muted">({{ __($L . 'wins', ['count' => $a->victoires]) }})</span>@endif @else <span class="muted">{{ __($L . 'source_manuel') }}</span>@endif</td>
                        <td class="{{ $a->statut === 'remplacant' ? 'rem' : '' }}">{{ __($L . $a->statut) }}</td>
                        @endif
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="{{ $cols }}" class="c muted">{{ __($L . 'combat_empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach

@if($delegation->isNotEmpty())
    <h2 style="font-size: 11px; color: #152645; text-transform: uppercase; margin: 12px 0 4px; border-bottom: 2px solid #4060a0; padding-bottom: 2px;">{{ __($L . 'pdf_delegation') }} ({{ $delegation->count() }})</h2>
    <table class="list">
        <thead>
            <tr>
                <th class="c">N°</th>
                <th>{{ __($L . 'fonction') }}</th>
                <th>{{ __($L . 'col_membre') }}</th>
                <th>{{ __($L . 'grade') }}</th>
                @if($full)<th>{{ __($L . 'numero_licence') }}</th>@endif
                <th>{{ __($L . 'telephone') }}</th>
                @if($full)<th>{{ __($L . 'observations') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach($delegation as $i => $m)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $m->fonctionLabel() }}</td>
                    <td><span class="name">{{ $m->fullName() }}</span>@if($m->qualite)<br><span class="muted">{{ $m->qualite }}</span>@endif</td>
                    <td>{{ $m->gradeLabel() ?? '—' }}</td>
                    @if($full)<td>{{ $m->numero_licence ?? '—' }}</td>@endif
                    <td>{{ $m->telephone ?? '—' }}</td>
                    @if($full)<td>{{ $m->observations ?? '' }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if($full && $selection->observations)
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
            @if(!empty($president))<div class="name">{{ $president }}</div>@else<div class="line"></div>@endif
        </td>
    </tr>
</table>

<footer>{{ $ligue?->nom }}@if($full) — {{ __($L . 'pdf_federation') }} — {{ __($L . 'statut_' . $selection->statut) }}@endif — édité le {{ now()->format('d/m/Y H:i') }}</footer>
</body>
</html>
