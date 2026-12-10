<?php

namespace Tests\Feature;

use App\Models\Disciple;
use App\Models\Federation;
use App\Models\GradePassageSession;
use App\Models\Ligue;
use App\Models\Permission;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un maître ne voit que les disciples de sa salle : aucune page qui lui est ouverte ne
 * doit montrer le disciple d'une autre salle de la même ligue.
 */
class MaitreScopeTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'admin/dashboard', 'admin/disciples', 'admin/disciples/create', 'admin/disciples/grades',
        'admin/mensualites', 'admin/grade-passages', 'admin/grade-passages/soumission',
        'admin/grade-passages/examen', 'admin/grade-passages/configuration', 'admin/grade-passages/fiche-notation.pdf',
        'admin/competitions', 'admin/competitions/create', 'admin/ceintures-noires', 'admin/salles',
        'admin/maitres', 'admin/pratiquants', 'admin/pratiquants/photos', 'admin/pratiquants/saisie',
        'admin/pratiquants/doublons', 'admin/pratiquants/maitres', 'admin/salles-arbre', 'admin/salles-derivees',
        'admin/cotisations-annuelles', 'admin/licences-regionales', 'admin/users', 'admin/signatures',
    ];

    public function test_a_maitre_never_sees_the_disciples_of_another_salle(): void
    {
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $federation->id]);
        $mine = Salle::create(['nom' => 'Dojo Maison', 'ligue_id' => $ligue->id, 'active' => true]);
        $other = Salle::create(['nom' => 'Dojo Voisin', 'ligue_id' => $ligue->id, 'active' => true]);

        foreach ([[$mine, 'Awa', 'MIENNE'], [$other, 'Zorro', 'INTRUS']] as [$salle, $prenom, $nom]) {
            Disciple::create(['prenom' => $prenom, 'nom' => $nom, 'nmle' => $nom . '-01', 'telephone' => $nom === 'INTRUS' ? '79990000' : null,
                'date_naissance' => '2010-01-15', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id]);
        }

        // Pire cas : le maître a toutes les permissions.
        $maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $mine->id, 'status' => 'active', 'is_active' => true]);
        $maitre->grantPermissions(Permission::pluck('slug')->all());

        // Session de passage de grade de la ligue : un candidat de chaque salle.
        $session = GradePassageSession::create(['date_session' => now()->addMonth()->toDateString(), 'lieu' => 'Ségou',
            'type_grade' => 'KEUP', 'federation_id' => $federation->id, 'ligue_id' => $ligue->id]);
        $candidates = [];
        foreach (Disciple::with('salle')->get() as $d) {
            $candidates[$d->nom] = $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $d->id,
                'nom' => $d->nom, 'prenom' => $d->prenom, 'salle_id' => $d->salle_id, 'salle_nom' => $d->salle->nom, 'statut' => 'VALIDE']);
        }

        $pages = array_merge(self::PAGES, [
            'admin/grade-passages/soumission?session=' . $session->id,
            'admin/grade-passages/' . $session->id,
        ]);
        $this->actingAs($maitre)->get('/admin/grade-passages/soumission?session=' . $session->id)->assertOk()->assertSee('MIENNE');

        $leaks = [];
        foreach ($pages as $page) {
            $response = $this->actingAs($maitre)->get('/' . $page);
            $body = (string) $response->getContent();
            if (str_contains($body, 'INTRUS') || str_contains($body, '79990000')) {
                $leaks[] = $page;
            }
        }

        $this->assertSame([], $leaks, 'Pages qui montrent le disciple d\'une autre salle : ' . implode(', ', $leaks));

        // Ni retirer, ni attester le candidat d'une autre salle ; ni inscrire le disciple d'une autre salle.
        $intrus = $candidates['INTRUS'];
        $this->actingAs($maitre)->delete(route('admin.grade-passages.candidats.remove', [$session, $intrus]))->assertForbidden();
        $this->actingAs($maitre)->get(route('admin.grade-passages.candidats.attestation', [$session, $intrus]))->assertForbidden();
        $this->assertNotNull($intrus->fresh());

        $other = Salle::create(['nom' => 'Dojo Lointain', 'ligue_id' => $ligue->id, 'active' => true]);
        $stranger = Disciple::create(['prenom' => 'Sira', 'nom' => 'ETRANGERE', 'date_inscription' => now()->toDateString(), 'salle_id' => $other->id]);
        $grade = \App\Models\Grade::create(['nom_grade' => '9e Keup', 'ceinture' => 'Blanche', 'type_grade' => 'KEUP', 'niveau' => 1, 'federation_id' => $federation->id]);
        $this->actingAs($maitre)->post(route('admin.grade-passages.candidats.add', $session), ['disciple_id' => $stranger->id, 'proposed_grade_id' => $grade->id])->assertNotFound();
        $this->assertFalse($session->candidats()->where('source_id', $stranger->id)->exists());
    }

    /**
     * Salle mère : son maître voit aussi les salles affiliées (à tous les niveaux) et leurs
     * disciples ; le maître d'une salle affiliée ne voit ni la salle mère ni ses voisines.
     */
    public function test_salle_mere_maitre_sees_affiliated_salles_and_not_the_other_way_round(): void
    {
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $federation->id]);
        $mere = Salle::create(['nom' => 'Dojo Mère', 'ligue_id' => $ligue->id, 'active' => true]);
        $fille = Salle::create(['nom' => 'Dojo Fille', 'ligue_id' => $ligue->id, 'active' => true, 'salle_mere_id' => $mere->id]);
        $petiteFille = Salle::create(['nom' => 'Dojo Petite', 'ligue_id' => $ligue->id, 'active' => true, 'salle_mere_id' => $fille->id]);
        $voisine = Salle::create(['nom' => 'Dojo Voisine', 'ligue_id' => $ligue->id, 'active' => true]);
        foreach ([[$mere, 'MERE'], [$fille, 'FILLE'], [$petiteFille, 'PETITE'], [$voisine, 'VOISINE']] as [$salle, $nom]) {
            Disciple::create(['prenom' => 'Eleve', 'nom' => $nom, 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id]);
        }
        $maitre = function (Salle $salle) {
            $user = User::factory()->create(['role' => 'maitre', 'salle_id' => $salle->id, 'status' => 'active', 'is_active' => true]);
            $user->grantPermissions(Permission::pluck('slug')->all());

            return $user;
        };
        $maitreMere = $maitre($mere);
        $maitreFille = $maitre($fille);

        // Maître de la salle mère : ses disciples, et ceux des salles affiliées à tous les niveaux.
        $this->actingAs($maitreMere)->get(route('admin.disciples.index'))->assertSee('MERE')->assertDontSee('FILLE')->assertDontSee('VOISINE');
        $this->actingAs($maitreMere)->get(route('admin.salles-derivees.index'))->assertOk()->assertSee('Dojo Fille')->assertSee('Dojo Petite')->assertDontSee('Dojo Voisine');
        $this->actingAs($maitreMere)->get(route('admin.salles-derivees.disciples', $fille))->assertOk()->assertSee('FILLE');
        $this->actingAs($maitreMere)->get(route('admin.salles-derivees.disciples', $petiteFille))->assertOk()->assertSee('PETITE');
        $this->actingAs($maitreMere)->get(route('admin.salles-derivees.disciples', $voisine))->assertForbidden();

        // Maître d'une salle affiliée : ses disciples ; ses propres affiliées ; jamais la mère ni la voisine.
        $this->actingAs($maitreFille)->get(route('admin.disciples.index'))->assertSee('FILLE')->assertDontSee('MERE')->assertDontSee('VOISINE');
        $this->actingAs($maitreFille)->get(route('admin.salles-derivees.disciples', $petiteFille))->assertOk()->assertSee('PETITE');
        $this->actingAs($maitreFille)->get(route('admin.salles-derivees.disciples', $mere))->assertForbidden();
        $this->actingAs($maitreFille)->get(route('admin.salles-derivees.disciples', $voisine))->assertForbidden();
        $this->actingAs($maitre($petiteFille))->get(route('admin.salles-derivees.index'))->assertForbidden(); // aucune salle affiliée

        // Ligue : toutes ses salles.
        $ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $ligue->id, 'status' => 'active', 'is_active' => true]);
        $ligueUser->grantPermissions(Permission::pluck('slug')->all());
        $this->actingAs($ligueUser)->get(route('admin.pratiquants.index', ['salles' => 'toutes']))
            ->assertSee('MERE')->assertSee('FILLE')->assertSee('PETITE')->assertSee('VOISINE');
    }
}
