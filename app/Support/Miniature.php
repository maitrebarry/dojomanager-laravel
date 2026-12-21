<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Miniature d'une photo (vignette des listes) : une photo de tablette pèse souvent plusieurs
 * Mo, alors qu'une vignette de 38 px n'en a besoin que de quelques Ko. La miniature est
 * fabriquée au premier affichage, gardée sur le disque public (miniatures/), puis servie
 * directement les fois suivantes.
 */
class Miniature
{
    public const SIZE = 160;

    /** URL de la miniature d'une photo du disque public ; une URL externe est rendue telle quelle. */
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }
        if (preg_match('#^https?://#', $path)) {
            return $path;
        }
        $mini = self::path($path);

        return Storage::disk('public')->exists($mini)
            ? Storage::disk('public')->url($mini)
            : route('admin.miniature', ['p' => $path]);
    }

    /** Chemin de la miniature (le nom change si la photo change de nom, donc à chaque nouvelle photo). */
    public static function path(string $path): string
    {
        return 'miniatures/' . sha1($path) . '.jpg';
    }

    /** Fabrique la miniature si besoin ; null si la photo n'est pas une image lisible. */
    public static function make(string $path): ?string
    {
        $disk = Storage::disk('public');
        $mini = self::path($path);
        if ($disk->exists($mini)) {
            return $disk->path($mini);
        }
        $source = $disk->path($path);
        $info = @getimagesize($source);
        if (! $info || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (! $image) {
            return null;
        }
        [$w, $h] = $info;
        $ratio = min(1, self::SIZE / max($w, $h, 1));
        $small = imagecreatetruecolor(max(1, (int) round($w * $ratio)), max(1, (int) round($h * $ratio)));
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255)); // PNG transparent : fond blanc
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
        $disk->makeDirectory('miniatures');
        imagejpeg($small, $disk->path($mini), 80);
        imagedestroy($image);
        imagedestroy($small);

        return $disk->path($mini);
    }
}
