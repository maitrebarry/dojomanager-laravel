<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 8mm 9mm 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .head { width: 100%; border-bottom: 2px solid #0f5132; margin-bottom: 5px; }
        .head td { vertical-align: bottom; }
        .head td.meta { width: 34%; text-align: right; font-size: 10.5px; color: #374151; }
        .title { font-size: 17px; font-weight: bold; color: #0f5132; }
        .line { border-bottom: 1px dotted #6b7280; display: inline-block; }
        .box { width: 100%; border: 1px solid #9ca3af; margin-bottom: 4px; }
        .box td { padding: 5px 6px; font-size: 11.5px; }
        .check { display: inline-block; width: 11px; height: 11px; border: 1.2px solid #111827; margin: 0 3px -1px 10px; }
        .help { font-size: 9.5px; color: #374151; margin: 0 0 4px; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #e5e7eb; border: 1px solid #374151; padding: 3px 2px; font-size: 9.5px; }
        table.grid td { border: 1px solid #374151; height: 34px; font-size: 11px; padding: 0 3px; }
        table.grid tr { page-break-inside: avoid; }
        .n { text-align: center; color: #6b7280; }
        .note { background: #f9fafb; }
        .small { font-size: 9px; color: #4b5563; }
        .sign { width: 100%; margin-top: 8px; }
        .sign td { font-size: 11px; width: 25%; vertical-align: top; }
    </style>
</head>
<body>
@php
    $criteria = [
        __('messages.grade_passages.exam_note_forme'), __('messages.grade_passages.exam_note_mvt'),
        __('messages.grade_passages.exam_note_poomsae'), __('messages.grade_passages.exam_note_attaque'),
        __('messages.grade_passages.exam_note_combat'),
    ];
    $type = $session ? \App\Support\Discipline::gradeType($session->type_grade, $session->federation_id) : null;
@endphp
@for($page = 1; $page <= $pages; $page++)
    <div class="page">
        <table class="head">
            <tr>
                <td>
                    <div class="title">FICHE DE NOTATION — PASSAGE DE GRADES</div>
                    <div style="margin-top: 3px; font-size: 12px;">
                        <strong>Date :</strong> @if($session?->date_session){{ $session->date_session->format('d/m/Y') }}@else<span class="line" style="min-width: 90px;"></span>@endif
                        &nbsp; <strong>Lieu :</strong> @if($session?->lieu){{ $session->lieu }}@else<span class="line" style="min-width: 170px;"></span>@endif
                        &nbsp; <strong>Grades :</strong> @if($type){{ $type }}@else<span class="check"></span>KEUP <span class="check"></span>DAN @endif
                    </div>
                </td>
                <td class="meta">
                    <strong>{{ $federation?->nom }}</strong><br>
                    {{ $ligue?->nom }}<br>
                    @if($salle)<strong>Salle : {{ $salle->nom }}</strong><br>@endif
                    Feuille {{ $page }} / {{ $pages }}
                </td>
            </tr>
        </table>

        <p class="help">Chaque critère est noté sur <strong>{{ $bareme }}</strong>. Moyenne = total des 5 notes ÷ 5. Admis si la moyenne est d'au moins {{ rtrim(rtrim(number_format($bareme / 2, 1, ',', ''), '0'), ',') }}. Écrire lisiblement, un candidat par ligne.</p>

        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 3%;">N°</th>
                    @if($grouped ?? false)<th style="width: 3.5%;">Gr.</th>@endif
                    <th style="width: {{ ($grouped ?? false) ? 14.5 : 18 }}%;">Prénom NOM</th>
                    <th style="width: 11%;">Salle</th>
                    <th style="width: 7.5%;">Grade<br>actuel</th>
                    <th style="width: 7.5%;">Grade<br>visé</th>
                    @foreach($criteria as $c)<th style="width: 6.4%;">{{ $c }}<br><span class="small">/ {{ $bareme }}</span></th>@endforeach
                    <th style="width: 6%;">Total<br><span class="small">/ {{ $bareme * 5 }}</span></th>
                    <th style="width: 6%;">Moyenne<br><span class="small">/ {{ $bareme }}</span></th>
                    <th style="width: 8%;">Résultat<br><span class="small">Admis / Ajourné</span></th>
                    <th>Observations</th>
                </tr>
            </thead>
            <tbody>
                @for($n = 1; $n <= $perPage; $n++)
                    @php $i = ($page - 1) * $perPage + $n; $c = $candidates[$i - 1] ?? null; @endphp
                    <tr>
                        <td class="n">{{ $i }}</td>
                        @if($grouped ?? false)<td class="n"><strong>{{ $c?->passage_group }}</strong></td>@endif
                        <td>@if($c)<strong>{{ $c->prenom }} {{ mb_strtoupper($c->nom) }}</strong>@endif</td>
                        <td class="small">{{ $c?->salle_nom }}</td>
                        <td class="small">{{ $c?->current_grade_nom }}</td>
                        <td class="small">{{ $c?->proposed_grade_nom }}</td>
                        @foreach($criteria as $x)<td class="note"></td>@endforeach
                        <td></td><td></td><td></td><td></td>
                    </tr>
                @endfor
            </tbody>
        </table>

        <table class="sign">
            <tr>
                <td>Président du jury :<br><span class="line" style="min-width: 170px; margin-top: 16px;"></span></td>
                <td>Membre du jury :<br><span class="line" style="min-width: 170px; margin-top: 16px;"></span></td>
                <td>Membre du jury :<br><span class="line" style="min-width: 170px; margin-top: 16px;"></span></td>
                <td style="text-align: right;">Signature et cachet :<br><span class="line" style="min-width: 170px; margin-top: 16px;"></span></td>
            </tr>
        </table>
    </div>
@endfor
</body>
</html>
