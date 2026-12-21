<?php

namespace Tests\Feature;

use App\Models\Federation;
use App\Models\Ligue;
use App\Models\Permission;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bureau de la ligue (président, vice-présidents en lecture seule…) et page « Salles mères ».
 */
class BureauSallesMeresTest extends TestCase
{
    use RefreshDatabase;

    private User $ligueUser;
    private User $fedUser;
    private Ligue $ligue;
    private Ligue $autreLigue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue de Ségou', 'federation_id' => $federation->id]);
        $this->autreLigue = Ligue::create(['nom' => 'Ligue de Kayes', 'federation_id' => $federation->id]);
        $this->ligueUser = User::factory()->create(['name' => 'Compte Ligue', 'role' => 'ligue', 'ligue_id' => $this->ligue->id,
            'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(Permission::pluck('slug')->all());
        $this->fedUser = User::factory()->create(['role' => 'federation', 'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->fedUser->grantPermissions(Permission::pluck('slug')->all());
    }

    private function addMember(string $fonction, string $name, string $phone, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->ligueUser)->post(route('admin.bureau-ligue.store'), [
            'ligue' => $this->ligue->id, 'fonction' => $fonction, 'name' => $name, 'phone' => $phone,
        ]);
    }

    public function test_ligue_records_its_bureau_with_accounts_and_photos(): void
    {
        $this->addMember('PRESIDENT_LIGUE', 'Mamadou SANGARE', '70000001', $this->fedUser)->assertSessionHas('success')->assertSessionHas('maitre_account');
        $this->addMember('VP1_LIGUE', 'Awa COULIBALY', '70000002')->assertSessionHas('success');

        $president = User::where('phone', '70000001')->firstOrFail();
        $this->assertSame('ligue', $president->role);
        $this->assertSame($this->ligue->id, $president->ligue_id);
        $this->assertFalse($president->isReadOnly());
        $this->assertTrue(User::where('phone', '70000002')->firstOrFail()->isReadOnly());

        // Une seule personne par fonction.
        $this->addMember('PRESIDENT_LIGUE', 'Autre Président', '70000003', $this->fedUser)->assertSessionHasErrors('fonction');
        $this->assertFalse(User::where('phone', '70000003')->exists());

        $this->actingAs($this->ligueUser)->get(route('admin.bureau-ligue.index'))->assertOk()
            ->assertSee('Mamadou SANGARE')->assertSee('Président de la ligue')->assertSee('1er vice-président');

        // Le président apparaît dans les photos des responsables, avec sa fonction.
        $this->actingAs($this->ligueUser)->get(route('admin.pratiquants.photos', ['salle' => 'responsables']))->assertOk()
            ->assertSee('"name":"Mamadou SANGARE","grade":"Pr\\u00e9sident de la ligue', false);
    }

    public function test_existing_ligue_account_can_become_president(): void
    {
        $other = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $this->actingAs($this->fedUser)->patch(route('admin.bureau-ligue.update', $other), ['fonction' => 'PRESIDENT_LIGUE'])
            ->assertSessionHas('success');
        $this->assertSame('PRESIDENT_LIGUE', $other->fresh()->fonction);

        // Retiré du bureau : compte désactivé.
        $this->actingAs($this->fedUser)->delete(route('admin.bureau-ligue.destroy', $other))->assertSessionHas('success');
        $this->assertSame('inactive', $other->fresh()->status);
    }

    public function test_only_federation_or_superadmin_appoints_the_ligue_president(): void
    {
        $update = fn (User $u) => route('admin.bureau-ligue.update', $u);
        $presidents = fn () => User::where('fonction', 'PRESIDENT_LIGUE')->where('status', 'active')->pluck('id')->all();

        // La ligue ne peut ni créer un président, ni se donner la fonction, ni passer par Paramètres.
        $this->addMember('PRESIDENT_LIGUE', 'Faux Président', '70000010')->assertSessionHasErrors('fonction');
        $this->patch($update($this->ligueUser), ['fonction' => 'PRESIDENT_LIGUE'])->assertSessionHasErrors('fonction');
        $compte = ['name' => 'Faux', 'phone' => '70000011', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'ligue_id' => $this->ligue->id];
        $this->postJson(route('admin.users.store'), $compte + ['role' => 'ligue', 'fonction' => 'PRESIDENT_LIGUE'])->assertStatus(422)->assertJsonPath('errors.fonction.0', __('messages.bureau_ligue.president_reserved'));
        $this->postJson(route('admin.users.store'), $compte + ['role' => 'ligue', 'fonction' => 'president_ligue'])->assertStatus(422);
        // Ni créer un compte fédération pour contourner la règle.
        $this->postJson(route('admin.users.store'), $compte + ['role' => 'federation', 'federation_id' => $this->ligue->federation_id])->assertStatus(422);
        $this->assertSame([], $presidents());
        $this->assertSame(1, User::where('role', 'federation')->count());
        $this->get(route('admin.bureau-ligue.index'))->assertOk()->assertDontSee('value="PRESIDENT_LIGUE"', false)
            ->assertSee(__('messages.bureau_ligue.no_president_ligue'));

        // La fédération et le superadmin le désignent.
        $president = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $this->actingAs($this->fedUser)->get(route('admin.bureau-ligue.index', ['ligue' => $this->ligue->id]))->assertSee('value="PRESIDENT_LIGUE"', false);
        $this->patch($update($president), ['fonction' => 'PRESIDENT_LIGUE'])->assertSessionHas('success');
        $this->assertSame([$president->id], $presidents());

        // La ligue ne peut ni lui retirer la fonction, ni le retirer du bureau ; les autres fonctions restent à elle.
        $this->actingAs($this->ligueUser)->patch($update($president), ['fonction' => 'DTN_LIGUE'])->assertSessionHasErrors('fonction');
        $this->patch($update($president), ['fonction' => null])->assertSessionHasErrors('fonction');
        $this->delete(route('admin.bureau-ligue.destroy', $president))->assertSessionHasErrors('fonction');
        $this->assertSame([$president->id], $presidents());
        $this->patch($update($this->ligueUser), ['fonction' => 'SEGAL_LIGUE'])->assertSessionHas('success');

        // Une autre fédération n'a aucun droit sur ce bureau.
        $autreFed = User::factory()->create(['role' => 'federation', 'federation_id' => Federation::create(['nom' => 'Autre fédération'])->id, 'status' => 'active', 'is_active' => true]);
        $autreFed->grantPermissions(Permission::pluck('slug')->all());
        $this->actingAs($autreFed)->patch($update($president), ['fonction' => null])->assertForbidden();

        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active', 'is_active' => true]);
        $this->actingAs($admin)->patch($update($president), ['fonction' => null])->assertSessionHas('success');
        $this->assertSame([], $presidents());
    }

    public function test_vice_president_sees_the_ligue_but_cannot_change_anything(): void
    {
        $salle = Salle::create(['nom' => 'Dojo Médine', 'ligue_id' => $this->ligue->id, 'active' => true]);
        Salle::create(['nom' => 'Dojo Kayes', 'ligue_id' => $this->autreLigue->id, 'active' => true]);
        $this->addMember('VP2_LIGUE', 'Seydou KEITA', '70000004');
        $vp = User::where('phone', '70000004')->firstOrFail();

        $this->actingAs($vp)->get(route('admin.salles-meres.index'))->assertOk()
            ->assertSee('Compte en lecture seule', false)->assertDontSee('Désigner');
        $this->actingAs($vp)->get(route('admin.salles-arbre.index'))->assertOk()
            ->assertSee('Dojo Médine')->assertDontSee('Dojo Kayes');
        $this->actingAs($vp)->get(route('admin.pratiquants.index'))->assertOk();

        $this->actingAs($vp)->from(route('admin.salles-meres.index'))
            ->post(route('admin.salles-meres.designate'), ['salle_id' => $salle->id])
            ->assertRedirect(route('admin.salles-meres.index'))->assertSessionHas('error');
        $this->assertFalse($salle->fresh()->est_mere);

        $this->actingAs($vp)->post(route('admin.bureau-ligue.store'), ['ligue' => $this->ligue->id, 'fonction' => 'DTN_LIGUE', 'name' => 'X', 'phone' => '70000009'])
            ->assertSessionHas('error');
        $this->assertFalse(User::where('phone', '70000009')->exists());

        // Il peut toujours se déconnecter.
        $this->actingAs($vp)->post(route('logout'))->assertRedirect();
    }

    public function test_salles_meres_designation_responsable_and_affiliation(): void
    {
        $mere = Salle::create(['nom' => 'Dojo Central', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $fille = Salle::create(['nom' => 'Dojo Quartier', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $ailleurs = Salle::create(['nom' => 'Dojo Kayes', 'ligue_id' => $this->autreLigue->id, 'active' => true]);

        $this->actingAs($this->ligueUser)->post(route('admin.salles-meres.designate'), ['salle_id' => $mere->id])->assertSessionHas('success');
        $this->assertTrue($mere->fresh()->est_mere);

        // Responsable de la salle mère, avec son compte de maître.
        $this->actingAs($this->ligueUser)->post(route('admin.pratiquants.maitres.store', $mere), [
            'nom_complet' => 'Oumar DIARRA', 'telephone' => '70000010', 'compte' => 1,
        ])->assertSessionHas('maitre_account');
        $maitre = User::where('phone', '70000010')->firstOrFail();
        $this->assertSame($mere->id, $maitre->salle_id);

        // Désignée mais sans affiliée : son maître a déjà son espace « salles affiliées ».
        $this->actingAs($maitre)->get(route('admin.salles-derivees.index'))->assertOk();

        $this->actingAs($this->ligueUser)->post(route('admin.salles-meres.attach', $mere), ['salle_id' => $fille->id])->assertSessionHas('success');
        $this->assertSame($mere->id, $fille->fresh()->salle_mere_id);

        // Pas de boucle, pas d'autre ligue.
        $this->actingAs($this->ligueUser)->post(route('admin.salles-meres.attach', $fille), ['salle_id' => $mere->id])->assertSessionHasErrors('salle_id');
        $this->actingAs($this->ligueUser)->post(route('admin.salles-meres.attach', $mere), ['salle_id' => $ailleurs->id])->assertStatus(404);

        $this->actingAs($this->ligueUser)->get(route('admin.salles-meres.index'))->assertOk()
            ->assertSee('Dojo Central')->assertSee('Oumar DIARRA')->assertSee('Dojo Quartier');

        // Impossible de retirer le statut tant qu'une salle y est rattachée.
        $this->actingAs($this->ligueUser)->delete(route('admin.salles-meres.undesignate', $mere))->assertSessionHasErrors('salle');
        $this->actingAs($this->ligueUser)->delete(route('admin.salles-meres.detach', $fille))->assertSessionHas('success');
        $this->assertNull($fille->fresh()->salle_mere_id);
        $this->actingAs($this->ligueUser)->delete(route('admin.salles-meres.undesignate', $mere))->assertSessionHas('success');
        $this->assertFalse($mere->fresh()->est_mere);
    }
}
