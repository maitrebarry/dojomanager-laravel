<?php

namespace Tests\Feature;

use App\Support\ImageCarte;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageCarteTest extends TestCase
{
    public function test_une_grosse_photo_est_reduite_a_la_taille_de_la_carte(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $img = imagecreatetruecolor(3000, 4000);
        for ($i = 0; $i < 4000; $i += 7) {
            imageline($img, 0, $i, 2999, ($i * 3) % 4000, imagecolorallocate($img, $i % 255, ($i * 7) % 255, ($i * 13) % 255));
        }
        ob_start();
        imagejpeg($img, null, 95);
        $bytes = (string) ob_get_clean();
        Storage::disk('public')->put('disciples/grande.jpg', $bytes);

        $uri = ImageCarte::fromPath('disciples/grande.jpg');

        $this->assertStringStartsWith('data:image/jpeg;base64,', $uri);
        $small = base64_decode(substr($uri, strpos($uri, ',') + 1));
        $this->assertLessThan(strlen($bytes) / 5, strlen($small));
        [$w, $h] = getimagesizefromstring($small);
        $this->assertSame([315, ImageCarte::PHOTO], [$w, $h]);
        $this->assertCount(1, Storage::disk('local')->allFiles('cache/cartes'));
    }

    public function test_une_petite_image_et_une_absente(): void
    {
        Storage::fake('public');
        $img = imagecreatetruecolor(40, 40);
        ob_start();
        imagepng($img);
        Storage::disk('public')->put('petite.png', (string) ob_get_clean());

        $this->assertStringStartsWith('data:image/png;base64,', ImageCarte::fromPath('petite.png'));
        $this->assertNull(ImageCarte::fromPath('absente.jpg'));
        $this->assertNull(ImageCarte::fromPath(null));
        $this->assertSame('data:image/png;base64,AAAA', ImageCarte::fromDataUri('data:image/png;base64,AAAA'));
    }
}
