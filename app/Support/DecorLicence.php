<?php

namespace App\Support;

/**
 * Fonds décoratifs (SVG) des cartes de licence de la salle, 86 × 54 mm (unité : 0,1 mm).
 * Courbes, vagues et filets se dessinent mal en CSS à l'impression : un SVG en image de fond
 * garde le rendu identique à l'écran, à l'impression et dans le PDF.
 */
class DecorLicence
{
    public const W = 860;
    public const H = 540;

    /** Couleurs de chaque modèle : [principale, accent]. */
    public const COULEURS = [
        'elegant' => ['#0b3d2a', '#c9a227'],
        'vagues' => ['#0f5132', '#c9a227'],
        'prestige' => ['#141414', '#c9a227'],
        'moderne' => ['#0f5132', '#c9a227'],
    ];

    public static function recto(string $modele): string
    {
        [$c1, $c2] = self::COULEURS[$modele] ?? self::COULEURS['elegant'];
        $w = self::W;
        $h = self::H;

        $corps = match ($modele) {
            // Bandeau vert nuit, corps blanc fermé par une vague, double filet or (cf. KalanNet « Élégant »).
            'elegant' => self::rect(0, 0, $w, $h, $c1)
                . self::filigraneLignes($w, 150, '#ffffff', 0.05)
                . '<path d="M0,150 L860,150 L860,420 C640,465 330,392 0,458 Z" fill="#ffffff"/>'
                . '<path d="M0,458 C330,392 640,465 860,420" fill="none" stroke="' . $c2 . '" stroke-width="9"/>'
                . '<path d="M0,490 C300,428 600,503 860,452" fill="none" stroke="' . $c2 . '" stroke-width="3"/>'
                . '<line x1="0" y1="150" x2="860" y2="150" stroke="' . $c2 . '" stroke-width="6"/>',
            // Blanc, vague claire en haut à droite, vagues vertes et filet or en bas à gauche.
            'vagues' => self::rect(0, 0, $w, $h, '#ffffff')
                . '<path d="M860,0 L430,0 C580,45 740,120 860,230 Z" fill="' . self::eclaircir($c1, 0.88) . '"/>'
                . '<path d="M490,0 C630,52 770,128 860,205" fill="none" stroke="' . self::eclaircir($c2, 0.3) . '" stroke-width="5"/>'
                . '<path d="M0,330 C160,425 300,498 420,540 L0,540 Z" fill="' . $c1 . '"/>'
                . '<path d="M0,298 C170,402 320,492 460,540" fill="none" stroke="' . $c2 . '" stroke-width="10"/>'
                . '<path d="M0,412 C112,470 205,515 268,540 L0,540 Z" fill="' . self::assombrir($c1, 0.3) . '"/>'
                . '<path d="M860,540 L860,470 C780,500 700,520 610,540 Z" fill="' . self::eclaircir($c1, 0.8) . '"/>',
            // Noir et or : dégradé profond, rayons dorés discrets, double cadre or.
            'prestige' => '<defs><radialGradient id="g" cx="30%" cy="35%" r="85%"><stop offset="0" stop-color="#2b2b2b"/><stop offset="1" stop-color="' . $c1 . '"/></radialGradient></defs>'
                . self::rect(0, 0, $w, $h, 'url(#g)')
                . self::filigraneLignes($w, $h, $c2, 0.06)
                . '<rect x="16" y="16" width="828" height="508" rx="22" fill="none" stroke="' . $c2 . '" stroke-width="5"/>'
                . '<rect x="30" y="30" width="800" height="480" rx="14" fill="none" stroke="' . $c2 . '" stroke-width="1.5" stroke-opacity=".7"/>'
                . self::coins($c2)
                . '<line x1="230" y1="160" x2="805" y2="160" stroke="' . $c2 . '" stroke-width="2.5"/>',
            // Blanc, colonne verte à gauche.
            default => self::rect(0, 0, $w, $h, '#ffffff')
                . self::rect(0, 0, 70, $h, $c1)
                . self::rect(0, 60, 70, 12, $c2) . self::rect(0, $h - 72, 70, 12, $c2)
                . '<path d="M860,540 L860,440 C800,490 720,520 640,540 Z" fill="' . self::eclaircir($c1, 0.9) . '"/>',
        };

        return 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">' . $corps . '</svg>'
        );
    }

    private static function rect(int $x, int $y, int $w, int $h, string $c): string
    {
        return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" fill="' . $c . '"/>';
    }

    /** Fines diagonales en filigrane. */
    private static function filigraneLignes(int $w, int $h, string $c, float $opacity): string
    {
        $out = '';
        for ($x = -$h; $x < $w; $x += 26) {
            $out .= '<line x1="' . $x . '" y1="' . $h . '" x2="' . ($x + $h) . '" y2="0" stroke="' . $c . '" stroke-opacity="' . $opacity . '" stroke-width="2"/>';
        }

        return $out;
    }

    /** Ornements dorés aux quatre coins (cadre « prestige »). */
    private static function coins(string $c): string
    {
        $out = '';
        foreach ([[44, 44, 1, 1], [816, 44, -1, 1], [44, 496, 1, -1], [816, 496, -1, -1]] as [$x, $y, $sx, $sy]) {
            $out .= sprintf('<path d="M%d,%d l%d,0 M%d,%d l0,%d" stroke="%s" stroke-width="4" stroke-linecap="round"/>', $x, $y, 34 * $sx, $x, $y, 34 * $sy, $c);
            $out .= sprintf('<circle cx="%d" cy="%d" r="5" fill="%s"/>', $x + 8 * $sx, $y + 8 * $sy, $c);
        }

        return $out;
    }

    public static function eclaircir(string $hex, float $p): string
    {
        return self::melange($hex, 255, $p);
    }

    public static function assombrir(string $hex, float $p): string
    {
        return self::melange($hex, 0, $p);
    }

    private static function melange(string $hex, int $vers, float $p): string
    {
        $hex = ltrim($hex, '#');
        $rgb = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);

        return '#' . implode('', array_map(fn ($v) => str_pad(dechex((int) round($v + ($vers - $v) * $p)), 2, '0', STR_PAD_LEFT), $rgb));
    }
}
