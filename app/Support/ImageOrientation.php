<?php

namespace App\Support;

/**
 * Corrige la rotation EXIF d'une photo JPEG uploadée (fréquent avec les photos prises
 * au téléphone : les pixels restent dans l'orientation du capteur, la rotation réelle
 * n'est indiquée que par une métadonnée EXIF). Certains rendus (DomPDF notamment)
 * ignorent cette métadonnée et affichent l'image de travers — on corrige donc une
 * bonne fois pour toutes les pixels eux-mêmes à l'upload, peu importe où la photo est
 * affichée ensuite.
 *
 * Photo d'une personne (fixPhoto) : au passage, une photo trop grande (plus de MAX
 * pixels de côté, fréquent avec une tablette) est réduite ; elle prend moins de place
 * et les cartes se génèrent plus vite. Les autres images (fond de carte…) gardent leur
 * taille.
 */
class ImageOrientation
{
    public const MAX = 1600;

    /** Photo d'une personne : redressée et réduite à MAX pixels de côté au plus. */
    public static function fixPhoto(string $absolutePath): void
    {
        self::fix($absolutePath, self::MAX);
    }

    public static function fix(string $absolutePath, ?int $max = null): void
    {
        if (!function_exists('exif_read_data') || !function_exists('imagerotate')) {
            return;
        }

        // On identifie le format par sa signature binaire (exif_imagetype), pas par
        // l'extension du chemin : les fichiers temporaires d'upload (getRealPath())
        // n'ont pas d'extension alors qu'il s'agit bien d'un JPEG.
        if (@exif_imagetype($absolutePath) !== IMAGETYPE_JPEG) {
            return;
        }

        try {
            $exif = @exif_read_data($absolutePath);
            $orientation = $exif['Orientation'] ?? 1;
            $rotate = in_array($orientation, [3, 6, 8], true);
            [$width, $height] = @getimagesize($absolutePath) ?: [0, 0];
            $tooBig = $max !== null && max($width, $height) > $max;

            if (!$rotate && !$tooBig) {
                return;
            }

            $image = @imagecreatefromjpeg($absolutePath);
            if (!$image) {
                return;
            }

            if ($tooBig) {
                $ratio = $max / max($width, $height);
                $scaled = imagescale($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
                if ($scaled) {
                    imagedestroy($image);
                    $image = $scaled;
                }
            }

            if ($rotate) {
                $angle = match ($orientation) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                $rotated = imagerotate($image, $angle, 0);
                imagedestroy($image);
                $image = $rotated;
            }

            imagejpeg($image, $absolutePath, 85);
            imagedestroy($image);
        } catch (\Throwable) {
            // Une photo mal formée ne doit jamais empêcher l'enregistrement du disciple.
        }
    }
}
