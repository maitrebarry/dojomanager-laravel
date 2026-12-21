<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Miniature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Miniature d'une photo du disque public, fabriquée au premier appel (cf. App\Support\Miniature). */
class MiniatureController extends Controller
{
    public function __invoke(Request $request)
    {
        $path = (string) $request->query('p', '');
        // Seulement une image du disque public, sans remonter dans l'arborescence.
        abort_if($path === '' || str_contains($path, '..') || str_starts_with($path, '/')
            || ! preg_match('/\.(jpe?g|png|webp|gif)$/i', $path) || ! Storage::disk('public')->exists($path), 404);

        $file = Miniature::make($path);
        if (! $file) {
            return redirect(Storage::disk('public')->url($path));
        }

        return response()->file($file, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
