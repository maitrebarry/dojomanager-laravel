<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 18mm 16mm; }
    body { font-family: DejaVu Serif, serif; font-size: 12px; color: #111827; margin: 0; }
    .head { width: 100%; border-collapse: collapse; }
    .head td { width: 50%; vertical-align: top; text-align: center; font-size: 11px; line-height: 1.45; text-transform: uppercase; }
    .head .stars { letter-spacing: 2px; }
    .head .ministry { font-size: 10px; }
    .head .motto { text-transform: none; font-style: italic; }
    .meta { width: 100%; border-collapse: collapse; margin-top: 14px; }
    .meta td { vertical-align: top; }
    .meta .num { font-weight: bold; }
    .meta .date { text-align: right; }
    .address { margin: 18px 0 0 50%; line-height: 1.5; }
    .address .from { font-weight: bold; }
    .address .a { margin: 6px 0; text-align: left; }
    .address .to { font-weight: bold; white-space: pre-line; }
    .subject { margin-top: 20px; line-height: 1.5; }
    .subject .k { font-weight: bold; text-decoration: underline; }
    .lines { white-space: pre-line; }
    .body { margin-top: 18px; }
    .body p { text-align: justify; line-height: 1.65; margin: 0 0 10px; text-indent: 0; }
    .sign { width: 100%; margin-top: 18px; }
    .sign td { vertical-align: top; }
    .sign .who { text-align: center; width: 50%; }
    /* Signature posée en travers du cachet, comme sur une lettre signée à la main. */
    .sign .box { height: 96px; position: relative; }
    .sign img.cachet { position: absolute; left: 40px; top: 4px; max-height: 76px; max-width: 200px; opacity: .9; }
    .sign img.sig { position: absolute; left: 110px; top: 6px; width: 250px; max-height: 84px; }
    .sign .name { font-weight: bold; text-decoration: underline; }
    .ampli { margin-top: 18px; font-size: 10.5px; line-height: 1.45; }
    .ampli .k { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
@php
    $federation = $ligue->federation?->nom ?: $official['federation'];
    $date = $courrier->date_courrier->locale('fr')->translatedFormat('d F Y');
    // Paragraphes : séparés par une ligne vide ; un retour à la ligne simple est gardé.
    $paragraphs = collect(preg_split("/\R\s*\R/u", trim(str_replace("\r", '', $courrier->corps))))->map(fn ($p) => trim($p))->filter();
    $lines = fn ($text) => collect(preg_split("/\R/u", trim((string) $text)))->map(fn ($l) => trim($l))->filter()->values();
@endphp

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

<table class="meta">
    <tr>
        <td class="num">N° {{ $courrier->numero }}</td>
        <td class="date">{{ $courrier->fait_a ?: ($ligue->region ?: '') }}, le {{ $date }}</td>
    </tr>
</table>

<div class="address">
    <div class="from">{{ $courrier->expediteur }}</div>
    <div class="a">À</div>
    <div class="to">{{ trim($courrier->destinataire) }}</div>
</div>

<div class="subject">
    <div><span class="k">Objet</span> : {{ $courrier->objet }}</div>
    @if($lines($courrier->references)->isNotEmpty())
        <div><span class="k">Réf.</span> : {!! $lines($courrier->references)->map(fn ($l) => e($l))->implode('<br>') !!}</div>
    @endif
    @if($lines($courrier->pieces_jointes)->isNotEmpty())
        <div><span class="k">P.J.</span> : {!! $lines($courrier->pieces_jointes)->map(fn ($l) => e($l))->implode('<br>') !!}</div>
    @endif
</div>

<div class="body">
    @foreach($paragraphs as $p)
        <p>{!! nl2br(e($p)) !!}</p>
    @endforeach
</div>

<table class="sign">
    <tr>
        <td></td>
        <td class="who">
            <strong>Le Président</strong>
            <div class="box">
                @if($cachet)<img class="cachet" src="{{ $cachet }}" alt="">@endif
                @if($signature)<img class="sig" src="{{ $signature }}" alt="">@endif
            </div>
            @if($president)<span class="name">{{ $president }}</span>@endif
        </td>
    </tr>
</table>

@if($lines($courrier->ampliations)->isNotEmpty())
    <div class="ampli">
        <span class="k">Ampliations</span> :<br>
        @foreach($lines($courrier->ampliations) as $a)- {{ $a }}<br>@endforeach
    </div>
@endif
</body>
</html>
