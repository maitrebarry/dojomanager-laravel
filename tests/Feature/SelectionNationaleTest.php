<?php

namespace Tests\Feature;

use App\Models\Combat;
use App\Models\Competition;
use App\Models\Disciple;
use App\Models\Federation;
use App\Models\Ligue;
use App\Models\Salle;
use App\Models\SelectionNationale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sélection nationale : la ligue retient ses combattants (prospection des combats d'une de ses
 * compétitions ou ajout manuel), envoie la liste ; la fédération l'inscrit dans sa compétition.
 */
class SelectionNationaleTest extends TestCase
{
    use RefreshDatabase;

    private Ligue $ligue;
    private User $ligueUser;
    private User $fedUser;
    private Competition $tournoi;
    private Competition $national;
    private Disciple $awa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $this->ligue = Ligue::create(['nom' => 'Ligue de Ségou', 'federation_id' => $federation->id]);
        $salle = Salle::create(['nom' => 'Dojo A', 'ligue_id' => $this->ligue->id, 'active' => true]);
        $this->awa = Disciple::create(['prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'date_naissance' => '2004-03-02',
            'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id, 'nmle' => 'SEG-0001']);

        $this->ligueUser = User::factory()->create(['role' => 'ligue', 'ligue_id' => $this->ligue->id, 'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->fedUser = User::factory()->create(['role' => 'federation', 'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $this->ligueUser->grantPermissions(['COMPETITION_MANAGE']);
        $this->fedUser->grantPermissions(['COMPETITION_MANAGE']);

        // Tournoi de la ligue : une catégorie, finale jouée (Moussa bat Ibrahim).
        $this->tournoi = Competition::create(['nom' => 'Open de Ségou', 'date_competition' => '2026-11-28', 'ligue_id' => $this->ligue->id, 'federation_id' => $federation->id]);
        $cat = $this->tournoi->categories()->create(['groupe' => 'Seniors', 'sexe' => 'M', 'age_min' => 18, 'poids_max' => 68]);
        $moussa = $this->tournoi->athletes()->create(['category_id' => $cat->id, 'prenom' => 'Moussa', 'nom' => 'KONE', 'sexe' => 'M', 'date_naissance' => '2002-01-10', 'poids' => 66.4]);
        $ibrahim = $this->tournoi->athletes()->create(['category_id' => $cat->id, 'prenom' => 'Ibrahim', 'nom' => 'SANOGO', 'sexe' => 'M', 'age' => 22, 'poids' => 67.1]);
        Combat::create(['tour' => 'Finale', 'competition_id' => $this->tournoi->id, 'category_id' => $cat->id, 'round' => 1, 'position' => 1,
            'athlete1_id' => $moussa->id, 'athlete2_id' => $ibrahim->id, 'vainqueur_athlete_id' => $moussa->id]);

        // Compétition nationale (fédération, sans ligue).
        $this->national = Competition::create(['nom' => 'Championnat national', 'date_competition' => '2027-03-20', 'federation_id' => $federation->id]);
        $this->national->categories()->create(['groupe' => 'Seniors', 'sexe' => 'M', 'age_min' => 18, 'poids_max' => 68]);
    }

    public function test_full_flow_prospection_manual_send_and_register(): void
    {
        $this->actingAs($this->ligueUser)->get(route('admin.selections.index'))->assertOk()->assertSee(__('messages.selections.new'));
        // Championnat sur deux jours : la fin ne peut pas précéder le début.
        $this->post(route('admin.selections.store'), ['titre' => 'National 2027', 'date_competition' => '2027-03-20', 'date_fin' => '2027-03-19'])->assertSessionHasErrors('date_fin');
        $this->post(route('admin.selections.store'), ['titre' => 'National 2027', 'competition_id' => $this->national->id, 'date_competition' => '2027-03-20', 'date_fin' => '2027-03-21'])->assertRedirect();
        $selection = SelectionNationale::firstOrFail();
        $this->assertSame('20 → 21/03/2027', $selection->datesLabel());
        $this->assertSame('brouillon', $selection->statut);

        // Prospection : Moussa (or, 1 victoire) avant Ibrahim (argent).
        $this->get(route('admin.selections.prospection', $selection))->assertOk()
            ->assertSeeInOrder(['Seniors garçons -68 kg', 'Moussa KONE', 'Ibrahim SANOGO'])
            ->assertSee('id="catFilter"', false)->assertSee('value="c:', false)->assertSee('data-result="or"', false)->assertSee('js-pick-card', false);
        $ids = $this->tournoi->allAthletes()->orderBy('id')->pluck('id')->all();
        $this->post(route('admin.selections.prospection.add', $selection), ['competition_id' => $this->tournoi->id, 'athletes' => [$ids[0]], 'statut' => 'titulaire'])
            ->assertSessionHas('success');
        $this->post(route('admin.selections.prospection.add', $selection), ['competition_id' => $this->tournoi->id, 'athletes' => $ids, 'statut' => 'remplacant'])
            ->assertSessionHas('success', __('messages.selections.added', ['count' => 1]) . ' ' . __('messages.selections.already', ['count' => 1]));
        $moussa = $selection->athletes()->where('nom', 'KONE')->first();
        $this->assertSame(['combat', 'or', 1, 'Seniors', '-68 kg', 'titulaire'], [$moussa->source, $moussa->resultat, $moussa->victoires, $moussa->groupe, $moussa->categorie, $moussa->statut]);
        // Seul l'âge est connu (22 ans en 2026) : né « vers » le 1er janvier 2004.
        $this->assertSame('2004-01-01', $selection->athletes()->where('nom', 'SANOGO')->first()->date_naissance->toDateString());

        // Ajout manuel à partir d'un disciple : licence et salle reprises de sa fiche ; doublon refusé.
        $this->post(route('admin.selections.athletes.store', $selection), ['epreuve' => 'combat', 'disciple_id' => $this->awa->id, 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F',
            'poids' => 56.2, 'groupe' => 'Seniors', 'categorie' => '-57 kg', 'statut' => 'titulaire'])->assertSessionHas('success');
        $awa = $selection->athletes()->where('nom', 'BALLO')->first();
        $this->assertSame(['SEG-0001', 'Dojo A', '2004-03-02'], [$awa->numero_licence, $awa->club, $awa->date_naissance->toDateString()]);
        $this->post(route('admin.selections.athletes.store', $selection), ['epreuve' => 'combat', 'prenom' => 'awa', 'nom' => 'Ballo', 'sexe' => 'F', 'statut' => 'titulaire'])->assertSessionHasErrors('nom');

        // Poomsae : Moussa aussi en individuel (autre épreuve : accepté), et en paire mixte avec Awa ;
        // pas deux fois dans le même type ; le type est obligatoire.
        $poomsae = fn (array $d) => $this->post(route('admin.selections.athletes.store', $selection), $d + ['epreuve' => 'forme', 'statut' => 'titulaire']);
        $poomsae(['forme_type' => 'individuel', 'prenom' => 'Moussa', 'nom' => 'KONE', 'sexe' => 'M', 'date_naissance' => '2002-01-10', 'groupe' => 'Seniors -30', 'poids' => 66, 'categorie' => '-68 kg', 'equipe' => 'ignorée'])->assertSessionHas('success');
        $poomsae(['forme_type' => 'individuel', 'prenom' => 'Moussa', 'nom' => 'Koné', 'sexe' => 'M', 'date_naissance' => '2002-05-05'])->assertSessionHasErrors('nom');
        $poomsae(['forme_type' => 'paire', 'equipe' => 'Paire A', 'prenom' => 'Moussa', 'nom' => 'KONE', 'sexe' => 'M', 'date_naissance' => '2002-01-10', 'groupe' => 'Seniors -30'])->assertSessionHas('success');
        $poomsae(['forme_type' => 'paire', 'equipe' => 'Paire A', 'disciple_id' => $this->awa->id, 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'groupe' => 'Seniors -30'])->assertSessionHas('success');
        $poomsae(['prenom' => 'Sans', 'nom' => 'Type', 'sexe' => 'M'])->assertSessionHasErrors('forme_type');
        $individuel = $selection->athletes()->where('epreuve', 'forme')->where('forme_type', 'individuel')->first();
        $this->assertSame([null, null], [$individuel->categorie, $individuel->equipe]); // pas de poids ni d'équipe en individuel
        $this->get(route('admin.selections.show', $selection))->assertOk()
            ->assertSeeInOrder([__('messages.selections.section_combat'), 'Moussa KONE', 'Poomsae', 'Poomsae · Seniors -30 garçons · Individuel', 'Moussa KONE', 'Poomsae · Seniors -30 · Paire mixte', 'Paire A'])
            ->assertDontSee(__('messages.selections.team_incomplete', ['equipe' => 'Paire A', 'count' => 2, 'size' => 2]));

        // Délégation : chef (à partir d'un disciple, licence reprise) et coach ; ni inscrits au national ni doublés comme athlètes.
        $this->post(route('admin.selections.delegues.store', $selection), ['fonction' => 'coach', 'prenom' => 'Seydou', 'nom' => 'DIARRA', 'telephone' => '70000000'])->assertSessionHas('success');
        $this->post(route('admin.selections.delegues.store', $selection), ['personne' => 'd:' . $this->awa->id, 'fonction' => 'chef', 'prenom' => 'Awa', 'nom' => 'BALLO'])->assertSessionHas('success');

        // Le maître d'une salle et un membre du bureau de la ligue, proposés et liés ; une personne d'ailleurs est refusée.
        $salle = Salle::first();
        $maitre = User::factory()->create(['role' => 'maitre', 'name' => 'Ousmane DJIRÉ', 'phone' => '76112233', 'salle_id' => $salle->id, 'status' => 'active', 'is_active' => true]);
        $sg = User::factory()->create(['role' => 'ligue', 'name' => 'Mohamed Lamine DOUMBIA', 'fonction' => 'SEGAL_LIGUE', 'ligue_id' => $this->ligue->id, 'status' => 'active', 'is_active' => true]);
        $autreLigue = Ligue::create(['nom' => 'Ligue de Kayes', 'federation_id' => $this->ligue->federation_id]);
        $etranger = User::factory()->create(['role' => 'ligue', 'name' => 'Autre PERSONNE', 'ligue_id' => $autreLigue->id, 'status' => 'active', 'is_active' => true]);
        $this->get(route('admin.selections.show', $selection))->assertSee('Ousmane')->assertSee('Mohamed Lamine')->assertDontSee('Autre PERSONNE');
        $this->post(route('admin.selections.delegues.store', $selection), ['personne' => 'u:' . $maitre->id, 'fonction' => 'coach', 'prenom' => 'Ousmane', 'nom' => 'DJIRÉ'])->assertSessionHas('success');
        $this->post(route('admin.selections.delegues.store', $selection), ['personne' => 'u:' . $sg->id, 'fonction' => 'officiel', 'prenom' => 'Mohamed Lamine', 'nom' => 'DOUMBIA'])->assertSessionHas('success');
        $this->post(route('admin.selections.delegues.store', $selection), ['personne' => 'u:' . $etranger->id, 'fonction' => 'coach', 'prenom' => 'Autre', 'nom' => 'PERSONNE'])->assertSessionHasErrors('personne');
        $coachMaitre = $selection->delegues()->where('user_id', $maitre->id)->first();
        $this->assertSame(['maitre', 'Maître — Dojo A', '76112233'], [$coachMaitre->origine, $coachMaitre->qualite, $coachMaitre->telephone]);
        $this->assertSame(['bureau', __('messages.fonctions.SEGAL_LIGUE')], [$selection->delegues()->where('user_id', $sg->id)->value('origine'), $selection->delegues()->where('user_id', $sg->id)->value('qualite')]);
        $this->assertSame(['Mohamed Lamine', 'DOUMBIA'], \App\Http\Controllers\Admin\SelectionNationaleController::splitFullName('Mohamed Lamine DOUMBIA'));
        $this->assertSame(['Ousmane', 'Djiré'], \App\Http\Controllers\Admin\SelectionNationaleController::splitFullName('Ousmane Djiré'));
        $this->post(route('admin.selections.delegues.store', $selection), ['fonction' => 'inconnue', 'prenom' => 'X', 'nom' => 'Y'])->assertSessionHasErrors('fonction');
        $this->assertSame('SEG-0001', $selection->delegues()->where('fonction', 'chef')->value('numero_licence'));
        $coach = $selection->delegues()->where('fonction', 'coach')->first();
        $this->put(route('admin.selections.delegues.update', [$selection, $coach]), ['fonction' => 'arbitre', 'prenom' => 'Seydou', 'nom' => 'DIARRA'])->assertSessionHas('success');
        $this->assertSame('arbitre', $coach->fresh()->fonction);
        $this->get(route('admin.selections.show', $selection))->assertSeeInOrder([__('messages.selections.delegation'), __('messages.selections.fonction_chef'), 'Awa BALLO', __('messages.selections.fonction_arbitre'), 'Seydou DIARRA']);

        $this->get(route('admin.selections.show', $selection))->assertOk()->assertSeeInOrder(['Seniors garçons -68 kg', 'Moussa KONE', 'Seniors filles -57 kg', 'Awa BALLO']);
        $this->get(route('admin.selections.pdf', $selection))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('admin.selections.pdf', [$selection, 'version' => 'federation']))->assertOk()->assertHeader('content-type', 'application/pdf');
        // Liste à imprimer : l'essentiel seulement ; version fédération : licence, club, résultat, statut, observations.
        $selection->load(['ligue.federation', 'competition', 'athletes.salle', 'athletes.grade', 'delegues.grade']);
        $html = fn (bool $full) => view('admin.selections.pdf', ['full' => $full, 'selection' => $selection, 'groups' => ['combat' => $selection->athletes->groupBy(fn ($a) => 'X'), 'forme' => collect()],
            'forms' => ['label' => 'Poomsae'], 'delegation' => $selection->delegues, 'official' => \App\Http\Controllers\Admin\LicenceController::OFFICIAL, 'signature' => null, 'cachet' => null])->render();
        $this->assertStringNotContainsString(__('messages.selections.numero_licence'), $html(false));
        $this->assertStringNotContainsString(__('messages.selections.col_rank'), $html(false));
        $this->assertStringContainsString(__('messages.selections.numero_licence'), $html(true));
        $this->assertStringContainsString(__('messages.selections.col_rank'), $html(true));

        // Brouillon : invisible pour la fédération.
        $this->actingAs($this->fedUser)->get(route('admin.selections.show', $selection))->assertForbidden();

        // Envoi : plus modifiable par la ligue.
        $this->actingAs($this->ligueUser)->post(route('admin.selections.send', $selection))->assertSessionHas('success');
        $this->post(route('admin.selections.athletes.store', $selection), ['epreuve' => 'combat', 'prenom' => 'X', 'nom' => 'Y', 'sexe' => 'M', 'statut' => 'titulaire'])->assertForbidden();
        $this->post(route('admin.selections.delegues.store', $selection), ['fonction' => 'coach', 'prenom' => 'X', 'nom' => 'Y'])->assertForbidden();

        // Fédération : inscription des titulaires (Awa, Moussa), la ligue comme club.
        $this->actingAs($this->fedUser)->get(route('admin.selections.index'))->assertOk()->assertSee('National 2027');
        $this->get(route('admin.selections.show', $selection))->assertOk()->assertSee('Seydou DIARRA');
        $this->post(route('admin.selections.register', $selection), ['competition_id' => $this->national->id])->assertSessionHas('success');
        $inscrits = $this->national->allAthletes()->orderBy('nom')->get();
        $this->assertSame(['BALLO', 'KONE'], $inscrits->pluck('nom')->all()); // combattants seulement, pas les poomsae
        $this->assertSame(['Ligue de Ségou', 'Ligue de Ségou'], $inscrits->pluck('club')->all());
        $this->assertSame([null, 'Seniors|M'], $inscrits->pluck('groupe')->all()); // pas de « Seniors filles » au national
        $this->assertSame($this->awa->id, $inscrits->first()->disciple_id);
        $this->assertSame('inscrite', $selection->fresh()->statut);
    }

    public function test_manual_add_reuses_black_belts_and_competition_athletes(): void
    {
        $dan = \App\Models\Grade::create(['nom_grade' => '2e DAN', 'ceinture' => 'Noire', 'niveau' => 12, 'type_grade' => 'DAN', 'federation_id' => $this->ligue->federation_id]);
        $salle = Salle::first();
        $cn = \App\Models\CeintureNoireManuelle::create(['prenom' => 'Seydou', 'nom' => 'COULIBALY', 'sexe' => 'M', 'date_naissance' => '1998-05-04',
            'telephone' => '70000001', 'nmle' => 'SEG-CN-1', 'grade_id' => $dan->id, 'ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'salle_id' => $salle->id, 'date_obtention_grade' => '2020-06-01']);
        // Même personne qu'un disciple : proposée une seule fois (comme disciple).
        \App\Models\CeintureNoireManuelle::create(['prenom' => 'Awa', 'nom' => 'Ballo', 'sexe' => 'F', 'date_naissance' => '2004-03-02', 'ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'grade_id' => $dan->id, 'date_obtention_grade' => '2022-06-01']);
        $maitre = User::factory()->create(['name' => 'Ousmane DJIRÉ', 'role' => 'maitre', 'salle_id' => $salle->id, 'ligue_id' => $this->ligue->id,
            'grade_id' => $dan->id, 'phone' => '76000002', 'matricule' => 'SEG-M-1', 'status' => 'active', 'is_active' => true]);
        $selection = SelectionNationale::create(['ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'titre' => 'National']);

        $response = $this->actingAs($this->ligueUser)->get(route('admin.selections.show', $selection))->assertOk();
        $candidates = collect($response->viewData('candidates'))->keyBy('key');
        $this->assertTrue($candidates->has('d:' . $this->awa->id));
        $this->assertTrue($candidates->has('c:' . $cn->id));
        $this->assertTrue($candidates->has('u:' . $maitre->id));
        $this->assertSame(1, $candidates->filter(fn ($c) => $c['prenom'] === 'Awa' || $c['nom'] === 'Ballo')->count());
        $moussa = $candidates->first(fn ($c) => $c['nom'] === 'KONE');
        $this->assertSame('athlete', $moussa['kind']);
        $this->assertEquals(66.4, $moussa['poids']);
        $this->assertStringContainsString('Open de Ségou', $moussa['last']);
        $this->assertSame('2004-01-01', $candidates->first(fn ($c) => $c['nom'] === 'SANOGO')['date_naissance']); // âge déclaré 22 en 2026
        $base = ['epreuve' => 'combat', 'statut' => 'titulaire', 'sexe' => 'M', 'poids' => 74, 'groupe' => 'Seniors', 'categorie' => '-74 kg'];
        // Ceinture noire : grade, licence, téléphone, naissance et club repris.
        $this->post(route('admin.selections.athletes.store', $selection), $base + ['personne' => 'c:' . $cn->id, 'prenom' => 'Seydou', 'nom' => 'COULIBALY'])->assertSessionHas('success');
        $a = $selection->athletes()->where('nom', 'COULIBALY')->first();
        $this->assertSame([$dan->id, 'SEG-CN-1', '70000001', '1998-05-04', $salle->id, 'Dojo A'],
            [$a->grade_id, $a->numero_licence, $a->telephone, $a->date_naissance->toDateString(), $a->salle_id, $a->club]);
        // Compte maître ceinture noire.
        $this->post(route('admin.selections.athletes.store', $selection), $base + ['personne' => 'u:' . $maitre->id, 'prenom' => 'Ousmane', 'nom' => 'DJIRÉ'])->assertSessionHas('success');
        $this->assertSame('SEG-M-1', $selection->athletes()->where('nom', 'DJIRÉ')->value('numero_licence'));
        // Combattant d'une compétition de la ligue, sans fiche disciple.
        $this->post(route('admin.selections.athletes.store', $selection), $base + ['personne' => $moussa['key'], 'prenom' => 'Moussa', 'nom' => 'KONE'])->assertSessionHas('success');
        // Une clé inventée est refusée.
        $this->post(route('admin.selections.athletes.store', $selection), $base + ['personne' => 'c:999999', 'prenom' => 'X', 'nom' => 'Y'])->assertSessionHasErrors('personne');
        $this->assertSame(3, $selection->athletes()->count());

        // Déjà dans la liste, saisi à la main sans rien : complété à l'ouverture, sans écraser.
        $nu = $selection->athletes()->create(['epreuve' => 'combat', 'prenom' => 'seydou', 'nom' => 'Coulibaly', 'sexe' => 'M', 'statut' => 'titulaire', 'telephone' => '99999999', 'source' => 'manuel']);
        $ibra = $selection->athletes()->create(['epreuve' => 'combat', 'prenom' => 'Ibrahim', 'nom' => 'SANOGO', 'statut' => 'titulaire', 'source' => 'manuel']);
        $this->get(route('admin.selections.show', $selection))->assertOk()->assertViewHas('completed', 2);
        $nu->refresh();
        $this->assertSame([$dan->id, 'SEG-CN-1', '99999999', '1998-05-04', 'Dojo A'], [$nu->grade_id, $nu->numero_licence, $nu->telephone, $nu->date_naissance->toDateString(), $nu->club]);
        $this->assertEquals(67.1, $ibra->fresh()->poids);
        $this->get(route('admin.selections.show', $selection))->assertViewHas('completed', 0);

        // Cartes de licence : la ceinture noire et le compte maître sont retenus pour l'atelier.
        $this->assertSame($cn->id, $selection->athletes()->where('nom', 'COULIBALY')->value('ceinture_noire_id'));
        $this->assertSame($maitre->id, $selection->athletes()->where('nom', 'DJIRÉ')->value('user_id'));
        $cards = $this->get(route('admin.selections.show', $selection))->assertSee(__('messages.selections.cards'))->viewData('cards');
        $this->assertStringContainsString('manuelle_ids=' . $cn->id, urldecode($cards['athletes']));
        $this->assertStringContainsString('user_ids=' . $maitre->id, urldecode($cards['athletes']));
        $this->assertSame(['KONE', 'SANOGO'], $cards['athletes_without']->pluck('nom')->sort()->values()->all());

        // Fiches des combattants sans fiche : créées (matricule de la ligue), inscriptions reliées.
        $this->post(route('admin.selections.fiches', $selection))->assertSessionHas('success');
        $kone = $selection->athletes()->where('nom', 'KONE')->first();
        $this->assertNotNull($kone->disciple_id);
        $this->assertNotNull($kone->numero_licence);
        $this->assertSame($kone->disciple_id, \App\Models\CompetitionAthlete::where('nom', 'KONE')->value('disciple_id'));
        $cards = $this->get(route('admin.selections.show', $selection))->viewData('cards');
        $this->assertTrue($cards['athletes_without']->isEmpty());
        $this->get($cards['all'])->assertOk()->assertSee('KONE')->assertSee('COULIBALY');
        // Un VP (lecture seule) ou la fédération ne crée pas de fiches.
        $this->actingAs($this->fedUser)->post(route('admin.selections.fiches', $selection))->assertForbidden();
    }

    public function test_missing_infos_and_photos_are_shown_and_completed(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $salle = Salle::first();
        $selection = SelectionNationale::create(['ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'titre' => 'National']);
        $this->awa->update(['date_naissance' => '2004-01-01', 'telephone' => null]);
        $sans = Salle::sansSalleFor($this->ligue->id);
        $koro = Disciple::create(['prenom' => 'Koro', 'nom' => 'DIARRA', 'sexe' => 'F', 'date_inscription' => now()->toDateString(), 'salle_id' => $sans->id, 'nmle' => 'SEG-0002']);
        $awa = $selection->athletes()->create(['epreuve' => 'combat', 'disciple_id' => $this->awa->id, 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'statut' => 'titulaire', 'source' => 'manuel']);
        $libre = $selection->athletes()->create(['epreuve' => 'combat', 'prenom' => 'Sali', 'nom' => 'KEITA', 'sexe' => 'F', 'statut' => 'titulaire', 'source' => 'manuel']);
        $chef = $selection->delegues()->create(['fonction' => 'chef', 'prenom' => 'Bakary', 'nom' => 'SIDIBE']);

        // Ce qui manque est affiché, avec le compteur de fiches complètes.
        $this->assertContains('photo', \App\Support\SelectionFiche::missing($awa->fresh()));
        $this->assertContains('fiche', \App\Support\SelectionFiche::missing($libre));
        $this->assertSame(['fiche', 'photo', 'grade', 'telephone'], \App\Support\SelectionFiche::missing($chef));
        $this->actingAs($this->ligueUser)->get(route('admin.selections.show', $selection))->assertOk()
            ->assertSee(__('messages.selections.fiches_complete', ['done' => 0, 'total' => 3]))
            ->assertSee('data-missing="fiche photo', false)
            ->assertSee('name="photo_file"', false);

        // Photo et infos saisies dans la sélection : sur la fiche du disciple (pour sa carte).
        $base = ['epreuve' => 'combat', 'statut' => 'titulaire', 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'poids' => 55, 'salle_id' => $salle->id];
        $this->put(route('admin.selections.athletes.update', [$selection, $awa]), $base + ['date_naissance' => '2004-03-02', 'telephone' => '70112233',
            'photo_file' => \Illuminate\Http\UploadedFile::fake()->image('awa.jpg', 300, 400)])->assertSessionHas('success');
        $fiche = $this->awa->fresh();
        $this->assertNotNull($fiche->photo);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($fiche->photo);
        $this->assertSame(['70112233', '2004-03-02'], [$fiche->telephone, $fiche->date_naissance->toDateString()]);
        $this->assertNull($awa->fresh()->photo);

        // Date d'obtention du grade saisie dans la sélection : sur la fiche et dans l'historique.
        $dan1 = \App\Models\Grade::create(['nom_grade' => '1er DAN', 'ceinture' => 'Noire', 'niveau' => 11, 'type_grade' => 'DAN', 'federation_id' => $this->ligue->federation_id]);
        $this->awa->update(['grade_id' => $dan1->id, 'date_obtention_grade' => null]);
        $this->put(route('admin.selections.athletes.update', [$selection, $awa]), $base + ['grade_id' => $dan1->id, 'date_obtention_grade' => '2025-12-13'])->assertSessionHas('success');
        $this->assertSame('2025-12-13', $this->awa->fresh()->date_obtention_grade->toDateString());
        $this->assertTrue($this->awa->gradeHistoriques()->where('grade_id', $dan1->id)->whereDate('date_obtention', '2025-12-13')->exists());
        $this->get(route('admin.selections.show', $selection))->assertOk()->assertSee('name="date_obtention_grade"', false);

        // Disciple en attente dans « SANS SALLE » : rejoint la salle choisie dans la sélection.
        $k = $selection->athletes()->create(['epreuve' => 'combat', 'disciple_id' => $koro->id, 'prenom' => 'Koro', 'nom' => 'DIARRA', 'sexe' => 'F', 'statut' => 'titulaire', 'source' => 'manuel']);
        $this->put(route('admin.selections.athletes.update', [$selection, $k]), ['prenom' => 'Koro', 'nom' => 'DIARRA'] + $base)->assertSessionHas('success');
        $this->assertSame($salle->id, $koro->fresh()->salle_id);

        // Sans fiche : photo gardée dans la sélection, puis reprise par la fiche créée.
        $this->put(route('admin.selections.athletes.update', [$selection, $libre]), ['prenom' => 'Sali', 'nom' => 'KEITA'] + $base + ['photo_file' => \Illuminate\Http\UploadedFile::fake()->image('sali.png')])->assertSessionHas('success');
        $photo = $libre->fresh()->photo;
        $this->assertStringStartsWith('selections/', $photo);
        $this->post(route('admin.selections.fiches', $selection))->assertSessionHas('success');
        $libre->refresh();
        $this->assertSame($photo, $libre->disciple->photo);
        $this->assertNull($libre->photo);

        // Délégation en saisie libre : photo gardée sur le membre ; une image est exigée.
        $this->put(route('admin.selections.delegues.update', [$selection, $chef]), ['fonction' => 'chef', 'prenom' => 'Bakary', 'nom' => 'SIDIBE', 'telephone' => '66000000',
            'photo_file' => \Illuminate\Http\UploadedFile::fake()->image('chef.jpg')])->assertSessionHas('success');
        $this->assertNotNull($chef->fresh()->photo);
        $this->assertSame(['fiche', 'grade'], \App\Support\SelectionFiche::missing($chef->fresh()));
        $this->put(route('admin.selections.delegues.update', [$selection, $chef]), ['fonction' => 'chef', 'prenom' => 'Bakary', 'nom' => 'SIDIBE',
            'photo_file' => \Illuminate\Http\UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo_file');
    }

    public function test_group_payment_of_licences_from_the_selection(): void
    {
        $annee = now()->year;
        $salle = Salle::first();
        $new = fn ($prenom, $n) => Disciple::create(['prenom' => $prenom, 'nom' => 'DIARRA', 'sexe' => 'F', 'date_inscription' => now()->toDateString(), 'salle_id' => $salle->id, 'nmle' => $n]);
        $koro = $new('Koro', 'SEG-0002');
        $horsSelection = $new('Nana', 'SEG-0003');
        $selection = SelectionNationale::create(['ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'titre' => 'National', 'statut' => 'envoyee']);
        // Awa en combat et en poomsae : une seule licence.
        foreach (['combat', 'forme'] as $epreuve) {
            $selection->athletes()->create(['epreuve' => $epreuve, 'forme_type' => $epreuve === 'forme' ? 'individuel' : null, 'disciple_id' => $this->awa->id, 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'source' => 'manuel']);
        }
        $selection->delegues()->create(['fonction' => 'coach', 'disciple_id' => $koro->id, 'origine' => 'disciple', 'prenom' => 'Koro', 'nom' => 'DIARRA']);
        $show = route('admin.selections.show', $selection);

        // Sans le droit d'encaisser : pas de bouton.
        $this->actingAs($this->ligueUser)->get($show)->assertOk()->assertDontSee('id="payModal"', false);
        $this->ligueUser->grantPermissions(['COMPETITION_MANAGE', 'COTISATION_MANAGE']);
        $this->actingAs($this->ligueUser->fresh());
        $this->assertSame(0.0, $this->get($show)->assertSee('id="payModal"', false)->viewData('licences')['tarif']);

        \App\Models\LicenceTarif::create(['ligue_id' => $this->ligue->id, 'annee' => $annee, 'montant' => 2000]);
        $licences = $this->get($show)->viewData('licences');
        $this->assertSame(2, $licences['unpaid']);
        $this->assertSame(['athlete', 'delegation'], $licences['people']->pluck('group')->all());
        $this->assertNotContains($horsSelection->id, $licences['people']->pluck('id')->all());

        $pay = ['selection' => $selection->id, 'annee' => $annee, 'ids' => $licences['people']->pluck('id')->all(), 'mode_paiement' => 'ESPECES', 'date_paiement' => now()->toDateString()];
        $this->post(route('admin.licences-regionales.pay'), $pay)->assertRedirect($show)->assertSessionHas('licenceReceipt');
        $paiements = \App\Models\LicencePaiement::all();
        $this->assertCount(2, $paiements);
        $this->assertCount(1, $paiements->pluck('reference')->unique());
        $this->assertEquals(4000, $paiements->sum('montant'));
        $this->get($show)->assertSee($paiements[0]->reference)->assertSee(__('messages.licences_regionales.open_receipt'));
        $this->assertSame(0, $this->get($show)->viewData('licences')['unpaid']);
        // Un second envoi n'encaisse rien deux fois.
        $this->post(route('admin.licences-regionales.pay'), $pay)->assertSessionHas('error');
        $this->assertSame(2, \App\Models\LicencePaiement::count());
    }

    public function test_competition_over_two_days(): void
    {
        $this->actingAs($this->fedUser)->put(route('admin.competitions.update', $this->national), ['nom' => 'Championnat national', 'date_competition' => '2027-03-20', 'date_fin' => '2027-03-21'])
            ->assertSessionHasNoErrors();
        $this->national->refresh();
        $this->assertSame(['2027-03-20', '2027-03-21'], $this->national->days());
        $this->get(route('admin.competitions.index'))->assertSee('20 → 21/03/2027');
        $this->put(route('admin.competitions.update', $this->national), ['nom' => 'Championnat national', 'date_competition' => '2027-03-20', 'date_fin' => '2027-03-18'])
            ->assertSessionHasErrors('date_fin');
        $this->assertSame('31/03 → 01/04/2027', \App\Support\DateRange::label(\Carbon\Carbon::parse('2027-03-31'), \Carbon\Carbon::parse('2027-04-01')));
        $this->assertSame('20/03/2027', \App\Support\DateRange::label(\Carbon\Carbon::parse('2027-03-20'), null));
    }

    public function test_federation_can_send_back_and_maitre_has_no_access(): void
    {
        $selection = SelectionNationale::create(['ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'titre' => 'National', 'statut' => 'envoyee', 'envoyee_at' => now()]);
        $this->actingAs($this->fedUser)->post(route('admin.selections.reopen', $selection))->assertSessionHas('success');
        $this->assertSame('brouillon', $selection->fresh()->statut);
        $this->post(route('admin.selections.store'), ['titre' => 'Par la fédération'])->assertForbidden();

        $maitre = User::factory()->create(['role' => 'maitre', 'salle_id' => Salle::first()->id, 'status' => 'active', 'is_active' => true]);
        $this->actingAs($maitre)->get(route('admin.selections.index'))->assertForbidden();

        // Le menu apparaît pour la ligue.
        $this->actingAs($this->ligueUser)->get(route('admin.selections.index'))->assertSee(route('admin.selections.index'), false)->assertSee(__('messages.selections.menu'));
    }

    public function test_mission_order_is_prefilled_saved_and_printed_with_the_list(): void
    {
        $selection = \App\Models\SelectionNationale::create([
            'ligue_id' => $this->ligue->id, 'federation_id' => $this->ligue->federation_id, 'competition_id' => $this->national->id,
            'titre' => 'Championnat national', 'date_competition' => '2027-03-20', 'date_fin' => '2027-03-21', 'lieu' => 'Bamako', 'statut' => 'brouillon',
        ]);
        $selection->athletes()->create(['disciple_id' => $this->awa->id, 'prenom' => 'Awa', 'nom' => 'BALLO', 'sexe' => 'F', 'epreuve' => 'combat', 'statut' => 'titulaire', 'source' => 'manuel']);
        $selection->delegues()->create(['fonction' => 'chef', 'prenom' => 'Sekou', 'nom' => 'KEITA']);

        // Pré-rempli : objet, destination, départ la veille, retour le lendemain, chef de délégation.
        $mission = $selection->fresh()->ordreMission();
        $this->assertSame(['Participation au Championnat national', 'Bamako', '2027-03-19', '2027-03-22', 'Sekou KEITA'],
            [$mission['objet'], $mission['destination'], $mission['date_depart'], $mission['date_retour'], $mission['chef']]);
        $this->assertStringContainsString('hébergement et restauration à la charge de la Fédération', $mission['prise_en_charge']);
        $this->actingAs($this->ligueUser)->get(route('admin.selections.show', $selection))->assertOk()->assertSee('missionModal', false);

        $form = ['objet' => 'Participation au Championnat national', 'destination' => 'Bamako',
            'date_depart' => '2027-03-19', 'date_retour' => '2027-03-22', 'date_signature' => '2027-03-10', 'chef' => 'Sekou KEITA'];
        $this->actingAs($this->ligueUser)->post(route('admin.selections.mission.save', $selection), ['date_retour' => '2027-03-18'] + $form)
            ->assertSessionHasErrors('date_retour');
        // Numéro automatique (compteur de la ligue pour l'année, sigle « Ligue de Ségou » → LS), gardé ensuite.
        $this->actingAs($this->ligueUser)->post(route('admin.selections.mission.save', $selection), ['numero' => '999/X'] + $form)
            ->assertRedirect(route('admin.selections.mission', $selection));
        $this->assertSame('001/LS-2027', $selection->fresh()->ordreMission()['numero']);
        $this->actingAs($this->ligueUser)->post(route('admin.selections.mission.save', $selection), ['transport' => 'Car', 'references' => 'Lettre N°26-1141/MJSCICCC-DNSEP'] + $form);
        $this->assertSame('001/LS-2027', $selection->fresh()->ordreMission()['numero']);
        $other = $selection->replicate(['ordre_mission']); $other->titre = 'Coupe'; $other->save();
        // Même compétition : les références des lettres sont reprises.
        $this->assertSame('Lettre N°26-1141/MJSCICCC-DNSEP', $other->fresh()->ordreMission()['references']);
        $this->actingAs($this->ligueUser)->post(route('admin.selections.mission.save', $other), $form);
        $this->assertSame('002/LS-2027', $other->fresh()->ordreMission()['numero']);

        $this->actingAs($this->ligueUser)->get(route('admin.selections.mission', $selection))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // La fédération ne voit pas l'ordre d'un brouillon ; ensuite elle le lit sans le modifier.
        $this->actingAs($this->fedUser)->get(route('admin.selections.mission', $selection))->assertForbidden();
        $selection->update(['statut' => 'envoyee']);
        $this->actingAs($this->fedUser)->get(route('admin.selections.mission', $selection))->assertOk();
        $this->actingAs($this->fedUser)->post(route('admin.selections.mission.save', $selection), [
            'objet' => 'x', 'destination' => 'y', 'date_depart' => '2027-03-19', 'date_retour' => '2027-03-22', 'date_signature' => '2027-03-10',
        ])->assertForbidden();
    }
}
