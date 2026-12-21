<?php

namespace Tests\Feature;

use App\Models\Cotisation;
use App\Models\Disciple;
use App\Models\Federation;
use App\Models\LicencePaiement;
use App\Models\LicenceTarif;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Licence régionale payante (carte bloquée tant qu'elle n'est pas payée, paiement groupé
 * par salle ou « SANS SALLE ») et doublons de disciples entre salles (détection, fusion).
 */
class LicenceRegionaleTest extends TestCase
{
    use RefreshDatabase;

    private User $ligueUser;
    private Ligue $ligue;
    private Salle $salle;
    private Salle $sansSalle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->sansSalle = Salle::sansSalleFor($this->ligue->id);

        $this->ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(['DISCIPLE_READ', 'DISCIPLE_UPDATE', 'COTISATION_MANAGE']);
    }

    private function disciple(Salle $salle, string $prenom, string $nom, ?string $naissance = null, array $extra = []): Disciple
    {
        return Disciple::create($extra + [
            'prenom' => $prenom, 'nom' => $nom, 'date_naissance' => $naissance,
            'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id,
        ]);
    }

    private function pay(array $ids, string $salle = ''): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->ligueUser)->post(route('admin.licences-regionales.pay'), [
            'annee' => now()->year, 'ids' => $ids, 'mode_paiement' => 'ESPECES',
            'date_paiement' => now()->toDateString(), 'salle' => $salle,
        ]);
    }

    public function test_regional_card_is_blocked_until_the_licence_is_paid(): void
    {
        $d = $this->disciple($this->salle, 'Awa', 'Diarra', '2010-05-04');

        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $d->id]))
            ->assertRedirect(route('admin.licences-regionales.index', ['ids' => (string) $d->id]))
            ->assertSessionHas('error');

        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $this->pay([$d->id])->assertSessionHas('success');

        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $d->id]))
            ->assertOk()->assertSee('LICENCE RÉGIONALE')->assertDontSee('non imprimée');
    }

    public function test_paid_cards_print_and_unpaid_ones_are_listed_apart(): void
    {
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $paid = $this->disciple($this->salle, 'Awa', 'Diarra');
        $unpaid = $this->disciple($this->salle, 'Moussa', 'Keita');
        $this->pay([$paid->id]);

        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $paid->id . ',' . $unpaid->id]))
            ->assertOk()->assertSee('1 carte(s) non imprimée(s)', false)->assertSee('Moussa KEITA');
    }

    public function test_group_payment_for_sans_salle_makes_one_receipt_and_never_charges_twice(): void
    {
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2500]);
        $a = $this->disciple($this->sansSalle, 'Ali', 'Traore');
        $b = $this->disciple($this->sansSalle, 'Fanta', 'Coulibaly');

        $this->pay([$a->id, $b->id], (string) $this->sansSalle->id)->assertSessionHas('licenceReceipt');
        $this->assertSame(1, LicencePaiement::distinct()->count('reference'));
        $this->assertSame(5000.0, (float) LicencePaiement::sum('montant'));
        $this->assertSame(Salle::SANS_SALLE, LicencePaiement::first()->salle_nom);

        // Déjà payés : rien de plus.
        $this->pay([$a->id, $b->id])->assertSessionHas('error');
        $this->assertSame(2, LicencePaiement::count());

        $reference = LicencePaiement::first()->reference;
        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.receipt', $reference))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.index', ['salle' => $this->sansSalle->id]))
            ->assertOk()->assertSee('Ali TRAORE')->assertSee($reference);

        $this->actingAs($this->ligueUser)->delete(route('admin.licences-regionales.destroy', $reference))->assertSessionHas('success');
        $this->assertSame(0, LicencePaiement::count());
    }

    public function test_payment_needs_a_tarif_and_stays_inside_the_ligue(): void
    {
        $d = $this->disciple($this->salle, 'Awa', 'Diarra');
        $this->pay([$d->id])->assertSessionHas('error');
        $this->assertSame(0, LicencePaiement::count());

        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $otherLigue = Ligue::create(['nom' => 'Autre ligue', 'federation_id' => $this->ligue->federation_id]);
        $stranger = $this->disciple(Salle::create(['nom' => 'Dojo B', 'ligue_id' => $otherLigue->id, 'active' => true]), 'Sira', 'Sow');
        $this->pay([$stranger->id])->assertSessionHas('error');
        $this->assertSame(0, LicencePaiement::count());
    }

    public function test_ligue_takes_the_card_photo_of_its_maitres_and_officials(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $maitre = User::factory()->create(['name' => 'Ousmane MAITRE', 'role' => 'maitre', 'salle_id' => $this->salle->id, 'ligue_id' => $this->ligue->id, 'status' => 'active']);
        $otherLigue = Ligue::create(['nom' => 'Autre ligue', 'federation_id' => $this->ligue->federation_id]);
        $stranger = User::factory()->create(['name' => 'Awa ETRANGERE', 'role' => 'maitre', 'ligue_id' => $otherLigue->id, 'status' => 'active']);

        $this->actingAs($this->ligueUser)->get(route('admin.pratiquants.photos', ['salle' => 'responsables']))
            ->assertOk()->assertSee('Ousmane MAITRE')->assertSee($this->ligueUser->name)->assertDontSee('Awa ETRANGERE');

        $photo = \Illuminate\Http\UploadedFile::fake()->image('photo.jpg', 600, 750);
        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.responsable.photo', $maitre), ['photo' => $photo])
            ->assertOk()->assertJson(['ok' => true]);
        $avatar = $maitre->fresh()->avatar;
        $this->assertNotNull($avatar);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($avatar);

        // Hors de la ligue : refusé.
        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.responsable.photo', $stranger), ['photo' => \Illuminate\Http\UploadedFile::fake()->image('p.jpg')])
            ->assertForbidden();

        // La photo est sur sa carte de licence régionale.
        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['user_ids' => $maitre->id]))
            ->assertOk()->assertSee('Ousmane')->assertSee('data:image/jpeg;base64', false);
    }

    public function test_duplicates_across_salles_are_detected_and_merged(): void
    {
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $waiting = $this->disciple($this->sansSalle, 'Ali', 'TRAORÉ', '2012-01-01', ['telephone' => '76000001']);
        $club = $this->disciple($this->salle, 'ali', 'Traore', '2012-03-15', ['nmle' => 'SEG-0001']);
        $homonym = $this->disciple($this->salle, 'Ali', 'Traore', '2005-07-07'); // autre personne
        $this->pay([$waiting->id]);
        $cotisation = Cotisation::create(['disciple_id' => $waiting->id, 'mois' => 1, 'annee' => now()->year, 'montant' => 1000, 'montant_paye' => 0, 'reste_a_payer' => 1000, 'statut' => 'IMPAYE']);

        $this->actingAs($this->ligueUser)->get(route('admin.pratiquants.doublons'))
            ->assertOk()->assertSee('SEG-0001')->assertDontSee('07/07/2005');

        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.doublons.merge'), [
            'keep' => $club->id, 'ids' => [$waiting->id, $club->id],
        ])->assertSessionHas('success');

        $club->refresh();
        $this->assertNotNull($waiting->fresh()->archived_at);
        $this->assertNull($club->archived_at);
        $this->assertSame('76000001', $club->telephone);           // case vide complétée
        $this->assertSame('2012-03-15', $club->date_naissance->toDateString()); // date précise gardée
        $this->assertSame($club->id, LicencePaiement::first()->disciple_id);     // licence transférée
        $this->assertSame($club->id, $cotisation->fresh()->disciple_id);
        $this->assertNull($homonym->fresh()->archived_at);

        // Un homonyme né à une autre date n'est pas fusionnable.
        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.doublons.merge'), [
            'keep' => $club->id, 'ids' => [$club->id, $homonym->id],
        ])->assertSessionHas('error');
        $this->assertNull($homonym->fresh()->archived_at);
    }

    public function test_merge_warns_when_both_records_paid_the_same_year(): void
    {
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $a = $this->disciple($this->sansSalle, 'Ali', 'Traore');
        $b = $this->disciple($this->salle, 'Ali', 'Traore');
        $this->pay([$a->id]);
        $this->pay([$b->id]);

        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.doublons.merge'), [
            'keep' => $b->id, 'ids' => [$a->id, $b->id],
        ])->assertSessionHas('warning');
        $this->assertSame(2, LicencePaiement::where('disciple_id', $b->id)->count());
    }

    public function test_black_belts_of_the_register_pay_the_licence_and_get_a_dan_card(): void
    {
        LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => now()->year, 'montant' => 2000]);
        $fed = $this->ligue->federation_id;
        $keup = \App\Models\Grade::create(['nom_grade' => '1er Keup test', 'niveau' => 9, 'type_grade' => 'KEUP', 'ceinture' => 'Rouge', 'federation_id' => $fed]);
        \App\Models\Grade::create(['nom_grade' => '1er Dan test', 'niveau' => 10, 'type_grade' => 'DAN', 'ceinture' => 'Noire', 'federation_id' => $fed]);
        $dan2 = \App\Models\Grade::create(['nom_grade' => '2e Dan test', 'niveau' => 11, 'type_grade' => 'DAN', 'ceinture' => 'Noire', 'federation_id' => $fed]);
        $cn = \App\Models\CeintureNoireManuelle::create([
            'prenom' => 'Seydou', 'nom' => 'Traore', 'grade_id' => $dan2->id, 'federation_id' => $fed,
            'ligue_id' => $this->ligue->id, 'salle_id' => $this->salle->id, 'date_obtention_grade' => '2020-03-01',
        ]);
        $kid = $this->disciple($this->salle, 'Awa', 'Diarra', null, ['grade_id' => $keup->id]);

        // Non payée : la carte régionale ne s'imprime pas.
        $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['manuelle_ids' => $cn->id]))
            ->assertRedirect(route('admin.licences-regionales.index', ['cn_ids' => (string) $cn->id]));

        // Listée sur la page des licences, payée avec un disciple sur le même reçu.
        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.index'))
            ->assertOk()->assertSee('Seydou TRAORE')->assertSee('Ceinture noire (registre)');
        $this->actingAs($this->ligueUser)->post(route('admin.licences-regionales.pay'), [
            'annee' => now()->year, 'ids' => [$kid->id], 'cn_ids' => [$cn->id], 'mode_paiement' => 'ESPECES',
            'date_paiement' => now()->toDateString(),
        ])->assertSessionHas('success');
        $this->assertSame(1, LicencePaiement::where('ceinture_noire_id', $cn->id)->count());
        $reference = LicencePaiement::where('ceinture_noire_id', $cn->id)->value('reference');
        $this->assertSame($reference, LicencePaiement::where('disciple_id', $kid->id)->value('reference'));
        $this->actingAs($this->ligueUser)->get(route('admin.licences-regionales.receipt', $reference))->assertOk();

        // Payée deux fois ? Non : le second encaissement ne fait rien.
        $this->actingAs($this->ligueUser)->post(route('admin.licences-regionales.pay'), [
            'annee' => now()->year, 'cn_ids' => [$cn->id], 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString(),
        ])->assertSessionHas('error');

        // Carte de la ceinture noire : blanche, verso en dan ; le disciple garde le verso kieup.
        $html = $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $kid->id, 'manuelle_ids' => $cn->id]))
            ->assertOk()->assertSee('2ème DAN')->assertSee('9ème DAN')->assertSee('1er KIEUP')
            ->assertSee('01/03/2020')->getContent(); // date d'obtention de son 2e dan, sur sa ligne
        $this->assertSame(2, substr_count($html, 'legacy-card black-belt'));
        $this->assertSame(4, substr_count($html, 'class="legacy-card '));
    }
}
