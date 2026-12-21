<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\Federation;
use App\Models\Ligue;
use App\Models\SelectionNationale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Courrier de la ligue : modèles, numéro du registre partagé avec les ordres de mission, PDF. */
class CourrierTest extends TestCase
{
    use RefreshDatabase;

    public function test_letters_are_drafted_from_a_model_numbered_and_printed(): void
    {
        $this->seed(PermissionSeeder::class);
        $federation = Federation::create(['nom' => 'Fédération test']);
        $ligue = Ligue::create(['nom' => 'LIGUE REGIONALE DE TAEKWONDO DE SEGOU', 'region' => 'SEGOU', 'federation_id' => $federation->id]);
        $other = Ligue::create(['nom' => 'Ligue de Kayes', 'federation_id' => $federation->id]);
        $user = User::factory()->create(['role' => 'ligue', 'ligue_id' => $ligue->id, 'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);
        $kayes = User::factory()->create(['role' => 'ligue', 'ligue_id' => $other->id, 'federation_id' => $federation->id, 'status' => 'active', 'is_active' => true]);

        // Le modèle pré-remplit destinataire, objet et texte.
        $this->actingAs($user)->get(route('admin.courriers.index'))->assertOk()->assertSee('Demande d\'audience au Gouverneur');
        $this->actingAs($user)->get(route('admin.courriers.create', ['modele' => 'audience_gouverneur']))->assertOk()
            ->assertSee('Monsieur le Gouverneur de la Région de Ségou')->assertSee('001/LRTS-' . now()->year);

        // Un ordre de mission a déjà pris 001 : la lettre prend 002 (même registre).
        $selection = SelectionNationale::create(['ligue_id' => $ligue->id, 'federation_id' => $federation->id, 'titre' => 'Championnat', 'statut' => 'brouillon',
            'ordre_mission' => ['numero' => '001/LRTS-2026']]);
        $form = ['modele' => 'audience_gouverneur', 'expediteur' => 'Le Président de la Ligue', 'destinataire' => 'Monsieur le Gouverneur de la Région de Ségou',
            'objet' => 'Demande d\'audience', 'corps' => "Monsieur le Gouverneur,\n\nJ'ai l'honneur…", 'fait_a' => 'Ségou', 'date_courrier' => '2026-12-21'];
        $this->actingAs($user)->post(route('admin.courriers.store'), $form)->assertRedirect(route('admin.courriers.index'))->assertSessionHas('courrierPdf');
        $courrier = Courrier::firstOrFail();
        $this->assertSame('002/LRTS-2026', $courrier->numero);
        $this->assertSame('003/LRTS-2026', SelectionNationale::nextMissionNumero($ligue, 2026));

        // Modifier ne change pas le numéro ; le PDF s'ouvre.
        $this->actingAs($user)->put(route('admin.courriers.update', $courrier), ['objet' => 'Demande d\'audience urgente'] + $form);
        $this->assertSame(['002/LRTS-2026', 'Demande d\'audience urgente'], [$courrier->fresh()->numero, $courrier->fresh()->objet]);
        $this->actingAs($user)->get(route('admin.courriers.pdf', $courrier))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Une autre ligue ne voit ni ne modifie cette lettre.
        $this->actingAs($kayes)->get(route('admin.courriers.pdf', $courrier))->assertForbidden();
        $this->actingAs($kayes)->put(route('admin.courriers.update', $courrier), $form)->assertNotFound();
        $this->actingAs($kayes)->delete(route('admin.courriers.destroy', $courrier))->assertNotFound();

        $this->actingAs($user)->delete(route('admin.courriers.destroy', $courrier))->assertSessionHas('success');
        $this->assertSame(0, Courrier::count());
    }
}
