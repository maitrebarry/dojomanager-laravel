<?php

namespace Tests\Feature;

use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\LicencePaiement;
use App\Models\LicenceTarif;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Licence régionale : cachet téléversé, signatures du président et du DTN téléversées ou
 * dessinées ; celle du DTN est apposée sur chaque grade jusqu'à celui du disciple.
 */
class LicenceSignaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $ligueUser;
    private Ligue $ligue;
    private Federation $federation;
    private Salle $salle;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(PermissionSeeder::class);
        $this->federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $this->federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'fonction' => 'PRESIDENT_LIGUE', 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(['DISCIPLE_READ', 'COTISATION_MANAGE']);
    }

    private function drawing(): string
    {
        $img = imagecreatetruecolor(60, 20);
        imageline($img, 2, 10, 58, 12, imagecolorallocate($img, 10, 40, 100));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    private function save(array $data)
    {
        return $this->actingAs($this->ligueUser)->post(route('admin.licences-regionales.signatures.store'), $data + ['ligue' => $this->ligue->id]);
    }

    public function test_ligue_uploads_signatures_and_stamp_and_dtn_signs_on_screen(): void
    {
        $this->save(['type' => 'president', 'image' => UploadedFile::fake()->image('president.png', 300, 100)])->assertSessionHas('success');
        $this->save(['type' => 'cachet', 'image' => UploadedFile::fake()->image('cachet.png', 200, 200)])->assertSessionHas('success');
        $this->save(['type' => 'dtn', 'drawing' => $this->drawing()])->assertSessionHas('success');

        $this->ligue->refresh();
        foreach (['signature_president', 'cachet', 'signature_dtn'] as $column) {
            $this->assertNotNull($this->ligue->{$column});
            Storage::disk('public')->assertExists($this->ligue->{$column});
        }

        // Le président signe aussi à l'écran : l'ancienne image est remplacée, la carte et le PDF s'en servent.
        $image = $this->ligue->signature_president;
        $this->save(['type' => 'president', 'drawing' => $this->drawing()])->assertSessionHas('success');
        $this->ligue->refresh();
        $this->assertStringContainsString('signature-president-', $this->ligue->signature_president);
        Storage::disk('public')->assertExists($this->ligue->signature_president);
        Storage::disk('public')->assertMissing($image);
        $this->assertStringStartsWith('data:image/', \App\Support\ImageCarte::fromPath($this->ligue->signature_president, \App\Support\ImageCarte::SIGNATURE));

        // Le cachet ne se dessine pas ; un dessin illisible est refusé.
        $this->save(['type' => 'cachet', 'drawing' => $this->drawing()])->assertSessionHasErrors('image');
        $this->save(['type' => 'dtn', 'drawing' => 'data:image/png;base64,AAAA'])->assertSessionHasErrors('drawing');

        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.signatures'))->assertOk()
            ->assertSee('Cachet de la ligue')->assertSee('Signature du directeur technique (DTN)');

        $old = $this->ligue->cachet;
        $this->actingAs($this->ligueUser)->delete(route('admin.licences-regionales.signatures.destroy', 'cachet'), ['ligue' => $this->ligue->id])
            ->assertSessionHas('success');
        $this->assertNull($this->ligue->fresh()->cachet);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_only_the_ligue_president_handles_his_signature(): void
    {
        $this->save(['type' => 'president', 'drawing' => $this->drawing()])->assertSessionHas('success');
        $signature = $this->ligue->fresh()->signature_president;
        $autreLigue = Ligue::create(['nom' => 'Autre ligue', 'federation_id' => $this->federation->id]);
        $user = fn (array $data) => User::factory()->create($data + ['federation_id' => $this->federation->id, 'status' => 'active', 'is_active' => true]);
        $refused = [
            $user(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'fonction' => 'SEGAL_LIGUE']),
            $user(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'fonction' => null]),
            $user(['role' => 'federation']),
            $user(['role' => 'superadmin']),
        ];
        foreach ($refused as $u) {
            $this->actingAs($u)->post(route('admin.licences-regionales.signatures.store'), ['ligue' => $this->ligue->id, 'type' => 'president', 'drawing' => $this->drawing()])->assertForbidden();
            $this->actingAs($u)->delete(route('admin.licences-regionales.signatures.destroy', 'president'), ['ligue' => $this->ligue->id])->assertForbidden();
            $this->actingAs($u)->get(route('admin.licences-regionales.signatures', ['ligue' => $this->ligue->id]))->assertOk()
                ->assertSee(__('messages.licence_signatures.president_only'))->assertDontSee('name="type" value="president"', false);
        }
        $this->assertSame($signature, $this->ligue->fresh()->signature_president);

        // Le président d'une autre ligue ne touche pas à celle-ci ; le secrétaire garde le cachet et le DTN.
        $this->actingAs($user(['role' => 'ligue', 'ligue_id' => $autreLigue->id, 'fonction' => 'PRESIDENT_LIGUE']))
            ->post(route('admin.licences-regionales.signatures.store'), ['ligue' => $this->ligue->id, 'type' => 'president', 'drawing' => $this->drawing()]);
        $this->assertSame($signature, $this->ligue->fresh()->signature_president);
        $this->actingAs($refused[0])->post(route('admin.licences-regionales.signatures.store'), ['ligue' => $this->ligue->id, 'type' => 'dtn', 'drawing' => $this->drawing()])->assertSessionHas('success');
        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.signatures'))->assertSee('name="type" value="president"', false);
    }

    public function test_regional_card_is_signed_up_to_the_disciple_grade(): void
    {
        $grades = collect(range(1, 9))->map(fn ($n) => Grade::create([
            'nom_grade' => (10 - $n) . 'e Keup', 'ceinture' => 'C' . $n, 'type_grade' => 'KEUP', 'niveau' => $n, 'federation_id' => $this->federation->id,
        ]));
        $disciple = Disciple::create(['prenom' => 'Awa', 'nom' => 'Diarra', 'date_inscription' => now()->toDateString(),
            'salle_id' => $this->salle->id, 'grade_id' => $grades[2]->id]); // 7e Keup : niveau 3
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        LicencePaiement::create(['reference' => 'LR1', 'disciple_id' => $disciple->id, 'ligue_id' => $this->ligue->id, 'annee' => now()->year,
            'salle_id' => $this->salle->id, 'salle_nom' => $this->salle->nom, 'montant' => 2000, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString()]);

        // Sans signatures : rien n'est apposé.
        $page = $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $disciple->id]))->assertOk();
        $this->assertSame(0, substr_count($page->getContent(), 'alt="Signature du DTN"'));
        $page->assertDontSee('alt="Cachet"', false);

        $this->save(['type' => 'dtn', 'drawing' => $this->drawing()]);
        $this->save(['type' => 'cachet', 'image' => UploadedFile::fake()->image('cachet.png', 200, 200)]);

        $page = $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $disciple->id]))->assertOk();
        // 9e, 8e et 7e Keup signés (les deux faces de la carte n'en ont qu'un tableau).
        $this->assertSame(3, substr_count($page->getContent(), 'alt="Signature du DTN"'));
        $page->assertSee('alt="Cachet"', false);

        // Sans historique des grades, les dates restent vides (remplies au stylo) : la carte est quand même signée.
        $this->assertSame(0, preg_match('#<td>\d{2}/\d{2}/\d{4}</td>#', $page->getContent()));

        // Avec un historique, la date d'obtention connue est imprimée.
        $disciple->gradeHistoriques()->create(['grade_id' => $grades[0]->id, 'date_obtention' => '2023-06-12']);
        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $disciple->id]))->assertOk()
            ->assertSee('<td>12/06/2023</td>', false);
    }

    public function test_salle_licence_offers_its_own_models_remembered_for_the_salle(): void
    {
        $maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $this->salle->id, 'ligue_id' => $this->ligue->id,
            'federation_id' => $this->federation->id, 'status' => 'active', 'is_active' => true]);
        $maitre->grantPermissions(['DISCIPLE_READ']);
        $d = Disciple::create(['prenom' => 'Awa', 'nom' => 'BALLO', 'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id]);
        $url = route('admin.licences.disciples', ['ids' => $d->id]);

        // Par défaut « Élégant » : une carte de salle, sans l'en-tête officiel de la licence régionale.
        $this->actingAs($maitre)->get($url)->assertOk()->assertSee('m-elegant', false)
            ->assertSee('Licence de salle')->assertDontSee('RÉPUBLIQUE DU MALI');

        // Le maître choisit « Moderne » : retenu pour la salle.
        $this->actingAs($maitre)->get($url . '&modele=moderne')->assertOk()->assertSee('m-moderne', false);
        $this->assertSame('moderne', $this->salle->fresh()->licence_modele);
        $this->actingAs($maitre)->get($url)->assertSee('m-moderne', false);

        // Les quatre modèles s'affichent.
        foreach (\App\Http\Controllers\Admin\LicenceController::PLANCHE_MODELES as $m) {
            $this->actingAs($maitre)->get($url . '&modele=' . $m)->assertOk()->assertSee('m-' . $m, false)->assertSee('BALLO');
        }

        // Modèle inconnu : ignoré.
        $this->actingAs($maitre)->get($url . '&modele=xyz')->assertSee('m-moderne', false);
    }
}
