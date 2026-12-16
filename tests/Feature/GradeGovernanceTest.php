<?php

namespace Tests\Feature;

use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Grade;
use App\Models\GradeChange;
use App\Models\GradeChangeRequest;
use App\Models\LicencePaiement;
use App\Models\Ligue;
use App\Models\Permission;
use App\Models\Salle;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contrôle des grades : fiche en saisie → le maître règle le grade ; licence payée → fiche
 * verrouillée, demande motivée décidée par le président de la ligue (ou GRADES_VALIDER) ;
 * dates des grades atteints avec GRADES_DATES ; journal de tous les changements.
 */
class GradeGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private Federation $federation;
    private Ligue $ligue;
    private Salle $salle;
    private User $maitre;
    private User $president;
    private User $secretaire;
    private array $grades = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue test', 'federation_id' => $this->federation->id]);
        $this->salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        foreach ([1 => '9e Keup', 2 => '8e Keup', 3 => '7e Keup'] as $niveau => $nom) {
            $this->grades[$niveau] = Grade::create(['nom_grade' => $nom, 'ceinture' => 'C' . $niveau, 'type_grade' => 'KEUP', 'niveau' => $niveau, 'federation_id' => $this->federation->id]);
        }
        $this->maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => $this->salle->id, 'ligue_id' => $this->ligue->id, 'federation_id' => $this->federation->id, 'status' => 'active', 'is_active' => true]);
        $this->maitre->grantPermissions(['DISCIPLE_READ', 'DISCIPLE_UPDATE', 'GRADES_READ']);
        $ligueUser = fn (?string $fonction) => tap(User::factory()->create(['role' => 'ligue', 'fonction' => $fonction, 'ligue_id' => $this->ligue->id,
            'federation_id' => $this->federation->id, 'status' => 'active', 'is_active' => true]))
            ->grantPermissions(Permission::whereNotIn('slug', ['GRADES_VALIDER', 'GRADES_DATES'])->pluck('slug')->all());
        $this->president = $ligueUser('PRESIDENT_LIGUE');
        $this->secretaire = $ligueUser('SEGAL_LIGUE');
    }

    private function disciple(bool $licencePayee): Disciple
    {
        $d = Disciple::create(['prenom' => 'Awa', 'nom' => 'DIARRA', 'date_inscription' => now()->toDateString(),
            'salle_id' => $this->salle->id, 'grade_id' => $this->grades[1]->id]);
        if ($licencePayee) {
            LicencePaiement::create(['reference' => 'LR-' . $d->id, 'disciple_id' => $d->id, 'ligue_id' => $this->ligue->id, 'annee' => now()->year,
                'salle_id' => $this->salle->id, 'salle_nom' => $this->salle->nom, 'montant' => 2000, 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString()]);
        }

        return $d;
    }

    private function promote(Disciple $d, string $motif = '')
    {
        return $this->actingAs($this->maitre)->post(route('admin.disciples.grades.apply'), [
            'disciple_ids' => [$d->id], 'update_mode' => 'next', 'motif' => $motif,
        ]);
    }

    public function test_maitre_sets_the_grade_freely_until_the_licence_is_paid(): void
    {
        $d = $this->disciple(false);
        $this->promote($d)->assertSessionHas('success');

        $this->assertSame($this->grades[2]->id, $d->fresh()->grade_id);
        $this->assertTrue(GradeChange::where('disciple_id', $d->id)->where('source', 'SAISIE')->exists());
        $this->assertSame(0, GradeChangeRequest::count());
    }

    public function test_locked_disciple_goes_through_a_request_decided_by_the_president(): void
    {
        $d = $this->disciple(true);

        // Sans motif : refusé ; avec motif : demande, grade inchangé.
        $this->promote($d)->assertSessionHas('warning');
        $this->promote($d, 'Grade obtenu au stage national')->assertSessionHas('success');
        $this->assertSame($this->grades[1]->id, $d->fresh()->grade_id);
        $demande = GradeChangeRequest::firstOrFail();
        $this->assertSame([GradeChangeRequest::PENDING, $this->grades[2]->id], [$demande->statut, $demande->requested_grade_id]);
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertOk()->assertSee('Demande : 8e Keup');

        // Une seconde demande n'est pas empilée.
        $this->promote($d, 'Encore')->assertSessionHas('success');
        $this->assertSame(1, GradeChangeRequest::count());

        // La fiche ne permet pas de contourner le verrou.
        $this->actingAs($this->maitre)->put(route('admin.disciples.update', $d), [
            'prenom' => 'Awa', 'nom' => 'DIARRA', 'date_inscription' => now()->toDateString(), 'salle_id' => $this->salle->id, 'grade_id' => $this->grades[3]->id,
        ])->assertSessionHasErrors('grade_id');
        $this->assertSame($this->grades[1]->id, $d->fresh()->grade_id);

        // Un membre de la ligue sans la permission voit la demande mais ne décide pas.
        $this->actingAs($this->secretaire)->get(route('admin.grade-changes.index'))->assertOk()
            ->assertSee('Grade obtenu au stage national')->assertDontSee('title="Accepter"', false);
        $this->actingAs($this->secretaire)->post(route('admin.grade-changes.accept', $demande))->assertForbidden();

        // Le président accepte : grade, date (licence) et journal.
        $this->actingAs($this->president)->post(route('admin.grade-changes.accept', $demande), ['decision_note' => 'Vu'])->assertSessionHas('success');
        $this->assertSame($this->grades[2]->id, $d->fresh()->grade_id);
        $this->assertSame(GradeChangeRequest::ACCEPTED, $demande->fresh()->statut);
        $this->assertTrue($d->gradeHistoriques()->where('grade_id', $this->grades[2]->id)->exists());
        $this->assertTrue(GradeChange::where('disciple_id', $d->id)->where('source', 'DEMANDE')->where('request_id', $demande->id)->exists());
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertSee('Acceptée');

        // Une personne à qui le président donne la permission décide aussi ; refuser demande une note.
        $this->promote($d, 'Passage au 7e');
        $autre = GradeChangeRequest::where('statut', GradeChangeRequest::PENDING)->firstOrFail();
        $this->secretaire->grantPermissions(['GRADES_VALIDER']);
        $this->actingAs($this->secretaire->fresh())->post(route('admin.grade-changes.refuse', $autre))->assertSessionHasErrors('decision_note');
        $this->actingAs($this->secretaire->fresh())->post(route('admin.grade-changes.refuse', $autre), ['decision_note' => 'Pas de passage enregistré'])->assertSessionHas('success');
        $this->assertSame([GradeChangeRequest::REFUSED, $this->grades[2]->id], [$autre->fresh()->statut, $d->fresh()->grade_id]);
    }

    public function test_dates_of_a_locked_disciple_need_the_permission_and_are_logged(): void
    {
        $d = $this->disciple(true);
        $d->update(['grade_id' => $this->grades[2]->id]);

        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertOk()->assertDontSee(route('admin.disciples.grades.history', $d));
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.history', $d))->assertForbidden();

        $this->maitre->grantPermissions(['GRADES_DATES']);
        $maitre = $this->maitre->fresh();
        $this->actingAs($maitre)->get(route('admin.disciples.grades.index'))->assertSee(route('admin.disciples.grades.history', $d));
        $this->actingAs($maitre)->post(route('admin.disciples.grades.history.save', $d), ['dates' => [
            $this->grades[1]->id => '2024-01-15', $this->grades[2]->id => '2025-06-20', $this->grades[3]->id => '2026-01-01',
        ]])->assertSessionHas('success');

        $dates = $d->gradeHistoriques()->pluck('date_obtention', 'grade_id')->map->format('Y-m-d');
        $this->assertSame('2024-01-15', $dates[$this->grades[1]->id]);
        $this->assertSame('2025-06-20', $dates[$this->grades[2]->id]);
        $this->assertArrayNotHasKey($this->grades[3]->id, $dates->all());   // grade pas encore atteint : ignoré
        $this->assertSame($this->grades[2]->id, $d->fresh()->grade_id);

        $log = GradeChange::where('disciple_id', $d->id)->where('source', 'DATES')->firstOrFail();
        $this->assertStringContainsString('8e Keup : — → 20/06/2025', $log->details);
        $this->actingAs($this->president)->get(route('admin.grade-changes.index', ['source' => 'DATES']))->assertOk()->assertSee('8e Keup : — → 20/06/2025');
    }

    public function test_date_correction_request_opens_the_dates_once_then_closes(): void
    {
        $d = $this->disciple(true);
        $d->update(['grade_id' => $this->grades[2]->id]);
        $history = route('admin.disciples.grades.history', $d);

        // Verrouillée, sans permission : on demande la rectification (motif obligatoire).
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertOk()
            ->assertSee('Demander la rectification des dates')->assertDontSee($history);
        $this->actingAs($this->maitre)->post(route('admin.disciples.grades.request-dates', $d), ['motif' => ''])->assertSessionHas('warning');
        $this->actingAs($this->maitre)->post(route('admin.disciples.grades.request-dates', $d), ['motif' => 'Le 8e Keup date du 20/06/2025'])->assertSessionHas('success');
        $demande = GradeChangeRequest::where('type', GradeChangeRequest::TYPE_DATES)->firstOrFail();
        $this->actingAs($this->maitre)->get($history)->assertForbidden();

        // La ligue voit une rectification (pas un changement de grade) et l'accepte : le grade ne bouge pas.
        $this->actingAs($this->president)->get(route('admin.grade-changes.index'))->assertSee('Rectification des dates');
        $this->actingAs($this->president)->post(route('admin.grade-changes.accept', $demande))->assertSessionHas('success');
        $this->assertSame($this->grades[2]->id, $d->fresh()->grade_id);

        // Ouverte une fois : le bouton « Corriger » apparaît, la page aussi.
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertSee($history);
        $this->actingAs($this->maitre)->get($history)->assertOk()->assertSee('usage unique');
        $this->actingAs($this->maitre)->post(route('admin.disciples.grades.history.save', $d), ['dates' => [$this->grades[2]->id => '2025-06-20']])
            ->assertRedirect(route('admin.disciples.grades.index'));
        $this->assertSame('2025-06-20', $d->gradeHistoriques()->where('grade_id', $this->grades[2]->id)->value('date_obtention')->format('Y-m-d'));
        $this->assertNotNull($demande->fresh()->used_at);
        $this->assertTrue(GradeChange::where('source', 'DATES')->where('request_id', $demande->id)->exists());

        // Puis refermée.
        $this->actingAs($this->maitre)->get($history)->assertForbidden();
        $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertDontSee($history)->assertSee('Faite');
    }

    public function test_president_cancels_a_wrongly_accepted_change(): void
    {
        // Cas réel : passation 9e → 8e, puis demande acceptée par erreur 8e → 7e.
        $d = $this->disciple(true);
        $d->update(['grade_id' => $this->grades[2]->id, 'date_obtention_grade' => '2026-06-28']);
        $d->gradeHistoriques()->create(['grade_id' => $this->grades[2]->id, 'date_obtention' => '2026-06-28']);
        $this->promote($d, 'Rectification de date');
        $this->actingAs($this->president)->post(route('admin.grade-changes.accept', GradeChangeRequest::firstOrFail()))->assertSessionHas('success');
        $this->assertSame($this->grades[3]->id, $d->fresh()->grade_id);
        $change = GradeChange::where('source', 'DEMANDE')->firstOrFail();

        // Le maître et le secrétaire ne peuvent pas annuler ; le motif est obligatoire.
        $this->actingAs($this->secretaire)->post(route('admin.grade-changes.revert', $change), ['motif' => 'x'])->assertForbidden();
        $this->actingAs($this->president)->get(route('admin.grade-changes.index'))->assertSee(route('admin.grade-changes.revert', $change), false);
        $this->actingAs($this->president)->post(route('admin.grade-changes.revert', $change))->assertSessionHas('warning');

        $this->actingAs($this->president)->post(route('admin.grade-changes.revert', $change), ['motif' => 'Acceptée par erreur'])->assertSessionHas('success');
        $d->refresh();
        $this->assertSame($this->grades[2]->id, $d->grade_id);
        $this->assertSame('2026-06-28', $d->date_obtention_grade?->format('Y-m-d') ?? substr((string) $d->getRawOriginal('date_obtention_grade'), 0, 10));
        $this->assertFalse($d->gradeHistoriques()->where('grade_id', $this->grades[3]->id)->exists());
        $this->assertNotNull($change->fresh()->reverted_at);
        $this->assertSame(GradeChangeRequest::CANCELLED, GradeChangeRequest::firstOrFail()->statut);
        $this->assertTrue(GradeChange::where('source', 'DIRECT')->where('to_grade_id', $this->grades[2]->id)->where('details', 'like', '%Acceptée par erreur%')->exists());

        // Pas deux fois.
        $this->actingAs($this->president)->post(route('admin.grade-changes.revert', $change), ['motif' => 'encore'])->assertSessionHas('error');
        $this->actingAs($this->president)->get(route('admin.grade-changes.index'))->assertDontSee(route('admin.grade-changes.revert', $change), false)->assertSee('Annulé');
    }

    public function test_grade_updates_page_checks_nobody_by_default(): void
    {
        $this->disciple(false);
        $html = $this->actingAs($this->maitre)->get(route('admin.disciples.grades.index'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*js-disciple-check[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="selectAll"[^>]*checked/', $html);
    }

    public function test_grade_update_takes_the_session_date_or_the_chosen_date(): void
    {
        // Admise (8e Keup) à une passation clôturée du 28/06 : la mise à jour prend la date de la session.
        $awa = $this->disciple(false);
        $session = \App\Models\GradePassageSession::create(['date_session' => '2026-06-28', 'lieu' => 'Ségou', 'type_grade' => 'KEUP', 'frais_participation' => 0,
            'bareme' => 20, 'federation_id' => $this->federation->id, 'ligue_id' => $this->ligue->id, 'finalisee' => true]);
        \App\Models\GradePassageCandidate::create(['session_id' => $session->id, 'candidate_type' => 'DISCIPLE', 'source_id' => $awa->id, 'nom' => 'DIARRA', 'prenom' => 'Awa',
            'salle_id' => $this->salle->id, 'current_grade_id' => $this->grades[1]->id, 'proposed_grade_id' => $this->grades[2]->id, 'resultat' => 'ADMIS']);
        // Pas de passation : date choisie.
        $moussa = $this->disciple(false);

        $this->actingAs($this->maitre)->post(route('admin.disciples.grades.apply'), [
            'disciple_ids' => [$awa->id, $moussa->id], 'update_mode' => 'next', 'date_obtention' => '2026-05-10',
        ])->assertSessionHas('success');

        $this->assertSame('2026-06-28', $awa->gradeHistoriques()->where('grade_id', $this->grades[2]->id)->value('date_obtention')->format('Y-m-d'));
        $this->assertSame('2026-06-28', $awa->fresh()->date_obtention_grade->format('Y-m-d'));
        $this->assertSame('2026-05-10', $moussa->gradeHistoriques()->where('grade_id', $this->grades[2]->id)->value('date_obtention')->format('Y-m-d'));

        // Date future refusée.
        $this->actingAs($this->maitre)->post(route('admin.disciples.grades.apply'), [
            'disciple_ids' => [$moussa->id], 'update_mode' => 'next', 'date_obtention' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('date_obtention');
    }
}
