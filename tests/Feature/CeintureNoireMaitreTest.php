<?php

namespace Tests\Feature;

use App\Models\CeintureNoireManuelle;
use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\Ligue;
use App\Models\Permission;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ceintures noires : un athlète déjà disciple et saisi à la main n'est qu'une personne
 * (fusion) ; une ceinture noire peut devenir maître d'une salle, rattachée à une salle mère,
 * sans apparaître deux fois.
 */
class CeintureNoireMaitreTest extends TestCase
{
    use RefreshDatabase;

    private User $ligueUser;
    private Federation $federation;
    private Ligue $ligue;
    private Salle $salle;
    private Grade $keup;
    private Grade $dan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $this->federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo Club', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->keup = Grade::create(['nom_grade' => '1er Keup', 'ceinture' => 'Rouge', 'type_grade' => 'KEUP', 'niveau' => 9, 'federation_id' => $this->federation->id]);
        $this->dan = Grade::create(['nom_grade' => '2e Dan', 'ceinture' => 'Noire', 'type_grade' => 'DAN', 'niveau' => 11, 'federation_id' => $this->federation->id]);
        $this->ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(Permission::pluck('slug')->all());
    }

    private function athlete(?Grade $grade = null): Disciple
    {
        return Disciple::create(['prenom' => 'Bakary', 'nom' => 'KONATE', 'date_naissance' => '1995-04-02', 'telephone' => '76112233',
            'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id, 'grade_id' => ($grade ?? $this->keup)->id, 'nmle' => 'SEG-0100']);
    }

    private function manuelle(): CeintureNoireManuelle
    {
        return CeintureNoireManuelle::create(['prenom' => 'bakary', 'nom' => 'Konaté', 'date_naissance' => '1995-04-02', 'adresse' => 'Ségou, Médine',
            'grade_id' => $this->dan->id, 'date_obtention_grade' => '2024-06-01', 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id]);
    }

    public function test_manual_black_belt_already_disciple_is_flagged_and_merged(): void
    {
        $disciple = $this->athlete();
        $manuelle = $this->manuelle();

        $this->actingAs($this->ligueUser)->get(route('admin.ceintures-noires.index'))
            ->assertOk()->assertSee('Déjà enregistré comme disciple', false);

        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.merge', $manuelle), ['disciple_id' => $disciple->id])
            ->assertSessionHas('success');

        $disciple->refresh();
        $this->assertSame($this->dan->id, $disciple->grade_id);                 // grade DAN repris
        $this->assertSame('Ségou, Médine', $disciple->adresse);                  // case vide complétée
        $this->assertNotNull($manuelle->fresh()->archived_at);
        $this->assertTrue($disciple->gradeHistoriques()->where('grade_id', $this->dan->id)->exists());

        // Une seule ligne désormais, et plus d'alerte.
        $page = $this->actingAs($this->ligueUser)->get(route('admin.ceintures-noires.index'))->assertOk()->assertDontSee('Déjà enregistré comme disciple', false);
        $this->assertSame(1, substr_count($page->getContent(), '<span class="fw-semibold">Bakary KONATE</span>'));
    }

    public function test_same_name_in_same_salle_is_a_duplicate_despite_another_birth_date(): void
    {
        // Disciple né « en 2009 » (date approximative), saisi au registre avec une autre date :
        // même nom, même salle et même grade → même personne.
        $disciple = Disciple::create(['prenom' => 'Mohamed bassirou', 'nom' => 'COULIBALY', 'date_naissance' => '2009-01-01',
            'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id, 'grade_id' => $this->dan->id, 'nmle' => 'SEG-0126']);
        $manuelle = CeintureNoireManuelle::create(['prenom' => 'Mohamed Bassirou', 'nom' => 'COULIBALY', 'date_naissance' => '2005-07-14',
            'telephone' => '98155165', 'adresse' => 'Bagadadji', 'salle_id' => $this->salle->id,
            'grade_id' => $this->dan->id, 'date_obtention_grade' => '2025-12-13', 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id]);
        // Homonyme d'une autre salle, né ailleurs : pas un doublon.
        $other = Salle::create(['nom' => 'Autre club', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $homonyme = CeintureNoireManuelle::create(['prenom' => 'Mohamed Bassirou', 'nom' => 'COULIBALY', 'date_naissance' => '1980-03-03',
            'salle_id' => $other->id, 'grade_id' => $this->dan->id, 'date_obtention_grade' => '2010-01-01', 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id]);

        $this->actingAs($this->ligueUser)->get(route('admin.ceintures-noires.index'))
            ->assertOk()->assertSee('Déjà enregistré comme disciple', false);

        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.merge', $homonyme), ['disciple_id' => $disciple->id])
            ->assertSessionHas('error');
        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.merge', $manuelle), ['disciple_id' => $disciple->id])
            ->assertSessionHas('success');

        $disciple->refresh();
        $this->assertSame('2025-12-13', $disciple->date_obtention_grade->toDateString()); // même grade : sa date reprise
        $this->assertSame('98155165', $disciple->telephone);
        $this->assertSame('Bagadadji', $disciple->adresse);
        $this->assertNotNull($manuelle->fresh()->archived_at);
        $this->assertNull($homonyme->fresh()->archived_at);
    }

    public function test_athlete_black_belt_becomes_maitre_of_a_new_salle_under_a_salle_mere(): void
    {
        $disciple = $this->athlete($this->dan);
        $mere = Salle::create(['nom' => 'Dojo Mère', 'ligue_id' => $this->ligue->id, 'active' => true]);

        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.make-maitre'), [
            'kind' => 'disciple', 'id' => $disciple->id, 'salle_nom' => 'Dojo Konaté', 'salle_mere_id' => $mere->id,
            'telephone' => '76112233', 'compte' => 1,
        ])->assertSessionHas('success')->assertSessionHas('maitre_account');

        $salle = Salle::where('nom', 'Dojo Konaté')->firstOrFail();
        $this->assertSame($mere->id, $salle->salle_mere_id);
        $this->assertSame('Bakary KONATE', $salle->maitre->nom_complet);
        $account = User::where('salle_id', $salle->id)->where('role', 'maitre')->firstOrFail();
        $this->assertSame($disciple->id, $account->disciple_id);
        $this->assertSame($this->dan->id, $account->grade_id);
        $this->assertSame('SEG-0100', $account->matricule);
        $this->assertNull($disciple->fresh()->archived_at); // l'athlète reste disciple

        // Une seule ligne : le disciple ceinture noire, marqué maître de sa salle.
        $page = $this->actingAs($this->ligueUser)->get(route('admin.ceintures-noires.index'))->assertOk()->assertSee('Maître de Dojo Konaté');
        $this->assertSame(1, substr_count($page->getContent(), '<span class="fw-semibold">Bakary KONATE</span>'));

        // Le maître de la salle mère voit la nouvelle salle dans ses salles dérivées.
        $maitreMere = User::factory()->create(['role' => 'maitre', 'salle_id' => $mere->id, 'ligue_id' => $this->ligue->id, 'status' => 'active']);
        $this->actingAs($maitreMere)->get(route('admin.salles-derivees.index'))->assertOk()->assertSee('Dojo Konaté');
    }

    public function test_manual_black_belt_becomes_maitre_of_an_existing_salle(): void
    {
        $manuelle = $this->manuelle();
        $libre = Salle::create(['nom' => 'Dojo Libre', 'ligue_id' => $this->ligue->id, 'active' => true]);

        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.make-maitre'), [
            'kind' => 'manuelle', 'id' => $manuelle->id, 'salle_id' => $libre->id, 'telephone' => '70998877', 'compte' => 1,
        ])->assertSessionHas('success');

        $account = User::where('salle_id', $libre->id)->where('role', 'maitre')->firstOrFail();
        $this->assertSame('70998877', $account->phone);
        $this->assertNotNull($manuelle->fresh()->archived_at); // remplacée par le compte
        $page = $this->actingAs($this->ligueUser)->get(route('admin.ceintures-noires.index'))->assertOk();
        $this->assertSame(1, substr_count(mb_strtolower($page->getContent()), '<span class="fw-semibold">bakary konaté</span>'));

        // Salle déjà pourvue d'un compte maître : refusé.
        $other = $this->athlete($this->dan);
        $this->actingAs($this->ligueUser)->post(route('admin.ceintures-noires.make-maitre'), [
            'kind' => 'disciple', 'id' => $other->id, 'salle_id' => $libre->id, 'telephone' => '76112233', 'compte' => 1,
        ])->assertSessionHas('error');
        $this->assertSame(1, User::where('salle_id', $libre->id)->where('role', 'maitre')->count());
    }
}
