<?php

namespace Tests\Feature;

use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\GradePassageSession;
use App\Models\Ligue;
use App\Models\Permission;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Passage de grade : une candidature est validée d'office dès que ses frais sont soldés ;
 * seules les candidatures validées sont notées ; l'attestation suit le résultat (ADMIS).
 */
class GradePassageValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $ligueUser;
    private Disciple $disciple;
    private Grade $grade;
    private Federation $federation;
    private Ligue $ligue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $this->federation->id]);
        $salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->disciple = Disciple::create(['prenom' => 'Awa', 'nom' => 'DIARRA', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id]);
        $this->grade = Grade::create(['nom_grade' => '8e Keup', 'ceinture' => 'Jaune', 'type_grade' => 'KEUP', 'niveau' => 2, 'federation_id' => $this->federation->id]);
        $this->ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(Permission::pluck('slug')->all());
    }

    private function newSession(float $frais): GradePassageSession
    {
        return GradePassageSession::create(['date_session' => now()->addMonth()->toDateString(), 'lieu' => 'Ségou', 'type_grade' => 'KEUP',
            'frais_participation' => $frais, 'bareme' => 20, 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id]);
    }

    private function pay(GradePassageSession $session, $candidate, float $montant)
    {
        return $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.candidats.pay', [$session, $candidate]), [
            'montant' => $montant, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString(),
        ]);
    }

    public function test_paid_candidature_is_validated_automatically_then_graded(): void
    {
        $session = $this->newSession(5000);
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.candidats.add', $session), [
            'disciple_id' => $this->disciple->id, 'proposed_grade_id' => $this->grade->id,
        ])->assertSessionHas('success');
        $candidate = $session->candidats()->first();
        $this->assertSame('EN_ATTENTE', $candidate->statut);

        // Pas encore notée : l'examen ne la montre pas et refuse les notes.
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.examen', ['session' => $session->id]))
            ->assertOk()->assertDontSee('DIARRA')->assertSee('1 candidature(s) en attente de paiement', false);
        $this->actingAs($this->ligueUser)->postJson(route('admin.grade-passages.candidats.notes', [$session, $candidate]), ['note_forme' => 15])->assertStatus(422);

        // Paiement partiel : toujours en attente.
        $this->pay($session, $candidate, 2000);
        $this->assertSame(['PARTIEL', 'EN_ATTENTE'], [$candidate->fresh()->statut_paiement, $candidate->fresh()->statut]);

        // Frais soldés : validée d'office, sans autre action.
        $this->pay($session, $candidate, 3000);
        $this->assertSame(['PAYE', 'VALIDE'], [$candidate->fresh()->statut_paiement, $candidate->fresh()->statut]);
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.examen', ['session' => $session->id]))->assertSee('DIARRA');

        // Pas d'attestation avant le résultat ; admise → attestation, la candidature reste validée.
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.candidats.attestation', [$session, $candidate]))->assertNotFound();
        $notes = ['note_forme' => 15, 'note_mouvement_base' => 14, 'note_poomsea' => 16, 'note_attaque_defense' => 12, 'note_combat' => 13];
        $this->actingAs($this->ligueUser)->postJson(route('admin.grade-passages.candidats.notes', [$session, $candidate]), $notes)
            ->assertOk()->assertJson(['resultat' => 'ADMIS', 'statut' => 'VALIDE']);
        $this->assertSame(['ADMIS', 'VALIDE'], [$candidate->fresh()->resultat, $candidate->fresh()->statut]);
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.candidats.attestation', [$session, $candidate]))->assertOk();

        // Ajournée : pas d'attestation, mais la candidature (payée) reste validée.
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.candidats.evaluate', [$session, $candidate]), ['resultat' => 'AJOURNE']);
        $this->assertSame(['AJOURNE', 'VALIDE'], [$candidate->fresh()->resultat, $candidate->fresh()->statut]);
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.candidats.attestation', [$session, $candidate]))->assertNotFound();
    }

    public function test_candidates_are_listed_by_grade_from_9th_to_1st_keup(): void
    {
        $session = $this->newSession(0);
        $salle = $this->disciple->salle;
        $grades = [];
        foreach ([1 => '9e Keup', 5 => '5e Keup', 9 => '1er Keup'] as $niveau => $nom) {
            $grades[$niveau] = Grade::create(['nom_grade' => $nom, 'ceinture' => 'C' . $niveau, 'type_grade' => 'KEUP', 'niveau' => $niveau * 10, 'federation_id' => $this->federation->id]);
        }
        // Ajoutés dans le désordre (et par ordre alphabétique inverse du grade).
        foreach ([['Zeinab', 9], ['Amadou', 1], ['Moussa', 5], ['Bintou', 1]] as [$prenom, $niveau]) {
            $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $this->disciple->id, 'nom' => 'TEST', 'prenom' => $prenom,
                'salle_id' => $salle->id, 'salle_nom' => $salle->nom, 'proposed_grade_id' => $grades[$niveau]->id,
                'proposed_grade_nom' => $grades[$niveau]->nom_grade, 'statut' => 'VALIDE', 'statut_paiement' => 'PAYE']);
        }
        $order = ['Amadou TEST', 'Bintou TEST', 'Moussa TEST', 'Zeinab TEST'];

        foreach ([route('admin.grade-passages.soumission', ['session' => $session->id]), route('admin.grade-passages.show', $session),
            route('admin.grade-passages.examen', ['session' => $session->id])] as $url) {
            $this->actingAs($this->ligueUser)->get($url)->assertOk()->assertSeeInOrder($order);
        }
    }

    public function test_free_session_validates_the_candidature_at_once(): void
    {
        $session = $this->newSession(0);
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.candidats.add', $session), [
            'disciple_id' => $this->disciple->id, 'proposed_grade_id' => $this->grade->id, 'frais_participation' => 0,
        ]);
        $this->assertSame(['PAYE', 'VALIDE'], [$session->candidats()->first()->statut_paiement, $session->candidats()->first()->statut]);
    }
}
