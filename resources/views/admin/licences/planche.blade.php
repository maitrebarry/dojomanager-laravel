<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planche des licences</title>
    <style>
        /* Sans ceci, les navigateurs suppriment par défaut les couleurs de fond à
           l'impression/export PDF (économie d'encre) — ce qui fait disparaître le
           drapeau malien (fond coloré, pas une image) et les autres aplats du visuel. */
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; color-adjust: exact; }

        body { margin: 0; background: #eef2f7; padding: 10mm 0; }

        .sheet-actions {
            width: 194mm; margin: 0 auto 6mm; display: flex; gap: 8px;
            justify-content: center; align-items: center; flex-wrap: wrap; font-family: Arial, sans-serif;
        }
        .sheet-actions button {
            border: 0; border-radius: 6px; padding: 8px 14px;
            background: #0f5132; color: #fff; font-weight: 700; cursor: pointer;
        }
        .sheet-actions .btn-close { background: #6b7280; }
        .sheet-actions .model-pick { font-size: 13px; font-weight: 700; color: #374151; display: flex; align-items: center; gap: 6px; }
        .sheet-actions .model-pick select { padding: 7px 8px; border-radius: 6px; border: 1px solid #cbd5e1; font-weight: 700; }
        .sheet-actions .btn-pdf { background: #1d4ed8; }
        .sheet-actions button:disabled { opacity: .6; cursor: wait; }

        @media print {
            body { padding: 0; background: #fff; }
            .sheet-actions { display: none; }
        }

        /* ---- Copie fidèle de _sheet_content.blade.php (licence_regionale_tkd) ---- */
        .sheet-document { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; color: #111827; }

        .print-page {
            width: 194mm; min-height: 281mm; margin: 0 auto;
            page-break-after: always; box-sizing: border-box;
        }
        .print-page:last-child { page-break-after: auto; }

        .page-title { height: 8mm; line-height: 8mm; color: #6b7280; font-size: 3mm; font-weight: 800; text-align: center; }

        .cards-grid { width: 190mm; margin: 0 auto; border-collapse: separate; border-spacing: 6mm 12mm; table-layout: fixed; }
        .cards-grid td { width: 86mm; height: 54mm; padding: 0; vertical-align: top; }

        /* Traits de coupe (recto seulement) : repères aux 4 coins de chaque carte, dans
           l'espace entre les cartes, alignés sur le bord de coupe. */
        .card-slot { position: relative; width: 86mm; height: 54mm; box-sizing: border-box; }
        .crop { position: absolute; width: 0; height: 0; }
        .crop::before, .crop::after { content: ""; position: absolute; background: #111827; }
        .crop::before { top: -.075mm; width: 3mm; height: .15mm; }
        .crop::after { left: -.075mm; width: .15mm; height: 3mm; }
        .crop.tl { left: 0; top: 0; }
        .crop.tr { left: 100%; top: 0; }
        .crop.bl { left: 0; top: 100%; }
        .crop.br { left: 100%; top: 100%; }
        .crop.tl::before, .crop.bl::before { right: .8mm; }
        .crop.tr::before, .crop.br::before { left: .8mm; }
        .crop.tl::after, .crop.tr::after { bottom: .8mm; }
        .crop.bl::after, .crop.br::after { top: .8mm; }

        /* ================= Cartes de salle (86×54mm) =================
           Une carte de CLUB : le nom de la salle et son maître en avant, la ligue en petit.
           Volontairement différente de la licence régionale (ministère, République, drapeau).
           Verso sans fond ni cadre, contenu à 6mm des bords : le décalage recto/verso de
           l'imprimante (~5mm) reste invisible. */
        .card-box { width: 86mm; height: 54mm; box-sizing: border-box; position: relative; overflow: hidden; }
        .card-box > * { position: absolute; }
        .ellipsis { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        /* Logo de la discipline (ou initiales) dans un disque blanc. */

        .card-photo { overflow: hidden; background: #e5e7eb; display: flex; align-items: center; justify-content: center; color: #6b7280; font-weight: 900; font-size: 5mm; }
        .card-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }

        /* Verso commun : titre, tableau des grades, signature du maître. */
        .back-title { left: 6mm; right: 6mm; top: 2mm; text-align: center; line-height: 1; }
        .back-table-wrap { left: 6mm; right: 6mm; top: 6.6mm; }
        .back-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-family: DejaVu Sans, Arial, sans-serif; }
        .back-table th, .back-table td { box-sizing: border-box; padding: 0 .7mm; line-height: 1; vertical-align: middle; white-space: nowrap; overflow: hidden; }
        .back-table th { height: 3.4mm; font-size: 1.5mm; font-weight: 800; text-transform: uppercase; letter-spacing: .1mm; }
        .back-table td { height: var(--grade-row); font-size: 2mm; font-weight: 700; }
        .back-table th:nth-child(1), .back-table td:nth-child(1) { width: 22%; }
        .back-table th:nth-child(2), .back-table td:nth-child(2) { width: 25%; text-align: center; }
        .back-table th:nth-child(3), .back-table td:nth-child(3) { width: 53%; }
        .back-sig { display: flex; align-items: center; gap: .6mm; height: calc(var(--grade-row) - .3mm); overflow: hidden; }
        .back-sig img { height: 100%; max-width: 12mm; flex: none; object-fit: contain; display: block; }
        .back-sig span { min-width: 0; overflow: hidden; text-overflow: ellipsis; font-size: 1.35mm; font-weight: 700; text-transform: uppercase; }
        .back-foot { left: 6mm; right: 6mm; bottom: 1.6mm; height: 5.8mm; text-align: center; color: #4b5563; font-size: 1.55mm; font-weight: 800; }
        .back-foot img { height: 3.8mm; max-width: 34mm; object-fit: contain; display: block; margin: 0 auto .2mm; }
        .back-foot span { display: block; line-height: 1.05; text-transform: uppercase; }

        /* Éléments du recto, placés par chaque modèle. */
        .front .fond { left: 0; top: 0; width: 100%; height: 100%; }
        .front .side-label, .front .motto { display: none; }
        .front .club small { display: block; font-size: 1.4mm; letter-spacing: .4mm; font-weight: 800; text-transform: uppercase; }
        .front .club strong { display: block; font-size: 3.3mm; line-height: 1.15; font-weight: 900; letter-spacing: .15mm; }
        .front .club em { display: block; font-style: normal; font-size: 1.5mm; font-weight: 600; }
        .club-logo { border-radius: 50%; background: #fff; overflow: hidden; display: flex; align-items: center; justify-content: center; }
        .club-logo img { width: 100%; height: 100%; object-fit: cover; mix-blend-mode: multiply; }
        .club-logo b { font-size: 2.4mm; font-weight: 900; color: var(--c1); }
        .front .card-photo { width: 17mm; height: 21.5mm; border-radius: 1.6mm; }
        .front .ident span { display: block; font-size: 2.3mm; font-weight: 700; }
        .front .ident strong { display: block; font-size: 3.6mm; line-height: 1.05; font-weight: 900; letter-spacing: .1mm; }
        .front .grade-pill { max-width: 36mm; padding: .45mm 1.8mm; border-radius: 3mm; font-size: 1.75mm; font-weight: 900; text-transform: uppercase; letter-spacing: .1mm; }
        .front .infos { width: 38mm; }
        .front .infos div { display: flex; align-items: baseline; height: 2.8mm; }
        .front .infos label { width: 10.5mm; flex: none; font-size: 1.3mm; font-weight: 800; text-transform: uppercase; letter-spacing: .1mm; }
        .front .infos b { min-width: 0; font-size: 1.85mm; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .front .maitre { width: 20mm; text-align: center; }
        .front .maitre img { display: block; max-width: 18mm; height: 6.5mm; object-fit: contain; margin: 0 auto .3mm; }
        .front .maitre span { display: block; font-size: 1.3mm; font-weight: 700; text-transform: uppercase; letter-spacing: .2mm; }
        .front .maitre b { display: block; font-size: 1.6mm; font-weight: 900; }
        .front .ref { font-size: 1.7mm; font-weight: 900; letter-spacing: .3mm; }

        /* ---------- Élégant : vert nuit et or, corps blanc fermé par une vague ---------- */
        .m-elegant .front { border-radius: 2.6mm; }
        .m-elegant .front .club-logo { left: 3mm; top: 2.2mm; width: 10.5mm; height: 10.5mm; border: .4mm solid var(--c2); }
        .m-elegant .front .club { left: 15.5mm; right: 3mm; top: 2.2mm; color: #fff; }
        .m-elegant .front .club small { color: var(--c2); }
        .m-elegant .front .club em { color: #e9d9a0; }
        .m-elegant .front .card-photo { left: 4mm; top: 17mm; border: .55mm solid var(--c2); box-shadow: 0 .4mm 1mm rgba(0,0,0,.2); }
        .m-elegant .front .ident { left: 24mm; right: 24mm; top: 16.6mm; }
        .m-elegant .front .ident span { color: #374151; }
        .m-elegant .front .ident strong { color: var(--c1); }
        .m-elegant .front .grade-pill { left: 24mm; top: 24.6mm; background: var(--c1); color: #f3d77a; }
        .m-elegant .front .infos { left: 24mm; top: 28.8mm; }
        .m-elegant .front .infos label { color: #6b7280; }
        .m-elegant .front .infos b { color: #111827; }
        .m-elegant .front .maitre { right: 3.5mm; top: 25mm; color: var(--c1); }
        .m-elegant .front .maitre span { color: #6b7280; }
        .m-elegant .front .ref { left: 4mm; top: 48.6mm; color: var(--c2); }
        .m-elegant .front .motto { display: block; right: 4mm; top: 48.9mm; font-size: 1.4mm; font-style: italic; font-weight: 600; color: #e9d9a0; }

        /* ---------- Vagues : blanc, vagues vertes et filet or ---------- */
        .m-vagues .front { border-radius: 2.6mm; border: .2mm solid #d1d5db; }
        .m-vagues .front .club-logo { left: 3mm; top: 2.4mm; width: 9.5mm; height: 9.5mm; border: .3mm solid #e5e7eb; }
        .m-vagues .front .club { left: 14.5mm; right: 18mm; top: 2.4mm; }
        .m-vagues .front .club small { color: #8a6d12; }
        .m-vagues .front .club strong { color: var(--c1); }
        .m-vagues .front .club em { color: #6b7280; }
        .m-vagues .front .card-photo { left: 4mm; top: 15.5mm; border: .7mm solid #fff; box-shadow: 0 .4mm 1.2mm rgba(0,0,0,.25); }
        .m-vagues .front .ident { left: 24mm; right: 24mm; top: 15mm; }
        .m-vagues .front .ident span { color: #374151; }
        .m-vagues .front .ident strong { color: var(--c1); }
        .m-vagues .front .grade-pill { left: 24mm; top: 23mm; background: var(--c2); color: #1f2937; }
        .m-vagues .front .infos { left: 24mm; top: 27.2mm; }
        .m-vagues .front .infos label { color: #6b7280; }
        .m-vagues .front .infos b { color: #111827; }
        .m-vagues .front .maitre { right: 3.5mm; top: 27mm; color: var(--c1); }
        .m-vagues .front .maitre span { color: #6b7280; }
        .m-vagues .front .ref { left: 4mm; top: 48.4mm; color: #fff; }

        /* ---------- Prestige : noir et or ---------- */
        .m-prestige .front { border-radius: 2.6mm; color: #f9fafb; }
        .m-prestige .front .club-logo { left: 5mm; top: 4.2mm; width: 10.5mm; height: 10.5mm; border: .45mm solid var(--c2); }
        .m-prestige .front .club { left: 17.5mm; right: 5mm; top: 4.4mm; }
        .m-prestige .front .club small { color: var(--c2); }
        .m-prestige .front .club strong { color: #f3d77a; }
        .m-prestige .front .club em { color: #d1d5db; }
        .m-prestige .front .card-photo { left: 5mm; top: 18.5mm; width: 16.5mm; height: 21mm; border: .5mm solid var(--c2); }
        .m-prestige .front .ident { left: 24mm; right: 25mm; top: 18mm; }
        .m-prestige .front .ident span { color: #e5e7eb; }
        .m-prestige .front .ident strong { color: #f3d77a; }
        .m-prestige .front .grade-pill { left: 24mm; top: 26mm; border: .3mm solid var(--c2); color: #f3d77a; }
        .m-prestige .front .infos { left: 24mm; top: 30.2mm; }
        .m-prestige .front .infos label { color: #9ca3af; }
        .m-prestige .front .infos b { color: #f9fafb; }
        .m-prestige .front .maitre { right: 5mm; top: 22mm; color: #f3d77a; }
        .m-prestige .front .maitre img { background: #fff; border-radius: 1mm; padding: .3mm; box-sizing: border-box; }
        .m-prestige .front .maitre span { color: #9ca3af; }
        .m-prestige .front .ref { left: 5mm; top: 43.6mm; color: var(--c2); }
        .m-prestige .front .motto { display: block; right: 5mm; top: 43.9mm; font-size: 1.4mm; font-style: italic; color: #d1d5db; }

        /* ---------- Moderne : blanc, colonne verte, photo à droite ---------- */
        .m-moderne .front { border-radius: 2.6mm; border: .2mm solid #d1d5db; }
        .m-moderne .front .side-label { display: flex; left: 0; top: 0; bottom: 0; width: 7mm; align-items: center; justify-content: center; }
        .m-moderne .front .side-label { writing-mode: vertical-rl; transform: rotate(180deg); color: #fff; font-size: 2mm; font-weight: 900; letter-spacing: .8mm; }
        .m-moderne .front .club-logo { right: 3mm; top: 2mm; width: 9mm; height: 9mm; border: .3mm solid #e5e7eb; }
        .m-moderne .front .club { left: 10mm; right: 14mm; top: 2.4mm; padding-bottom: .9mm; border-bottom: .35mm solid var(--c2); }
        .m-moderne .front .club small { color: var(--c1); }
        .m-moderne .front .club strong { color: #111827; }
        .m-moderne .front .club em { color: #6b7280; }
        .m-moderne .front .card-photo { right: 3mm; top: 15mm; width: 17.5mm; height: 22mm; border: .3mm solid #d1d5db; }
        .m-moderne .front .ref { right: 3mm; top: 37.8mm; width: 17.5mm; text-align: center; font-size: 1.45mm; color: #6b7280; }
        .m-moderne .front .ident { left: 10mm; right: 23mm; top: 15mm; }
        .m-moderne .front .ident span { color: #374151; }
        .m-moderne .front .ident strong { color: var(--c1); }
        .m-moderne .front .grade-pill { left: 10mm; top: 23mm; background: var(--c2); color: #1f2937; }
        .m-moderne .front .infos { left: 10mm; right: 23mm; width: auto; top: 27.2mm; }
        .m-moderne .front .infos div { border-bottom: .15mm dashed #d1d5db; height: 3.1mm; align-items: center; }
        .m-moderne .front .infos label { color: #6b7280; }
        .m-moderne .front .maitre { left: 10mm; right: 23mm; width: auto; bottom: 1.6mm; display: flex; align-items: center; gap: 1mm; text-align: left; color: var(--c1); }
        .m-moderne .front .maitre img { height: 4mm; max-width: 12mm; margin: 0; }
        .m-moderne .front .maitre span { color: #6b7280; }

        /* ---------- Versos ---------- */
        .back .back-ref, .back .back-owner { top: 2.5mm; width: 20mm; font-size: 1.55mm; font-weight: 800; color: #4b5563; line-height: 1; }
        .back .back-ref { left: 6mm; }
        .back .back-owner { right: 6mm; text-align: right; color: #111827; }
        .m-moderne .back .back-ref { display: none; }
        .m-moderne .back .back-owner { width: 40mm; }
        .back .back-title { font-size: 3.2mm; font-weight: 900; letter-spacing: .6mm; display: flex; align-items: center; justify-content: center; gap: 1.5mm; }
        .back .back-title small { display: inline-block; width: 9mm; height: .4mm; }
        .m-elegant .back .back-title, .m-vagues .back .back-title { color: var(--c1); font-family: Georgia, "Times New Roman", serif; }
        .m-elegant .back .back-title small, .m-vagues .back .back-title small, .m-prestige .back .back-title small { background: var(--c2); }
        .m-elegant .back .back-table th, .m-vagues .back .back-table th { background: var(--c1); color: #fff; border: .2mm solid var(--c1); }
        .m-elegant .back .back-table th { color: #f3d77a; }
        .m-elegant .back .back-table td, .m-vagues .back .back-table td { border: .2mm solid rgba(15, 81, 50, .4); }
        .m-elegant .back .back-table tr:nth-child(even) td { background: #f6f1df; }
        .m-vagues .back .back-table tr:nth-child(even) td { background: #eef6f1; }
        .m-elegant .back .back-table td:first-child, .m-vagues .back .back-table td:first-child { color: var(--c1); font-weight: 900; }
        .m-prestige .back .back-title { color: #111; font-family: Georgia, "Times New Roman", serif; }
        .m-prestige .back .back-table th { background: #141414; color: #f3d77a; border: .2mm solid #141414; }
        .m-prestige .back .back-table td { border: .2mm solid rgba(20, 20, 20, .45); }
        .m-prestige .back .back-table tr:nth-child(even) td { background: #f7f3e6; }
        .m-prestige .back .back-table td:first-child { font-weight: 900; }
        .m-moderne .back .back-title { justify-content: flex-start; color: #111827; font-size: 2.9mm; }
        .m-moderne .back .back-title small:first-child { width: 5mm; height: 1.2mm; border-radius: .6mm; background: var(--c1); }
        .m-moderne .back .back-title small:last-child { display: none; }
        .m-moderne .back .back-table th { color: #6b7280; border-bottom: .3mm solid var(--c1); text-align: left; }
        .m-moderne .back .back-table td { border-bottom: .15mm solid #d1d5db; }
        .m-moderne .back .back-table td:first-child { font-weight: 900; }

        .empty-sheet { padding-top: 80mm; text-align: center; color: #6b7280; font-weight: 800; }

        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            body { margin: 0; background: #fff; }
            .page-title { color: #9ca3af; }
        }
        @media screen and (max-width: 767.98px) {
            .sheet-document { width: 194mm; max-width: none; zoom: .48; margin-left: auto; margin-right: auto; }
        }
        @media screen and (max-width: 380px) { .sheet-document { zoom: .42; } }
    </style>
</head>
@php
    // 6 cartes par feuille (3 rangées de 2) : plus d'espace entre les rangées pour la coupe.
    $chunks = collect($cards)->chunk(6);
    $logoPath = public_path('images/legacy-taekwondo-logo.jpg');
    $logoSrc = file_exists($logoPath) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoPath)) : null;
    $decor = \App\Support\DecorLicence::recto($modele);
    $couleurs = \App\Support\DecorLicence::COULEURS[$modele];
@endphp
<body>
    <div class="sheet-actions" @if($embed ?? false) style="display: none;" @endif>
        <label class="model-pick">Modèle de carte
            <select onchange="var u = new URL(location.href); u.searchParams.set('modele', this.value); location.href = u.toString();">
                @foreach($modeles as $m)
                    <option value="{{ $m }}" @selected($m === $modele)>{{ ['elegant' => 'Élégant', 'vagues' => 'Vagues', 'prestige' => 'Prestige', 'moderne' => 'Moderne'][$m] ?? $m }}</option>
                @endforeach
            </select>
        </label>
        <button type="button" onclick="window.print()">🖨️ Imprimer la planche</button>
        <button type="button" class="btn-pdf" id="btn-pdf">📄 Télécharger le PDF</button>
        <button type="button" class="btn-close" onclick="window.close()">✖ Fermer</button>
    </div>

    @if(!empty($unpaid) && count($unpaid) && !($embed ?? false))
        <div class="sheet-actions" style="display: block; background: #fff3cd; color: #664d03; border: 1px solid #ffda6a; border-radius: 6px; padding: 8px 12px; font-size: 13px;">
            <strong>{{ __('messages.cartes_salle.unpaid_skipped', ['count' => count($unpaid)]) }}</strong>
            {{ collect($unpaid)->implode(', ') }}.
            <a href="{{ $unpaidPayUrl }}" style="color: #664d03; font-weight: 700;">{{ __('messages.licences_regionales.pay_them') }}</a>
        </div>
    @endif

    <div class="sheet-document m-{{ $modele }}" style="--primary: {{ $couleurs[0] }}; --secondary: {{ $couleurs[1] }}; --c1: {{ $couleurs[0] }}; --c2: {{ $couleurs[1] }};">
        @forelse($chunks as $chunkIndex => $chunk)
            {{-- RECTO --}}
            <section class="print-page" data-card-page data-title="Planche {{ $chunkIndex + 1 }} · Recto" data-names="{{ $chunk->map(fn ($c) => $c['prenom'] . ' ' . mb_strtoupper($c['nom']))->implode(', ') }}">
                <div class="page-title">RECTO - Planche {{ $chunkIndex + 1 }} · Taille réelle 100 % · Recto-verso bord long · Couper suivant ces repères</div>
                <table class="cards-grid">
                    @foreach($chunk->chunk(2) as $row)
                        <tr>
                            @foreach($row as $c)
                                <td><div class="card-slot"><i class="crop tl"></i><i class="crop tr"></i><i class="crop bl"></i><i class="crop br"></i>
                                    @include('admin.licences.planche._recto', ['c' => $c])
                                </div></td>
                            @endforeach
                            @for($i = $row->count(); $i < 2; $i++)<td></td>@endfor
                        </tr>
                    @endforeach
                </table>
            </section>

            {{-- VERSO --}}
            <section class="print-page" data-card-page data-title="Planche {{ $chunkIndex + 1 }} · Verso" data-names="{{ $chunk->map(fn ($c) => $c['prenom'] . ' ' . mb_strtoupper($c['nom']))->implode(', ') }}">
                <div class="page-title">VERSO - Planche {{ $chunkIndex + 1 }}</div>
                {{-- Colonnes inversées : une fois la feuille retournée (bord long), la carte
                     de gauche du recto se trouve à droite au verso. --}}
                <table class="cards-grid">
                    @foreach($chunk->chunk(2) as $row)
                        <tr>
                            @for($i = $row->count(); $i < 2; $i++)<td></td>@endfor
                            @foreach($row->reverse() as $c)
                                <td>
                                    @include('admin.licences.planche._verso', ['c' => $c])
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </section>
        @empty
            <section class="print-page"><div class="empty-sheet">Aucune carte à imprimer.</div></section>
        @endforelse
    </div>

    @include('admin.licences._export')
    <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
    <script>
        // PDF direct, sans passer par la boîte d'impression : chaque page est capturée puis
        // posée sur une page A4 avec la même marge de 8mm que l'impression, donc les
        // cartes gardent exactement leur taille (86×54mm) et leur place recto/verso.
        function buildPlanchePdf() {
            var doc = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
            var sheet = document.querySelector('.sheet-document');
            var pages = Array.prototype.slice.call(document.querySelectorAll('.print-page'));
            sheet.style.zoom = '1'; // annule le zoom d'affichage sur téléphone

            return pages.reduce(function (chain, page, index) {
                return chain.then(function () {
                    return htmlToImage.toJpeg(page, { pixelRatio: 3, quality: 0.95, backgroundColor: '#ffffff', style: { margin: '0' } });
                }).then(function (img) {
                    if (index > 0) { doc.addPage(); }
                    doc.addImage(img, 'JPEG', 8, 8, 194, 194 * page.offsetHeight / page.offsetWidth);
                });
            }, Promise.resolve()).then(function () {
                sheet.style.zoom = '';
                return doc;
            }, function (error) {
                sheet.style.zoom = '';
                throw error;
            });
        }

        document.getElementById('btn-pdf').addEventListener('click', function () {
            var button = this;
            var label = button.textContent;
            button.disabled = true;
            button.textContent = '⏳ Création du PDF…';
            buildPlanchePdf().then(function (doc) {
                doc.save('planche-licences.pdf');
            }).catch(function () {
                alert('Impossible de créer le PDF. Vérifiez la connexion internet puis réessayez.');
            }).then(function () {
                button.disabled = false;
                button.textContent = label;
            });
        });

        @unless($embed ?? false)
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });
        @endunless
    </script>
</body>
</html>
