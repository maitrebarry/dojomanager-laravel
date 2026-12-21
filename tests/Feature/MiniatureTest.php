<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Miniature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Vignettes des listes : une miniature légère au lieu de la photo d'origine. */
class MiniatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_small_thumbnail_is_made_once_then_served_from_disk(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('photo.jpg', 3000, 2000)->store('disciples', 'public');
        $user = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'is_active' => true]);

        $this->assertStringContainsString('/admin/miniature', Miniature::url($path));
        $this->actingAs($user)->get(route('admin.miniature', ['p' => $path]))->assertOk();

        $mini = Miniature::path($path);
        Storage::disk('public')->assertExists($mini);
        [$w, $h] = getimagesize(Storage::disk('public')->path($mini));
        $this->assertSame([160, 107], [$w, $h]);
        // Ensuite, l'URL pointe directement sur la miniature gardée.
        $this->assertStringContainsString('miniatures/', Miniature::url($path));

        // Hors du disque public ou pas une image : refusé.
        $this->actingAs($user)->get(route('admin.miniature', ['p' => '../.env']))->assertNotFound();
        $this->actingAs($user)->get(route('admin.miniature', ['p' => 'disciples/absente.jpg']))->assertNotFound();
        $this->assertSame('https://exemple.org/a.jpg', Miniature::url('https://exemple.org/a.jpg'));
    }
}
