<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 8mm 9mm 9mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .head { width: 100%; border-bottom: 2px solid #0f5132; margin-bottom: 5px; }
        .head td { vertical-align: bottom; }
        .head td.meta { width: 32%; text-align: right; font-size: 10.5px; color: #374151; }
        .title { font-size: 17px; font-weight: bold; color: #0f5132; }
        .sub { font-size: 12.5px; font-weight: bold; margin-top: 3px; }
        .line { border-bottom: 1px dotted #6b7280; display: inline-block; }
        .box { width: 100%; border: 1px solid #9ca3af; margin-bottom: 4px; }
        .box td { padding: 5px 6px; font-size: 12px; }
        .check { display: inline-block; width: 11px; height: 11px; border: 1.2px solid #111827; margin: 0 3px -1px 10px; }
        .help { font-size: 10px; color: #374151; margin: 0 0 4px; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #e5e7eb; border: 1px solid #374151; padding: 4px 3px; font-size: 10.5px; }
        table.grid td { border: 1px solid #374151; height: 29px; font-size: 11px; }
        table.grid tr { page-break-inside: avoid; }
        .n { text-align: center; color: #6b7280; }
        .sign { width: 100%; margin-top: 7px; }
        .sign td { font-size: 11.5px; }
    </style>
</head>
<body>
@for($page = 1; $page <= $pages; $page++)
    <div class="page">
        <table class="head">
            <tr>
                <td>
                    <div class="title">FICHE DE PESÉE</div>
                    <div class="sub">{{ $competition->nom }}@if($competition->date_competition) — {{ $competition->date_competition->format('d/m/Y') }}@endif @if($competition->lieu) — {{ $competition->lieu }}@endif</div>
                </td>
                <td class="meta">
                    <strong>{{ $competition->ligue?->federation?->nom }}</strong><br>
                    {{ $competition->ligue?->nom }}<br>
                    Feuille {{ $page }} / <span class="line" style="min-width: 25px;"></span>
                </td>
            </tr>
        </table>

        <table class="box">
            <tr>
                <td>
                    <strong>Groupe de toute la feuille (facultatif) :</strong>
                    @forelse($groups as $g)<span class="check"></span>{{ $g }}@empty<span class="line" style="min-width: 120px;"></span>@endforelse
                    &nbsp;&nbsp;&nbsp;<span class="check"></span>Garçons <span class="check"></span>Filles
                </td>
                <td style="text-align: right;"><strong>Club :</strong> <span class="line" style="min-width: 170px;"></span></td>
            </tr>
        </table>
        <p class="help">Écrivez EN MAJUSCULES, un athlète par ligne. Poids avec une décimale (ex. 47,8). Naissance : date jj/mm/aaaa, année ou âge. Si toute la feuille est d'un même groupe ou d'un même club, cochez-le en haut au lieu de le répéter. Colonnes dans l'ordre du modèle Excel d'import.</p>

        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 3.5%;">N°</th>
                    <th style="width: 19%;">Prénom</th>
                    <th style="width: 16%;">NOM</th>
                    <th style="width: 9%;">Poids (kg)</th>
                    <th style="width: 6%;">Sexe<br>M / F</th>
                    <th style="width: 12%;">Naissance<br>ou âge</th>
                    <th style="width: 19%;">Club</th>
                    <th style="width: 15.5%;">Groupe<br><span style="font-weight: normal; font-size: 9px;">(Cadets, Juniors…)</span></th>
                </tr>
            </thead>
            <tbody>
                @for($n = 1; $n <= $rowsPerPage; $n++)
                    <tr><td class="n">{{ ($page - 1) * $rowsPerPage + $n }}</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                @endfor
            </tbody>
        </table>

        <table class="sign">
            <tr>
                <td>Pesée faite par : <span class="line" style="min-width: 200px;"></span></td>
                <td style="text-align: right;">Signature : <span class="line" style="min-width: 180px;"></span></td>
            </tr>
        </table>
    </div>
@endfor
</body>
</html>
