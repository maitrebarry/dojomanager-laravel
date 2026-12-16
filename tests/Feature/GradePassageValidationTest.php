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

    public function test_checked_candidates_are_admitted_at_once_and_promoted_at_closure(): void
    {
        $session = $this->newSession(0);
        $salle = $this->disciple->salle;
        $neuvieme = Grade::create(['nom_grade' => '9e Keup', 'ceinture' => 'Blanche', 'type_grade' => 'KEUP', 'niveau' => 1, 'federation_id' => $this->federation->id]);
        $this->disciple->update(['grade_id' => $neuvieme->id]);
        $autre = Disciple::create(['prenom' => 'Moussa', 'nom' => 'KEITA', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id, 'grade_id' => $neuvieme->id]);
        $impaye = Disciple::create(['prenom' => 'Fanta', 'nom' => 'COULIBALY', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id]);

        $make = fn (Disciple $d, string $statut) => $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $d->id,
            'nom' => $d->nom, 'prenom' => $d->prenom, 'salle_id' => $salle->id, 'salle_nom' => $salle->nom,
            'proposed_grade_id' => $this->grade->id, 'proposed_grade_nom' => $this->grade->nom_grade,
            'statut' => $statut, 'statut_paiement' => $statut === 'VALIDE' ? 'PAYE' : 'NON_PAYE']);
        $a = $make($this->disciple, 'VALIDE');
        $b = $make($autre, 'VALIDE');
        $c = $make($impaye, 'EN_ATTENTE');

        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.examen', ['session' => $session->id]))
            ->assertOk()->assertSee('Admettre les cochés');

        // Admis d'un coup, sans notes ; la candidature non validée est ignorée.
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.decide', $session), ['candidate_ids' => [$a->id, $c->id], 'resultat' => 'ADMIS'])
            ->assertSessionHas('success')->assertSessionHas('warning');
        $this->assertSame('ADMIS', $a->fresh()->resultat);
        $this->assertNull($a->fresh()->moyenne_generale);
        $this->assertNull($c->fresh()->resultat);
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.decide', $session), ['candidate_ids' => [$b->id], 'resultat' => 'AJOURNE']);
        $this->assertSame('AJOURNE', $b->fresh()->resultat);

        // Tous évalués : la clôture est proposée ; l'admis passe au grade visé, avec la date de la session.
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.examen', ['session' => $session->id]))->assertSee('Notation 2/2', false)->assertSee('Finaliser');
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.finalize', $session))->assertSessionHas('success');
        $this->assertSame($this->grade->id, $this->disciple->fresh()->grade_id);
        $this->assertTrue($this->disciple->gradeHistoriques()->where('grade_id', $this->grade->id)
            ->whereDate('date_obtention', $session->date_session)->exists());
        $this->assertSame($neuvieme->id, $autre->fresh()->grade_id);

        // La licence régionale suit : le nouveau grade porte la date de la session, signée par le DTN jusqu'à lui.
        \App\Models\LicencePaiement::create(['reference' => 'LR-T', 'disciple_id' => $this->disciple->id, 'ligue_id' => $this->ligue->id,
            'annee' => now()->year, 'salle_id' => $salle->id, 'salle_nom' => $salle->nom, 'montant' => 0, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString()]);
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('ligues/dtn.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $this->ligue->update(['signature_dtn' => 'ligues/dtn.png']);
        $card = $this->actingAs($this->ligueUser)->get(route('admin.licences.disciples', ['ids' => $this->disciple->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<td>' . $session->date_session->format('d/m/Y') . '</td>', $card);
        $this->assertSame(2, substr_count($card, 'alt="Signature du DTN"'));   // 9e et 8e Keup

        // Licence de la salle (imprimée par le maître) : grade actuel et date d'obtention, avec sa signature.
        $maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $salle->id, 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $maitre->grantPermissions(['DISCIPLE_READ']);
        \App\Models\Signature::create(['user_id' => $maitre->id, 'role' => 'maitre', 'salle_id' => $salle->id, 'ligue_id' => $this->ligue->id,
            'master_name' => 'Maître Test', 'signature_data' => 'data:image/png;base64,iVBORw0KGgo=']);
        $planche = $this->actingAs($maitre)->get(route('admin.licences.disciples', ['ids' => $this->disciple->id]))->assertOk();
        $planche->assertSee('<div><strong>Grade</strong><span>8e Keup</span></div>', false)
            ->assertSeeInOrder(['<td>8e Keup</td>', '<td>' . $session->date_session->format('d/m/Y') . '</td>', 'Maître Test'], false);

        // Session close : plus de décision ni de seconde clôture.
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.decide', $session), ['candidate_ids' => [$b->id], 'resultat' => 'ADMIS'])->assertStatus(422);
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.finalize', $session))->assertStatus(422);

        // Finalisée trop tôt : on la rouvre, on fait passer le candidat oublié et on finalise de nouveau.
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.examen', ['session' => $session->id]))->assertSee('Rouvrir la session');
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.reopen', $session))
            ->assertRedirect(route('admin.grade-passages.examen', ['session' => $session->id]));
        $this->assertFalse($session->fresh()->finalisee);
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.decide', $session), ['candidate_ids' => [$b->id], 'resultat' => 'ADMIS'])->assertSessionHas('success');
        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.finalize', $session))->assertSessionHas('success');
        $this->assertSame($this->grade->id, $autre->fresh()->grade_id);
        $this->assertSame($this->grade->id, $this->disciple->fresh()->grade_id);   // déjà promu : inchangé
        $this->assertSame(1, $this->disciple->gradeHistoriques()->where('grade_id', $this->grade->id)->count());
    }

    public function test_exam_can_be_filtered_by_salle_and_mixed_by_groups_grade_by_grade(): void
    {
        $session = $this->newSession(0);
        $salleA = $this->disciple->salle;
        $salleB = Salle::create(['nom' => 'Dojo B', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $neuvieme = Grade::create(['nom_grade' => '9e Keup', 'ceinture' => 'Blanche', 'type_grade' => 'KEUP', 'niveau' => 1, 'federation_id' => $this->federation->id]);
        // 8e Keup ($this->grade) ajoutés en premier, pour vérifier que le 9e passe quand même avant.
        foreach ([[$this->grade, $salleA, ['H1', 'H2']], [$this->grade, $salleB, ['K1']],
            [$neuvieme, $salleA, ['A1', 'A2', 'A3', 'A4']], [$neuvieme, $salleB, ['B1', 'B2']]] as [$grade, $salle, $names]) {
            foreach ($names as $prenom) {
                $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $this->disciple->id, 'nom' => 'TEST', 'prenom' => $prenom,
                    'salle_id' => $salle->id, 'salle_nom' => $salle->nom, 'proposed_grade_id' => $grade->id,
                    'proposed_grade_nom' => $grade->nom_grade, 'statut' => 'VALIDE', 'statut_paiement' => 'PAYE']);
            }
        }
        $url = fn (array $q) => route('admin.grade-passages.examen', ['session' => $session->id] + $q);

        // Filtre par salle.
        $this->actingAs($this->ligueUser)->get($url(['salle' => $salleB->id]))->assertOk()
            ->assertSee('B1 TEST')->assertDontSee('A1 TEST');

        // Mixé par 3, grade par grade : tout le 9e Keup (A1 A2 A3 | B1 B2 | A4), puis le 8e (H1 H2 | K1).
        $this->actingAs($this->ligueUser)->get($url(['ordre' => 'mix', 'par' => 3]))->assertOk()
            ->assertSeeInOrder(['Groupe 1 — 9e Keup — Dojo A', 'A1 TEST', 'A3 TEST', 'Groupe 2 — 9e Keup — Dojo B', 'B1 TEST', 'B2 TEST',
                'Groupe 3 — 9e Keup — Dojo A', 'A4 TEST', 'Groupe 4 — 8e Keup — Dojo A', 'H1 TEST', 'H2 TEST', 'Groupe 5 — 8e Keup — Dojo B', 'K1 TEST']);

        // Salle par salle, grade par grade.
        $this->actingAs($this->ligueUser)->get($url(['ordre' => 'salle']))->assertOk()
            ->assertSeeInOrder(['9e Keup — Dojo A', 'A4 TEST', '9e Keup — Dojo B', 'B2 TEST', '8e Keup — Dojo A', 'H2 TEST', '8e Keup — Dojo B', 'K1 TEST']);

        // Fiche imprimée : même filtre et même ordre.
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.fiche-notation', ['session' => $session->id, 'ordre' => 'mix', 'par' => 5]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->ligueUser)->get(route('admin.grade-passages.fiche-notation', ['session' => $session->id, 'salle' => $salleA->id]))
            ->assertOk();
    }

    public function test_closure_dates_the_grade_of_an_admitted_disciple_already_promoted_by_hand(): void
    {
        $session = $this->newSession(0);
        $salle = $this->disciple->salle;
        $septieme = Grade::create(['nom_grade' => '7e Keup', 'ceinture' => 'Orange', 'type_grade' => 'KEUP', 'niveau' => 3, 'federation_id' => $this->federation->id]);
        $this->disciple->update(['grade_id' => $septieme->id]);   // monté à la main au-delà du grade visé (8e Keup)
        $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $this->disciple->id, 'nom' => 'DIARRA', 'prenom' => 'Awa',
            'salle_id' => $salle->id, 'salle_nom' => $salle->nom, 'proposed_grade_id' => $this->grade->id, 'proposed_grade_nom' => $this->grade->nom_grade,
            'statut' => 'VALIDE', 'statut_paiement' => 'PAYE', 'resultat' => 'ADMIS']);

        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.finalize', $session))->assertSessionHas('success');

        $this->assertSame($septieme->id, $this->disciple->fresh()->grade_id);   // pas de rétrogradation
        $this->assertTrue($this->disciple->gradeHistoriques()->where('grade_id', $this->grade->id)
            ->whereDate('date_obtention', $session->date_session)->exists());   // mais la date du 8e Keup est connue
    }

    public function test_two_day_session_dates_each_grade_with_its_day(): void
    {
        // Jour 1 : 28/06 jusqu'au 7e Keup ; jour 2 : 29/06 à partir du 6e Keup.
        $sixieme = Grade::create(['nom_grade' => '6e Keup', 'ceinture' => 'Verte', 'type_grade' => 'KEUP', 'niveau' => 4, 'federation_id' => $this->federation->id]);
        $session = GradePassageSession::create(['date_session' => '2026-06-28', 'date_session_2' => '2026-06-29', 'jour2_grade_id' => $sixieme->id, 'lieu' => 'Ségou',
            'type_grade' => 'KEUP', 'frais_participation' => 0, 'bareme' => 20, 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id]);
        $salle = $this->disciple->salle;
        $moussa = Disciple::create(['prenom' => 'Moussa', 'nom' => 'KONE', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id]);
        foreach ([[$this->disciple, $this->grade], [$moussa, $sixieme]] as [$d, $g]) {
            $session->candidats()->create(['candidate_type' => 'DISCIPLE', 'source_id' => $d->id, 'nom' => $d->nom, 'prenom' => $d->prenom,
                'salle_id' => $salle->id, 'salle_nom' => $salle->nom, 'proposed_grade_id' => $g->id, 'proposed_grade_nom' => $g->nom_grade,
                'statut' => 'VALIDE', 'statut_paiement' => 'PAYE', 'resultat' => 'ADMIS']);
        }
        $this->assertSame('28/06/2026 et 29/06/2026', $session->datesLabel());

        $this->actingAs($this->ligueUser)->post(route('admin.grade-passages.finalize', $session))->assertSessionHas('success');

        $this->assertSame('2026-06-28', $this->disciple->fresh()->date_obtention_grade->format('Y-m-d'));
        $this->assertSame('2026-06-29', $moussa->fresh()->date_obtention_grade->format('Y-m-d'));
        $this->assertTrue($moussa->gradeHistoriques()->where('grade_id', $sixieme->id)->whereDate('date_obtention', '2026-06-29')->exists());

        // Le second jour doit suivre le premier, et va avec son grade.
        $this->actingAs($this->ligueUser)->put(route('admin.grade-passages.update', $session), ['date_session' => '2026-06-28', 'date_session_2' => '2026-06-27',
            'lieu' => 'Ségou', 'type_grade' => 'KEUP', 'type_notation' => 'NOTE'])->assertSessionHasErrors(['date_session_2', 'jour2_grade_id']);
    }
}
