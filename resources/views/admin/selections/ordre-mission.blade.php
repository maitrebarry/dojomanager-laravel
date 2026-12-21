<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 16mm 14mm; }
    body { font-family: DejaVu Serif, serif; font-size: 12px; color: #111827; margin: 0; }
    .head { width: 100%; border-collapse: collapse; }
    .head td { width: 50%; vertical-align: top; text-align: center; font-size: 11px; line-height: 1.45; text-transform: uppercase; }
    .head .stars { letter-spacing: 2px; }
    .head .ministry { font-size: 10px; }
    .head .motto { text-transform: none; font-style: italic; }
    .date { text-align: right; margin: 10px 0 6px; }
    h1 { text-align: center; font-size: 19px; margin: 8px 0 2px; text-decoration: underline; letter-spacing: .5px; }
    .num { text-align: center; font-size: 13px; margin-bottom: 10px; }
    p.intro { text-align: justify; line-height: 1.5; margin: 0 0 8px; }
    table.fields { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.fields td { padding: 4px 4px; vertical-align: top; line-height: 1.45; border-bottom: 1px dotted #9ca3af; }
    table.fields td.k { width: 34%; font-weight: bold; }
    .refs { white-space: pre-line; }
    p.closing { text-align: justify; line-height: 1.5; margin: 6px 0 0; }
    .sign { width: 100%; margin-top: 8px; }
    .sign td { vertical-align: top; }
    .sign .who { text-align: center; width: 50%; }
    /* Signature posée en travers du cachet, comme sur un document signé à la main. */
    .sign .box { height: 80px; position: relative; }
    .sign img.cachet { position: absolute; left: 40px; top: 4px; max-height: 76px; max-width: 200px; opacity: .9; }
    .sign img.sig { position: absolute; left: 110px; top: 6px; width: 250px; max-height: 84px; }
    .sign .name { font-weight: bold; text-decoration: underline; }
    .visas { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .visas td { width: 50%; border: 1px solid #6b7280; padding: 5px 8px; height: 92px; vertical-align: top; font-size: 11px; }
    .visas .t { font-weight: bold; text-transform: uppercase; text-align: center; margin-bottom: 6px; }
    /* Vu au départ : visé par le président de la ligue (signature sur le cachet, en plus petit). */
    .visas .depart { text-align: center; }
    .visas .vbox { height: 58px; position: relative; }
    .visas img.cachet { position: absolute; left: 30px; top: 2px; max-height: 54px; max-width: 150px; opacity: .9; }
    .visas img.sig { position: absolute; left: 80px; top: 2px; width: 180px; max-height: 60px; }
    .visas .name { font-weight: bold; text-decoration: underline; }
    .break { page-break-before: always; }
    h2 { text-align: center; font-size: 15px; margin: 6px 0 2px; text-transform: uppercase; }
    .sub { text-align: center; font-size: 11px; color: #374151; margin-bottom: 10px; }
    h3 { font-size: 12px; text-transform: uppercase; margin: 12px 0 4px; border-bottom: 2px solid #111827; padding-bottom: 2px; }
    table.list { width: 100%; border-collapse: collapse; font-family: DejaVu Sans, sans-serif; font-size: 10.5px; }
    table.list th { background: #e5e7eb; border: 1px solid #6b7280; padding: 5px 4px; text-align: left; font-size: 9.5px; text-transform: uppercase; }
    table.list td { border: 1px solid #6b7280; padding: 5px 4px; vertical-align: top; }
    table.list .c { text-align: center; }
    .total { margin-top: 8px; font-weight: bold; }
</style>
</head>
<body>
@php
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->locale('fr')->translatedFormat('d F Y') : '……………';
    $federation = $ligue->federation?->nom ?: $official['federation'];
    $faitA = $mission['fait_a'] ?: ($ligue->region ?: '……………');
    $nbAthletes = $athletes->count();
    $nbDelegation = $delegation->count();
    $total = $nbAthletes + $nbDelegation;
    $numero = trim((string) $mission['numero']);
@endphp

{{-- En-tête officiel : la ligue à gauche, la République à droite --}}
@php ob_start(); @endphp
<table class="head">
    <tr>
        <td>
            <span class="ministry">{{ $official['ministry'] }}</span><br><span class="stars">********</span><br>
            {{ $federation }}<br><span class="stars">********</span><br>
            <strong>{{ $ligue->nom }}</strong><br><span class="stars">********</span>
        </td>
        <td>
            République du Mali<br>
            <span class="motto">Un Peuple – Un But – Une Foi</span><br><span class="stars">********</span>
        </td>
    </tr>
</table>
@php $headerHtml = ob_get_clean(); @endphp

{!! $headerHtml !!}

<div class="date">{{ $faitA }}, le {{ $fmt($mission['date_signature']) }}</div>

<h1>ORDRE DE MISSION</h1>
<div class="num">N° {{ $numero !== '' ? $numero : '…………………' }}</div>

<p class="intro">
    Le Président de la {{ $ligue->nom }} donne ordre à la délégation dont la liste nominative est jointe,
    composée de <strong>{{ $nbAthletes }} athlète{{ $nbAthletes > 1 ? 's' : '' }}</strong>@if($nbDelegation)
    et de <strong>{{ $nbDelegation }} encadreur{{ $nbDelegation > 1 ? 's' : '' }}</strong>,
    soit <strong>{{ $total }} personne{{ $total > 1 ? 's' : '' }}</strong>@endif, de se rendre en mission dans les conditions ci-après :
</p>

<table class="fields">
    @if(trim((string) $mission['references']) !== '')
        <tr><td class="k">Références</td><td class="refs">{{ trim($mission['references']) }}</td></tr>
    @endif
    <tr><td class="k">Objet de la mission</td><td>{{ $mission['objet'] }}@if($selection->datesLabel())<br><span style="font-size: 11px;">Compétition : {{ $selection->datesLabel() }}</span>@endif</td></tr>
    <tr><td class="k">Destination</td><td>{{ $mission['destination'] ?: '……………' }}</td></tr>
    <tr><td class="k">Date de départ</td><td>{{ $fmt($mission['date_depart']) }}</td></tr>
    <tr><td class="k">Date de retour</td><td>{{ $fmt($mission['date_retour']) }}</td></tr>
    <tr><td class="k">Chef de délégation</td><td>{{ $mission['chef'] ?: '……………' }}</td></tr>
    @if(trim((string) $mission['transport']) !== '')
        <tr><td class="k">Moyen de transport</td><td>{{ $mission['transport'] }}</td></tr>
    @endif
    @if(trim((string) $mission['prise_en_charge']) !== '')
        <tr><td class="k">Prise en charge</td><td>{{ $mission['prise_en_charge'] }}</td></tr>
    @endif
</table>

<p class="closing">
    Les autorités civiles et militaires sont priées de bien vouloir faciliter à la délégation l'accomplissement de sa mission.
</p>

@php ob_start(); @endphp
<table class="sign">
    <tr>
        <td></td>
        <td class="who">
            <strong>Le Président de la Ligue</strong>
            <div class="box">
                @if($cachet)<img class="cachet" src="{{ $cachet }}" alt="">@endif
                @if($signature)<img class="sig" src="{{ $signature }}" alt="">@endif
            </div>
            @if($president)<span class="name">{{ $president }}</span>@endif
        </td>
    </tr>
</table>
@php $signHtml = ob_get_clean(); @endphp
{!! $signHtml !!}

<table class="visas">
    <tr>
        <td class="depart">
            <div class="t">Vu au départ</div>
            {{ $faitA }}, le {{ $fmt($mission['date_depart']) }}<br>
            <strong>Le Président de la Ligue</strong>
            <div class="vbox">
                @if($cachet)<img class="cachet" src="{{ $cachet }}" alt="">@endif
                @if($signature)<img class="sig" src="{{ $signature }}" alt="">@endif
            </div>
            @if($president)<span class="name">{{ $president }}</span>@endif
        </td>
        <td><div class="t">Vu à l'arrivée</div>{{ $mission['destination'] ?: '……………' }}, le ……………………<br><br>Signature et cachet :</td>
    </tr>
</table>

{{-- Liste nominative jointe --}}
<div class="break"></div>
{!! $headerHtml !!}
<h2>Liste nominative de la délégation</h2>
<div class="sub">
    Jointe à l'ordre de mission N° {{ $numero !== '' ? $numero : '…………' }} du {{ $fmt($mission['date_signature']) }}<br>
    {{ $mission['objet'] }}@if($mission['destination']) — {{ $mission['destination'] }}@endif
</div>

@if($delegation->isNotEmpty())
    <h3>Encadrement ({{ $nbDelegation }})</h3>
    <table class="list">
        <thead><tr><th class="c" style="width: 6%;">N°</th><th>Prénom et NOM</th><th class="c" style="width: 7%;">Sexe</th><th>Fonction</th><th>Grade</th><th>Téléphone</th></tr></thead>
        <tbody>
            @foreach($delegation as $i => $m)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td><strong>{{ $m->fullName() }}</strong></td>
                    <td class="c">{{ $m->sexe ?? '—' }}</td>
                    <td>{{ $m->fonctionLabel() }}</td>
                    <td>{{ $m->gradeLabel() ?? '—' }}</td>
                    <td>{{ $m->telephone ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h3>Athlètes ({{ $nbAthletes }})</h3>
<table class="list">
    <thead><tr><th class="c" style="width: 6%;">N°</th><th>Prénom et NOM</th><th class="c" style="width: 7%;">Sexe</th><th>Date de naissance</th><th>Épreuve / catégorie</th><th>Club</th></tr></thead>
    <tbody>
        @forelse($athletes as $i => $a)
            <tr>
                <td class="c">{{ $i + 1 }}</td>
                <td><strong>{{ $a->fullName() }}</strong></td>
                <td class="c">{{ $a->sexe ?? '—' }}</td>
                <td>{{ $a->date_naissance?->format('d/m/Y') ?? '—' }}</td>
                <td>{{ $a->categoryLabel($formsLabel) ?: '—' }}@if($a->statut === 'remplacant') <em>(remplaçant)</em>@endif</td>
                <td>{{ $a->salle?->nom ?? $a->club ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="c">Aucun athlète.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="total">Total : {{ $nbAthletes }} athlète{{ $nbAthletes > 1 ? 's' : '' }}@if($nbDelegation) + {{ $nbDelegation }} encadreur{{ $nbDelegation > 1 ? 's' : '' }} = {{ $total }} personne{{ $total > 1 ? 's' : '' }}@endif</div>

<div class="date" style="margin-top: 14px;">{{ $faitA }}, le {{ $fmt($mission['date_signature']) }}</div>
{!! $signHtml !!}
</body>
</html>
