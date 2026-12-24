<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Images des cartes de licence (photos, signatures, cachets) en data URI, réduites à la
 * taille utile sur la carte. Une photo de téléphone (3 à 8 Mo) devient une vignette de
 * quelques dizaines de Ko : la page des cartes reste légère et la génération du PDF rapide.
 * Les vignettes sont gardées dans storage/app/private/cache/cartes (clé = contenu + taille).
 */
class ImageCarte
{
    /** Côté le plus long d'une photo (≈ 300 dpi pour une photo de 3 cm). */
    public const PHOTO = 420;

    /** Côté le plus long d'une signature ou d'un cachet. */
    public const SIGNATURE = 600;

    /** En dessous de ce poids, l'image est gardée telle quelle. */
    private const SMALL = 60 * 1024;

    /** @var array<string, string|null> */
    private static array $memo = [];

    /** Fichier du disque public (ou URL / data URI) → data URI réduit, sinon null. */
    public static function fromPath(?string $path, int $max = self::PHOTO): ?string
    {
        if (empty($path)) {
            return null;
        }
        if (str_starts_with($path, 'data:')) {
            return self::fromDataUri($path, $max);
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        $memoKey = 'p:' . $max . ':' . $path;
        if (array_key_exists($memoKey, self::$memo)) {
            return self::$memo[$memoKey];
        }

        $uri = null;
        try {
            $disk = Storage::disk('public');
            if ($disk->exists($path)) {
                $bytes = $disk->get($path);
                $mime = $disk->mimeType($path) ?: 'image/jpeg';
                $uri = self::reduce($bytes, $mime, $max);
            }
        } catch (\Throwable) {
            $uri = null; // placeholder de la vue
        }

        return self::$memo[$memoKey] = $uri;
    }

    /** Data URI (signature dessinée ou téléversée) → data URI réduit. */
    public static function fromDataUri(?string $uri, int $max = self::SIGNATURE): ?string
    {
        if (empty($uri) || strlen($uri) <= self::SMALL * 4 / 3) {
            return $uri ?: null;
        }

        $memoKey = 'd:' . $max . ':' . md5($uri);
        if (array_key_exists($memoKey, self::$memo)) {
            return self::$memo[$memoKey];
        }

        if (! preg_match('#^data:([\w/+.-]+);base64,#', $uri, $m)) {
            return self::$memo[$memoKey] = $uri;
        }
        $bytes = base64_decode(substr($uri, strlen($m[0])), true);

        return self::$memo[$memoKey] = $bytes === false ? $uri : self::reduce($bytes, $m[1], $max);
    }

    private static function reduce(string $bytes, string $mime, int $max): string
    {
        $original = 'data:' . $mime . ';base64,' . base64_encode($bytes);
        if (! function_exists('imagecreatefromstring') || ! str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') {
            return $original;
        }

        $trim = $max === self::SIGNATURE; // signatures et cachets : recadrés sur le tracé
        $key = 'cache/cartes/' . sha1($bytes) . '-' . $max . ($trim ? '-t' : '');
        $cache = Storage::disk('local');
        foreach (['jpg' => 'image/jpeg', 'png' => 'image/png'] as $ext => $type) {
            if ($cache->exists($key . '.' . $ext)) {
                return 'data:' . $type . ';base64,' . base64_encode($cache->get($key . '.' . $ext));
            }
        }

        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return $original;
        }
        $img = self::orient($img, $bytes, $mime);

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $max / max($w, $h));
        if ($scale >= 1 && strlen($bytes) <= self::SMALL && ! $trim) {
            return $original;
        }

        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        // Transparence conservée pour les signatures et cachets (PNG, WebP, GIF).
        $alpha = $mime !== 'image/jpeg';
        $out = imagecreatetruecolor($nw, $nh);
        if ($alpha) {
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        }
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if ($trim) {
            $out = self::trim($out, $alpha);
        }

        ob_start();
        $alpha ? imagepng($out, null, 9) : imagejpeg($out, null, 85);
        $small = (string) ob_get_clean();

        if ($small === '' || (! $trim && strlen($small) >= strlen($bytes))) {
            return $original;
        }

        try {
            $cache->put($key . ($alpha ? '.png' : '.jpg'), $small);
        } catch (\Throwable) {
            // Cache facultatif.
        }

        return 'data:' . ($alpha ? 'image/png' : 'image/jpeg') . ';base64,' . base64_encode($small);
    }

    /**
     * Recadre une signature ou un cachet sur son tracé : une image téléversée avec de grandes
     * marges vides devenait minuscule dans une petite case (signature du DTN sur le verso).
     * Pixel « vide » : transparent, ou presque blanc pour une image sans transparence.
     */
    private static function trim(\GdImage $img, bool $alpha): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $a = ($c >> 24) & 0x7F;
                $lum = ((($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF)) / 3;
                if (($alpha && $a > 100) || $lum > 215) {
                    continue;
                }
                $minX = min($minX, $x); $maxX = max($maxX, $x);
                $minY = min($minY, $y); $maxY = max($maxY, $y);
            }
        }
        if ($maxX < 0) {
            return $img; // rien de tracé : l'image reste telle quelle
        }
        $pad = 2;
        $minX = max(0, $minX - $pad); $minY = max(0, $minY - $pad);
        $cw = min($w, $maxX + $pad + 1) - $minX;
        $ch = min($h, $maxY + $pad + 1) - $minY;
        if ($cw >= $w - 2 && $ch >= $h - 2) {
            return $img;
        }
        $out = imagecreatetruecolor($cw, $ch);
        if ($alpha) {
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        }
        imagecopy($out, $img, 0, 0, $minX, $minY, $cw, $ch);

        return $out;
    }

    /** Redresse une photo de téléphone selon son orientation EXIF (perdue au redimensionnement). */
    private static function orient(\GdImage $img, string $bytes, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $img;
        }
        try {
            $stream = fopen('php://memory', 'r+b');
            fwrite($stream, $bytes);
            rewind($stream);
            $exif = @exif_read_data($stream);
            fclose($stream);
        } catch (\Throwable) {
            $exif = false;
        }
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $img;
        }
        return imagerotate($img, $angle, 0) ?: $img;
    }
}
