<?php

namespace Tests\Feature;

use App\Models\CarteSallePaiement;
use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paiement des cartes de licence de la salle (comme la licence régionale) : tarif de l'année,
 * encaissement groupé avec reçu, annulation ; carte payante = imprimée seulement si payée.
 */
class CarteSalleTest extends TestCase
{
    use RefreshDatabase;

    private Salle $salle;
    private User $maitre;
    private Disciple $awa;
    private Disciple $moussa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $ligue->id, 'active' => true]);
        $this->maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $this->salle->id, 'ligue_id' => $ligue->id,
            'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->maitre->grantPermissions(['DISCIPLE_READ']);
        $this->awa = Disciple::create(['prenom' => 'Awa', 'nom' => 'BALLO', 'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id]);
        $this->moussa = Disciple::create(['prenom' => 'Moussa', 'nom' => 'KONE', 'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id]);
    }

    private function pay(array $ids)
    {
        return $this->actingAs($this->maitre)->post(route('admin.cartes-salle.pay'), [
            'annee' => now()->year, 'ids' => $ids, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString(),
        ]);
    }

    public function test_without_tarif_the_salle_card_is_free(): void
    {
        $this->actingAs($this->maitre)->get(route('admin.cartes-salle.index'))->assertOk()->assertSee(['BALLO', 'KONE']);
        $this->pay([$this->awa->id])->assertSessionHas('error');   // rien à encaisser sans tarif

        // Carte gratuite : tout s'imprime.
        $this->actingAs($this->maitre)->get(route('admin.licences.disciples', ['ids' => $this->awa->id . ',' . $this->moussa->id, 'embed' => 1]))
            ->assertOk()->assertSee('data-names="Awa BALLO, Moussa KONE"', false);
    }

    public function test_group_payment_receipt_and_print_gate(): void
    {
        $this->actingAs($this->maitre)->post(route('admin.cartes-salle.tarif'), ['annee' => now()->year, 'montant' => 1500])->assertSessionHas('success');

        // Tarif fixé : rien n'est payé, l'impression est bloquée et renvoie au paiement.
        $this->actingAs($this->maitre)->get(route('admin.licences.disciples', ['ids' => $this->awa->id]))
            ->assertRedirect(route('admin.cartes-salle.index', ['ids' => $this->awa->id]));

        // Encaissement groupé : un reçu, pas de double paiement.
        $this->pay([$this->awa->id])->assertSessionHas('success')->assertSessionHas('carteReceipt');
        $this->pay([$this->awa->id])->assertSessionHas('error');
        $p = CarteSallePaiement::firstOrFail();
        $this->assertSame(['CS' . $this->salle->id . '-' . now()->year . '-0001', 1500.0], [$p->reference, (float) $p->montant]);
        $this->actingAs($this->maitre)->get(route('admin.cartes-salle.receipt', $p->reference))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Seule la carte payée s'imprime ; l'atelier grise l'autre avec un lien pour l'encaisser.
        $this->actingAs($this->maitre)->get(route('admin.licences.disciples', ['ids' => $this->awa->id . ',' . $this->moussa->id]))
            ->assertOk()->assertSee('data-names="Awa BALLO"', false)->assertSee('1 carte(s) non imprimée(s)');
        $html = $this->actingAs($this->maitre)->get(route('admin.licences.atelier'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="' . $this->awa->id . '"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="' . $this->moussa->id . '"\s+disabled/', $html);
        $this->assertStringContainsString(route('admin.cartes-salle.index', ['ids' => $this->moussa->id]), $html);

        // Annulation du reçu : de nouveau non payée.
        $this->actingAs($this->maitre)->delete(route('admin.cartes-salle.destroy', $p->reference))->assertSessionHas('success');
        $this->assertSame(0, CarteSallePaiement::count());
    }

    public function test_page_is_for_the_maitre_of_the_salle(): void
    {
        $ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->salle->ligue_id, 'status' => 'active', 'is_active' => true]);
        $this->actingAs($ligueUser)->get(route('admin.cartes-salle.index'))->assertForbidden();
        $this->actingAs($this->maitre)->get(route('admin.dashboard'))->assertSee(route('admin.cartes-salle.index'), false);
    }
}
