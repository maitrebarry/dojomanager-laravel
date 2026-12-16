<?php

namespace Tests\Feature;

use App\Models\Disciple;
use App\Models\Federation;
use App\Models\LicencePaiement;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Atelier des cartes de licence : page dédiée (modèle, disciples, génération avec progression),
 * pages exposées à la génération du PDF, envoi à un tiers par lien signé de 7 jours.
 */
class LicenceAtelierTest extends TestCase
{
    use RefreshDatabase;

    private Ligue $ligue;
    private Salle $salle;
    private User $maitre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $this->salle->id, 'ligue_id' => $this->ligue->id,
            'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->maitre->grantPermissions(['DISCIPLE_READ']);
    }

    private function disciple(string $prenom, string $nom): Disciple
    {
        return Disciple::create(['prenom' => $prenom, 'nom' => $nom, 'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id]);
    }

    public function test_maitre_gets_the_atelier_with_the_salle_models_and_its_disciples(): void
    {
        $this->disciple('Awa', 'BALLO');
        $this->disciple('Moussa', 'KONE');

        $this->actingAs($this->maitre)->get(route('admin.licences.atelier'))->assertOk()
            ->assertSee('Cartes de licence')
            ->assertSee(['value="elegant"', 'value="vagues"', 'value="prestige"', 'value="moderne"'], false)
            ->assertDontSee('value="kieup"', false)
            ->assertSee(['BALLO', 'KONE'])
            ->assertSee('id="gen"', false);

        // Le menu mène à l'atelier.
        $this->actingAs($this->maitre)->get(route('admin.disciples.index'))->assertSee(route('admin.licences.atelier'), false);
    }

    public function test_embedded_sheet_exposes_its_pages_without_printing(): void
    {
        $d = $this->disciple('Awa', 'BALLO');
        $html = $this->actingAs($this->maitre)->get(route('admin.licences.disciples', ['ids' => $d->id, 'embed' => 1]))->assertOk()->getContent();

        $this->assertStringContainsString('window.DojoCards', $html);
        $this->assertSame(2, substr_count($html, 'data-card-page data-title'));          // recto + verso
        $this->assertStringContainsString('data-names="Awa BALLO"', $html);
        $this->assertStringNotContainsString('window.print(); }, 400', $html); // pas d'impression automatique

        // Un aperçu ne change pas le modèle retenu par la salle.
        $this->actingAs($this->maitre)->get(route('admin.licences.disciples', ['ids' => $d->id, 'modele' => 'prestige', 'embed' => 1, 'apercu' => 1]))->assertOk();
        $this->assertNull($this->salle->fresh()->licence_modele);
    }

    public function test_ligue_atelier_offers_the_official_model_and_only_paid_licences(): void
    {
        $ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $ligueUser->grantPermissions(['DISCIPLE_READ']);
        $paye = $this->disciple('Awa', 'BALLO');
        $impaye = $this->disciple('Moussa', 'KONE');
        LicencePaiement::create(['reference' => 'LR-1', 'disciple_id' => $paye->id, 'ligue_id' => $this->ligue->id, 'annee' => now()->year,
            'salle_id' => $this->salle->id, 'salle_nom' => $this->salle->nom, 'montant' => 2000, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString()]);

        $html = $this->actingAs($ligueUser)->get(route('admin.licences.atelier', ['salle_id' => $this->salle->id]))->assertOk()
            ->assertSee('value="kieup"', false)->assertDontSee('value="elegant"', false)
            ->getContent();
        // Licence payée : cochée ; non payée : désactivée, avec le lien pour payer.
        $this->assertMatchesRegularExpression('/value="' . $paye->id . '"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="' . $impaye->id . '"\s+disabled/', $html);
        $this->assertStringContainsString(route('admin.licences-regionales.index', ['ids' => $impaye->id]), $html);
    }

    public function test_pdf_is_shared_with_a_signed_link_valid_seven_days(): void
    {
        Storage::fake('local');
        $res = $this->actingAs($this->maitre)->post(route('admin.licences.share'), [
            'pdf' => UploadedFile::fake()->createWithContent('cartes.pdf', "%PDF-1.4\n%test\n"),
        ])->assertOk()->assertJsonStructure(['url', 'expires']);
        $url = $res->json('url');

        auth()->logout();
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');            // sans compte
        $this->get(preg_replace('/signature=[^&]+/', 'signature=faux', $url))->assertForbidden(); // lien modifié
        $this->travel(8)->days();
        $this->get($url)->assertForbidden();                                                      // expiré

        // Seul un PDF est accepté.
        $this->actingAs($this->maitre)->post(route('admin.licences.share'), ['pdf' => UploadedFile::fake()->create('x.exe', 10)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }
}
