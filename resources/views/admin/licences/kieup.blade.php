<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $meta['document_title'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }

        /* Sans ceci, les navigateurs suppriment par défaut les couleurs de fond à
           l'impression/export PDF (économie d'encre) — ce qui viderait les aplats de
           couleur du visuel (cadres, bandeaux). */
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; color-adjust: exact; }

        body { margin: 0; background: #e9edf2; color: #1f2933; font-family: DejaVu Serif, "Times New Roman", serif; }

        .toolbar {
            width: 194mm; margin: 6mm auto; display: flex; gap: 8px; justify-content: center;
            font-family: DejaVu Sans, Arial, sans-serif;
        }
        .toolbar button { border: 0; border-radius: 6px; padding: 8px 14px; background: #374151; color: #fff; font-weight: 700; cursor: pointer; }
        .toolbar .btn-print { background: #0f5132; }

        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
        }

        /* ---- Copie fidèle de legacy-kieup-mockup-pdf.blade.php (licence_regionale_tkd) ---- */
        .mockup-page {
            width: 194mm; min-height: 265mm; box-sizing: border-box;
            margin: 0 auto; page-break-after: always; padding-top: 3mm; background: #fff;
        }
        .mockup-page:last-child { page-break-after: auto; }

        .mockup-title { margin-bottom: 3mm; text-align: center; font-family: DejaVu Sans, Arial, sans-serif; font-size: 3mm; font-weight: 800; color: #4b5563; }

        .legacy-card {
            width: 184mm; height: 120mm; margin: 0 auto 3mm; position: relative;
            border: .75mm double #374151; box-sizing: border-box; background: #fbfaf2;
        }
        .legacy-card:before {
            content: ""; position: absolute; top: 0; bottom: 0; left: 50%;
            border-left: .35mm solid #9ca3af; z-index: 3;
        }
        /* Ceinture noire (grade DAN) : carte blanche ; les disciples gardent la carte crème. */
        .legacy-card.black-belt { background: #fff; }

        .panel { position: absolute; top: 3.5mm; bottom: 3.5mm; width: 86mm; }
        .panel-left { left: 4mm; }
        .panel-right { right: 4mm; }

        .photo-box {
            position: absolute; left: 5mm; top: 3mm; width: 44mm; height: 42mm;
            border: .45mm solid #374151; background: #f3f4f6; text-align: center; line-height: 42mm;
            font-family: DejaVu Sans, Arial, sans-serif; font-size: 3.5mm; font-weight: 700; color: #6b7280;
            overflow: hidden;
        }
        .photo-box img { width: 100%; height: 100%; object-fit: cover; display: block; }

        .identity-lines { position: absolute; left: 4mm; right: 3mm; top: 47mm; font-size: 2.9mm; line-height: 6mm; font-weight: 700; }
        /* Une ligne par information : jamais de retour à la ligne qui ferait sortir « Tél » de la carte.
           La valeur prend la place laissée par son libellé ; trop longue, seule sa fin est coupée (…). */
        .identity-lines div { position: relative; min-height: 5.8mm; display: flex; align-items: baseline; white-space: nowrap; overflow: hidden; }
        .identity-lines span {
            display: block; flex: 0 1 auto; min-width: min(46mm, 100%); margin-left: 1mm;
            border-bottom: .35mm dotted #4b5563; font-weight: 800; overflow: hidden; text-overflow: ellipsis;
        }
        .identity-lines .short { min-width: min(18mm, 100%); }
        .identity-lines .wide { min-width: min(58mm, 100%); }
        .identity-lines .tight { font-size: 2.35mm; }
        .identity-lines .tighter { font-size: 2mm; }
        .identity-lines .tightest { font-size: 1.7mm; }

        .grade-title { text-align: center; font-size: 6.8mm; line-height: 1; font-weight: 800; letter-spacing: .4mm; margin-bottom: 2.2mm; }

        .grade-table { width: 82.5mm; border-collapse: collapse; table-layout: fixed; margin: 0 auto; font-size: 2.2mm; font-weight: 700; }
        .grade-table th, .grade-table td { border: .35mm solid #374151; padding: .7mm 1mm; vertical-align: middle; }
        .grade-table th { text-align: center; line-height: 1.05; }
        .grade-table td { height: 5.85mm; }
        .grade-table .rank { width: 30%; }
        .grade-table .date { width: 32%; }
        .grade-table .sign { width: 38%; }

        .president-line {
            position: absolute; left: 7mm; right: 7mm; bottom: 3mm; height: 5mm; padding-top: 1mm;
            border-top: .35mm dotted #6b7280; text-align: center; font-size: 3mm; font-weight: 800; box-sizing: border-box;
        }
        /* La signature (parfois avec le sceau dans la même image) occupe l'espace libre sous le tableau. */
        .president-line img.signature {
            position: absolute; left: 50%; bottom: 5.5mm; transform: translateX(-50%); z-index: 2;
            max-height: 17mm; max-width: 52mm; object-fit: contain; mix-blend-mode: multiply;
        }
        /* Cachet de la ligue posé en travers de la signature, le fond blanc du scan s'efface (multiply).
           Rond ou rectangulaire : il garde ses proportions dans une boîte de 38 × 22 mm au plus. */
        .president-line img.cachet {
            position: absolute; right: 1mm; bottom: 3mm; width: auto; height: auto; max-width: 38mm; max-height: 22mm; object-fit: contain;
            mix-blend-mode: multiply; opacity: .9; transform: rotate(-10deg); z-index: 1;
        }
        .grade-table .sign-cell { padding: 0 1mm; text-align: center; }
        .grade-table .sign-cell img { max-height: 5.4mm; max-width: 100%; object-fit: contain; display: block; margin: 0 auto; }

        .motto-box { position: absolute; left: 10mm; top: 1mm; width: 66mm; font-size: 3.2mm; line-height: 1.15; font-weight: 800; text-align: center; }
        .motto-box h3 { margin: 0 0 1mm; text-align: center; font-size: 4mm; }
        .motto-box ul { margin: 0; padding-left: 0; list-style-position: inside; }

        .warning { position: absolute; left: 0; right: 3mm; top: 47mm; font-size: 3.05mm; line-height: 1.24; font-weight: 800; }
        .warning h3, .warning h4, .warning p { margin: 0; }
        .warning h3 { font-size: 3.35mm; margin-bottom: 2mm; }
        .warning h4 { font-size: 3.35mm; margin-bottom: 4mm; }

        .official-block { font-size: 2.35mm; line-height: 1.12; font-weight: 800; text-align: center; }
        .official-block h3 { margin: 0; font-size: 2.35mm; line-height: 1.08; }
        .official-block p { margin: 2mm 0 0; text-align: left; font-size: 2.35mm; line-height: 1.18; }

        .large-logo { margin: 5mm auto 2.5mm; width: 62mm; height: 41mm; object-fit: contain; display: block; }

        .licence-title { text-align: center; font-size: 4.8mm; font-weight: 900; letter-spacing: .4mm; }
        .licence-number { margin-top: 3mm; text-align: center; font-size: 3.8mm; font-weight: 900; }
        .licence-number span { display: inline-block; min-width: 22mm; color: #b91c1c; letter-spacing: .8mm; }
    </style>
</head>
@php
    $motto = collect(preg_split('/\s*[-–]\s*/u', $official['motto']))->filter()->values();
    $logoPath = public_path('images/legacy-taekwondo-logo.jpg');
    $logoSrc = file_exists($logoPath) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoPath)) : null;
    // Grades du livret : liste historique en taekwondo ; ailleurs, les grades de couleur de la fédération.
    $legacyRows = ['9ème KIEUP','8ème KIEUP','7ème KIEUP','6ème KIEUP','5ème KIEUP','4ème KIEUP','3ème KIEUP','2ème KIEUP','1er KIEUP'];
    // Ceinture noire : les dan à la place des kieup (niveau 1 = 1er Dan … 9 = 9e Dan).
    $legacyDanRows = ['1er DAN','2ème DAN','3ème DAN','4ème DAN','5ème DAN','6ème DAN','7ème DAN','8ème DAN','9ème DAN'];
    $isDan = fn ($c) => ($c['grade_type'] ?? 'KEUP') === 'DAN';
    // Chaque ligne : libellé, niveau (1 = 9e Kieup … 9 = 1er Kieup) et date d'obtention connue.
    $gradeRowsFor = function ($c) use ($legacyRows, $legacyDanRows, $isDan) {
        $rows = collect($c['grade_rows'] ?? []);
        if ($c['discipline']['key'] === 'taekwondo') {
            return collect($isDan($c) ? $legacyDanRows : $legacyRows)->map(fn ($label, $i) => [
                'label' => $label, 'niveau' => $i + 1, 'date' => $rows->firstWhere('niveau', $i + 1)['date'] ?? '',
            ])->all();
        }

        return $rows->filter(fn ($r) => filled($r['label']))->values()->all()
            ?: array_fill(0, 9, ['label' => '', 'niveau' => null, 'date' => '']);
    };
    // Signature du DTN sur chaque grade jusqu'à celui du titulaire.
    $signedRow = fn ($c, $row) => !empty($c['dtn_signature']) && !empty($c['grade_niveau']) && $row['niveau'] && $row['niveau'] <= $c['grade_niveau'];
    $pairs = collect($cards)->chunk(2);
    // Texte long : police resserrée pour tenir sur une ligne.
    $fit = fn ($text, $tight, $tighter) => ($n = mb_strlen((string) $text)) > $tighter + 8 ? 'tightest' : ($n > $tighter ? 'tighter' : ($n > $tight ? 'tight' : ''));
@endphp
<body>
    <div class="toolbar" @if($embed ?? false) style="display: none;" @endif>
        <button type="button" class="btn-print" onclick="window.print()">🖨️ Imprimer</button>
        <button type="button" onclick="window.close()">✖ Fermer</button>
    </div>

    @if(!empty($unpaid) && count($unpaid) && !($embed ?? false))
        {{-- Licence régionale non payée : la carte n'est pas imprimée (bandeau masqué à l'impression). --}}
        <div class="toolbar unpaid-banner" style="display: block; background: #fff3cd; color: #664d03; border: 1px solid #ffda6a; border-radius: 6px; padding: 8px 12px; font-size: 13px;">
            <strong>{{ __('messages.licences_regionales.unpaid_skipped', ['count' => count($unpaid)]) }}</strong>
            {{ collect($unpaid)->implode(', ') }}.
            <a href="{{ $unpaidPayUrl }}" target="_blank" style="color: #664d03; font-weight: 700;">{{ __('messages.licences_regionales.pay_them') }}</a>
        </div>
    @endif

    @foreach($pairs as $pair)
        {{-- RECTO : intérieur pliable, 2 licences par page --}}
        <section class="mockup-page" data-card-page data-title="Feuille {{ $loop->iteration }} · Recto" data-names="{{ $pair->map(fn ($c) => $c['prenom'] . ' ' . mb_strtoupper($c['nom']))->implode(', ') }}">
            <div class="mockup-title">RECTO - Intérieur pliable, 2 licences par page</div>
            @foreach($pair as $c)
                <div class="legacy-card {{ $isDan($c) ? 'black-belt' : '' }}">
                    <div class="panel panel-left">
                        <div class="photo-box">
                            @if($c['photo'])<img src="{{ $c['photo'] }}" alt="Photo">@else Photo @endif
                        </div>
                        <div class="identity-lines">
                            <div>Nom : <span>{{ mb_strtoupper($c['nom']) }}</span></div>
                            <div>Prénom : <span>{{ $c['prenom'] }}</span></div>
                            <div>Date et lieu de naissance : <span class="short">{{ $c['birth_date'] }}</span></div>
                            <div>à <span class="wide {{ $fit($c['birth_place'], 30, 46) }}">{{ $c['birth_place'] }}</span></div>
                            <div>Ligue : <span class="{{ $fit($c['ligue'], 26, 44) }}">{{ $c['ligue'] }}</span></div>
                            <div>Club / Salle : <span class="{{ $fit($c['salle'], 24, 40) }}">{{ $c['salle'] }}</span></div>
                            <div>Domicile : <span class="{{ $fit($c['adresse'], 28, 44) }}">{{ $c['adresse'] }}</span></div>
                            <div>N° Mle : <span>{{ $c['reference'] }}</span></div>
                            <div>Tél : <span>{{ $c['phone'] }}</span></div>
                        </div>
                    </div>
                    <div class="panel panel-right">
                        <div class="grade-title">GRADES</div>
                        <table class="grade-table">
                            <thead>
                                <tr>
                                    <th class="rank"></th>
                                    <th class="date">Date d'obtention du Grade</th>
                                    <th class="sign">Signature du Directeur Technique Régional</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($gradeRowsFor($c) as $row)
                                    <tr>
                                        <td>{{ $row['label'] }}<br>le</td>
                                        <td>{{ $row['date'] }}</td>
                                        <td class="sign-cell">@if($signedRow($c, $row))<img src="{{ $c['dtn_signature'] }}" alt="Signature du DTN">@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="president-line">
                            @if(!empty($c['cachet']))<img class="cachet" src="{{ $c['cachet'] }}" alt="Cachet">@endif
                            @if(!empty($c['signature']))<img class="signature" src="{{ $c['signature'] }}" alt="Signature">@endif
                            {{ mb_strtoupper($c['signer']) }}
                        </div>
                    </div>
                </div>
            @endforeach
        </section>

        {{-- VERSO : extérieur pliable, 2 licences par page --}}
        <section class="mockup-page" data-card-page data-title="Feuille {{ $loop->iteration }} · Verso" data-names="{{ $pair->map(fn ($c) => $c['prenom'] . ' ' . mb_strtoupper($c['nom']))->implode(', ') }}">
            <div class="mockup-title">VERSO - Extérieur pliable, 2 licences par page</div>
            @foreach($pair as $c)
                <div class="legacy-card {{ $isDan($c) ? 'black-belt' : '' }}">
                    <div class="panel panel-left">
                        <div class="motto-box">
                            <h3>DEVISE</h3>
                            <ul>
                                @foreach($motto as $item)<li>{{ $item }}</li>@endforeach
                            </ul>
                        </div>
                        <div class="warning">
                            <h3>N'ATTAQUER JAMAIS LE PREMIER</h3>
                            <h4>ATTENTION</h4>
                            <p>Il est formellement interdit à tout pratiquant de <strong>{{ mb_strtoupper($c['discipline']['label']) }}</strong> de faire usage de ses connaissances en dehors du {{ $c['discipline']['key'] === 'taekwondo' ? 'dojang' : 'dojo' }}, pour provoquer des bagarres, sauf en cas de légitime défense.</p>
                            <p>Toute pratique du <strong>{{ mb_strtoupper($c['discipline']['label']) }}</strong> en dehors des lieux autorisés est prohibée.</p>
                        </div>
                    </div>
                    <div class="panel panel-right">
                        <div class="official-block">
                            <h3>{{ mb_strtoupper($official['ministry']) }}</h3>
                            <h3>{{ mb_strtoupper($c['federation']) }}</h3>
                            <h3>{{ mb_strtoupper($c['ligue']) }}</h3>
                            <p>
                                @if($c['region'])Région : {{ $c['region'] }}<br>@endif
                                {{ $c['ligue'] }}<br>
                                {{ $c['discipline']['label'] }}
                            </p>
                        </div>
                        @if($logoSrc && $c['discipline']['key'] === 'taekwondo')
                            <img class="large-logo" src="{{ $logoSrc }}" alt="">
                        @endif
                        <div class="licence-title">{{ $c['license_label'] }}</div>
                        <div class="licence-number">N° <span>{{ $c['reference'] }}</span> {{ mb_strtoupper($c['region'] ?: $c['ligue']) }}</div>
                    </div>
                </div>
            @endforeach
        </section>
    @endforeach

    @include('admin.licences._export')
    @unless($embed ?? false)
    <script>
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
    </script>
    @endunless
</body>
</html>
