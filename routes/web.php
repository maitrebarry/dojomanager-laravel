<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\DiscipleController;
use App\Http\Controllers\Admin\DiscipleGradeController;
use App\Http\Controllers\Admin\LicenceController;
use App\Http\Controllers\Admin\SalleController;
use App\Http\Controllers\Admin\GradeController;
use App\Http\Controllers\Admin\MaitreController;
use App\Http\Controllers\Admin\LigueController;
use App\Http\Controllers\Admin\FederationController;
use App\Http\Controllers\Admin\MensualiteController;
use App\Http\Controllers\Admin\CeintureNoireController;
use App\Http\Controllers\Admin\CotisationAnnuelleController;
use App\Http\Controllers\Admin\GradePassageTariffController;
use App\Http\Controllers\Admin\GradePassageSessionController;
use App\Http\Controllers\Admin\CompetitionAthleteController;
use App\Http\Controllers\Admin\CompetitionController;
use App\Http\Controllers\Admin\CompetitionDrawController;
use App\Http\Controllers\Admin\SignatureController;
use App\Http\Controllers\Admin\DocumentationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

/**
 * Routes publiques
 */
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

// PDF de cartes de licence envoyé à un tiers pour impression : lien signé, valable 7 jours.
Route::get('/licences/partage/{token}', [LicenceController::class, 'shared'])->middleware('signed')->name('licences.partage');

Route::post('/language/{locale}', [LocaleController::class, 'update'])->name('language.update');

/**
 * Routes d'authentification (sans protection)
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/choose-account', [AuthController::class, 'chooseAccount'])->name('login.choose-account');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.store');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

/**
 * Routes protégées par authentification
 */
Route::middleware('auth')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/logout', [AuthController::class, 'logout']);

    Route::get('/profile', [AuthController::class, 'showProfileForm'])->name('profile.edit');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/change-password', [AuthController::class, 'showChangePasswordForm'])->name('password.change');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->name('password.update');

    /**
     * Routes Admin (protégées par authentification et permission admin)
     */
    Route::middleware(['admin'])->prefix('admin')->name('admin.')->group(function () {

        // Tableau de bord
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

        // Gestion des utilisateurs
        Route::patch('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::patch('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::resource('users', UserController::class);

        // Cartes de licence (libellé selon le rôle : LICENCE / RÉGIONALE / FÉDÉRALE)
        Route::get('licences/disciples', [LicenceController::class, 'disciples'])->name('licences.disciples');
        Route::get('licences/atelier', [LicenceController::class, 'atelier'])->name('licences.atelier');
        Route::post('licences/partages', [LicenceController::class, 'share'])->name('licences.share');
        Route::get('licences/signature', [LicenceController::class, 'signatureCurrent'])->name('licences.signature');
        Route::post('licences/signature', [LicenceController::class, 'signatureSave'])->name('licences.signature.save');

        // Cartes de licence de la salle payantes : tarif de la salle, paiement groupé, reçus
        // Sélection nationale de la ligue (prospection des combats, ajout manuel, envoi, inscription).
        Route::get('selections', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'index'])->name('selections.index');
        Route::post('selections', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'store'])->name('selections.store');
        Route::get('selections/{selection}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'show'])->name('selections.show');
        Route::put('selections/{selection}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'update'])->name('selections.update');
        Route::delete('selections/{selection}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'destroy'])->name('selections.destroy');
        Route::get('selections/{selection}/prospection', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'prospection'])->name('selections.prospection');
        Route::post('selections/{selection}/prospection', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'addFromCombats'])->name('selections.prospection.add');
        Route::post('selections/{selection}/athletes', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'storeAthlete'])->name('selections.athletes.store');
        Route::put('selections/{selection}/athletes/{athlete}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'updateAthlete'])->name('selections.athletes.update');
        Route::delete('selections/{selection}/athletes/{athlete}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'destroyAthlete'])->name('selections.athletes.destroy');
        Route::post('selections/{selection}/delegation', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'storeDelegue'])->name('selections.delegues.store');
        Route::put('selections/{selection}/delegation/{delegue}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'updateDelegue'])->name('selections.delegues.update');
        Route::delete('selections/{selection}/delegation/{delegue}', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'destroyDelegue'])->name('selections.delegues.destroy');
        Route::post('selections/{selection}/envoyer', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'send'])->name('selections.send');
        Route::post('selections/{selection}/reprendre', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'reopen'])->name('selections.reopen');
        Route::post('selections/{selection}/inscrire', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'register'])->name('selections.register');
        Route::post('selections/{selection}/fiches', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'createFiches'])->name('selections.fiches');
        Route::get('selections/{selection}/pdf', [\App\Http\Controllers\Admin\SelectionNationaleController::class, 'pdf'])->name('selections.pdf');
        Route::get('selections/{selection}/ordre-mission', [\App\Http\Controllers\Admin\OrdreMissionController::class, 'pdf'])->name('selections.mission');
        Route::post('selections/{selection}/ordre-mission', [\App\Http\Controllers\Admin\OrdreMissionController::class, 'save'])->name('selections.mission.save');
        // Courrier de la ligue : lettres à partir de modèles, numérotées et signées.
        Route::get('courriers', [\App\Http\Controllers\Admin\CourrierController::class, 'index'])->name('courriers.index');
        Route::get('courriers/nouveau', [\App\Http\Controllers\Admin\CourrierController::class, 'create'])->name('courriers.create');
        Route::post('courriers', [\App\Http\Controllers\Admin\CourrierController::class, 'store'])->name('courriers.store');
        Route::get('courriers/{courrier}/modifier', [\App\Http\Controllers\Admin\CourrierController::class, 'edit'])->name('courriers.edit');
        Route::put('courriers/{courrier}', [\App\Http\Controllers\Admin\CourrierController::class, 'update'])->name('courriers.update');
        Route::delete('courriers/{courrier}', [\App\Http\Controllers\Admin\CourrierController::class, 'destroy'])->name('courriers.destroy');
        Route::get('courriers/{courrier}/pdf', [\App\Http\Controllers\Admin\CourrierController::class, 'pdf'])->name('courriers.pdf');
        Route::get('cartes-salle', [\App\Http\Controllers\Admin\CarteSalleController::class, 'index'])->name('cartes-salle.index');
        Route::post('cartes-salle/tarif', [\App\Http\Controllers\Admin\CarteSalleController::class, 'saveTarif'])->name('cartes-salle.tarif');
        Route::post('cartes-salle/paiement', [\App\Http\Controllers\Admin\CarteSalleController::class, 'pay'])->name('cartes-salle.pay');
        Route::get('cartes-salle/recus/{reference}', [\App\Http\Controllers\Admin\CarteSalleController::class, 'receipt'])->name('cartes-salle.receipt');
        Route::delete('cartes-salle/recus/{reference}', [\App\Http\Controllers\Admin\CarteSalleController::class, 'destroy'])->name('cartes-salle.destroy');

        // Licences régionales payantes : tarif de la ligue, paiement groupé, reçus
        Route::get('licences-regionales', [\App\Http\Controllers\Admin\LicenceRegionaleController::class, 'index'])->name('licences-regionales.index');
        Route::post('licences-regionales/tarif', [\App\Http\Controllers\Admin\LicenceRegionaleController::class, 'saveTarif'])->name('licences-regionales.tarif');
        Route::post('licences-regionales/paiement', [\App\Http\Controllers\Admin\LicenceRegionaleController::class, 'pay'])->name('licences-regionales.pay');
        Route::get('licences-regionales/signatures', [\App\Http\Controllers\Admin\LigueSignatureController::class, 'index'])->name('licences-regionales.signatures');
        Route::post('licences-regionales/signatures', [\App\Http\Controllers\Admin\LigueSignatureController::class, 'store'])->name('licences-regionales.signatures.store');
        Route::delete('licences-regionales/signatures/{type}', [\App\Http\Controllers\Admin\LigueSignatureController::class, 'destroy'])->name('licences-regionales.signatures.destroy');
        Route::get('licences-regionales/recus/{reference}', [\App\Http\Controllers\Admin\LicenceRegionaleController::class, 'receipt'])->name('licences-regionales.receipt');
        Route::delete('licences-regionales/recus/{reference}', [\App\Http\Controllers\Admin\LicenceRegionaleController::class, 'destroy'])->name('licences-regionales.destroy');

        // Disciples (module cœur)
        // Filiation des salles : vue globale ligue / fédération
        Route::get('salles-arbre', [\App\Http\Controllers\Admin\SalleArbreController::class, 'index'])->name('salles-arbre.index');

        // Maître d'une salle mère : salles dérivées et espace de ses subalternes
        Route::get('salles-derivees', [\App\Http\Controllers\Admin\SalleDeriveeController::class, 'index'])->name('salles-derivees.index');
        Route::get('salles-derivees/{salle}/disciples', [\App\Http\Controllers\Admin\SalleDeriveeController::class, 'disciples'])->name('salles-derivees.disciples');
        Route::post('salles-derivees', [\App\Http\Controllers\Admin\SalleDeriveeController::class, 'store'])->name('salles-derivees.store');

        // Salles mères de la ligue : désignation, responsable, salles affiliées
        Route::get('salles-meres', [\App\Http\Controllers\Admin\SalleMereController::class, 'index'])->name('salles-meres.index');
        Route::post('salles-meres', [\App\Http\Controllers\Admin\SalleMereController::class, 'designate'])->name('salles-meres.designate');
        Route::delete('salles-meres/{salle}', [\App\Http\Controllers\Admin\SalleMereController::class, 'undesignate'])->name('salles-meres.undesignate');
        Route::post('salles-meres/{salle}/affiliees', [\App\Http\Controllers\Admin\SalleMereController::class, 'attach'])->name('salles-meres.attach');
        Route::delete('salles-meres/affiliees/{salle}', [\App\Http\Controllers\Admin\SalleMereController::class, 'detach'])->name('salles-meres.detach');

        // Bureau de la ligue : président, vice-présidents (lecture seule), secrétaire, trésorier, DTN
        Route::get('bureau-ligue', [\App\Http\Controllers\Admin\BureauLigueController::class, 'index'])->name('bureau-ligue.index');
        Route::post('bureau-ligue', [\App\Http\Controllers\Admin\BureauLigueController::class, 'store'])->name('bureau-ligue.store');
        Route::patch('bureau-ligue/{user}', [\App\Http\Controllers\Admin\BureauLigueController::class, 'update'])->name('bureau-ligue.update');
        Route::delete('bureau-ligue/{user}', [\App\Http\Controllers\Admin\BureauLigueController::class, 'destroy'])->name('bureau-ligue.destroy');

        // Pratiquants de la circonscription (ligue / fédération) et photos en série
        Route::get('pratiquants', [\App\Http\Controllers\Admin\PratiquantController::class, 'index'])->name('pratiquants.index');
        Route::get('pratiquants/export.xlsx', [\App\Http\Controllers\Admin\PratiquantController::class, 'export'])->name('pratiquants.export');
        Route::get('pratiquants/a-enregistrer', [\App\Http\Controllers\Admin\PratiquantController::class, 'toRegister'])->name('pratiquants.register');
        Route::post('pratiquants/a-enregistrer', [\App\Http\Controllers\Admin\PratiquantController::class, 'register'])->name('pratiquants.register.store');
        Route::post('pratiquants/sans-salle', [\App\Http\Controllers\Admin\PratiquantController::class, 'registerWithoutSalle'])->name('pratiquants.sans-salle');
        Route::get('pratiquants/fiche.pdf', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'fichePdf'])->name('pratiquants.fiche');
        Route::get('pratiquants/fiche-vierge', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'ficheVierge'])->name('pratiquants.fiche.vierge');
        Route::post('pratiquants/import-fiche', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'importAny'])->name('pratiquants.import');
        Route::get('pratiquants/fiche/{salle}.xlsx', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'ficheExcel'])->name('pratiquants.fiche.excel');
        Route::post('pratiquants/saisie/{salle}/import', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'importExcel'])->name('pratiquants.saisie.import');
        Route::get('pratiquants/saisie', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'saisie'])->name('pratiquants.saisie');
        Route::post('pratiquants/saisie/{salle}', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'saveSaisie'])->name('pratiquants.saisie.save');
        Route::get('pratiquants/maitres', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'maitres'])->name('pratiquants.maitres');
        Route::post('pratiquants/salles/{salle}/mere', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'setMere'])->name('pratiquants.salles.mere');
        Route::post('pratiquants/salles', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'storeSalle'])->name('pratiquants.salles.store');
        Route::post('pratiquants/maitres/{salle}', [\App\Http\Controllers\Admin\PratiquantSaisieController::class, 'storeMaitre'])->name('pratiquants.maitres.store');
        Route::get('pratiquants/doublons', [\App\Http\Controllers\Admin\DiscipleDoublonController::class, 'index'])->name('pratiquants.doublons');
        Route::post('pratiquants/doublons/fusion', [\App\Http\Controllers\Admin\DiscipleDoublonController::class, 'merge'])->name('pratiquants.doublons.merge');
        Route::get('pratiquants/photos', [\App\Http\Controllers\Admin\PratiquantController::class, 'photos'])->name('pratiquants.photos');
        // Miniature d'une photo (vignettes des listes), fabriquée une fois puis gardée.
        Route::get('miniature', \App\Http\Controllers\Admin\MiniatureController::class)->name('miniature');
        Route::post('pratiquants/responsables/{user}/photo', [\App\Http\Controllers\Admin\PratiquantController::class, 'storeResponsablePhoto'])->name('pratiquants.responsable.photo');
        Route::post('pratiquants/{disciple}/photo', [\App\Http\Controllers\Admin\PratiquantController::class, 'storePhoto'])->name('pratiquants.photo');
        Route::patch('disciples/{disciple}/archive', [DiscipleController::class, 'archive'])->name('disciples.archive');
        Route::patch('disciples/{disciple}/restore', [DiscipleController::class, 'restore'])->name('disciples.restore');
        Route::get('disciples/{disciple}/recu', [DiscipleController::class, 'receipt'])->name('disciples.receipt');
        Route::get('disciples/{disciple}/recu/pdf', [DiscipleController::class, 'receiptPdf'])->name('disciples.receipt.pdf');

        // Mise à jour des grades (voie directe, sans session de passage de grade —
        // cf. app/Http/Controllers/Admin/DiscipleGradeController.php)
        Route::get('disciples/grades', [DiscipleGradeController::class, 'index'])->name('disciples.grades.index');
        Route::post('disciples/grades', [DiscipleGradeController::class, 'apply'])->name('disciples.grades.apply');
        Route::post('disciples/grades/attestations', [DiscipleGradeController::class, 'attestationsSelection'])->name('disciples.grades.attestations.selection');
        Route::post('disciples/grades/candidats', [DiscipleGradeController::class, 'candidatesList'])->name('disciples.grades.candidates');
        // Changements de grade : demandes des maîtres décidées par la ligue, et journal
        Route::get('changements-grade', [\App\Http\Controllers\Admin\GradeChangeController::class, 'index'])->name('grade-changes.index');
        Route::post('changements-grade/{demande}/accepter', [\App\Http\Controllers\Admin\GradeChangeController::class, 'accept'])->name('grade-changes.accept');
        Route::post('changements-grade/journal/{change}/annuler', [\App\Http\Controllers\Admin\GradeChangeController::class, 'revert'])->name('grade-changes.revert');
        Route::post('changements-grade/{demande}/refuser', [\App\Http\Controllers\Admin\GradeChangeController::class, 'refuse'])->name('grade-changes.refuse');
        Route::post('disciples/{disciple}/demande-dates', [DiscipleGradeController::class, 'requestDates'])->name('disciples.grades.request-dates');
        Route::get('disciples/{disciple}/grades-historique', [DiscipleGradeController::class, 'history'])->name('disciples.grades.history');
        Route::post('disciples/{disciple}/grades-historique', [DiscipleGradeController::class, 'saveHistory'])->name('disciples.grades.history.save');
        Route::get('disciples/{disciple}/attestation-grade', [DiscipleGradeController::class, 'attestation'])->name('disciples.grades.attestation');

        Route::resource('disciples', DiscipleController::class);

        // Référentiel du club
        Route::resource('salles', SalleController::class);
        Route::resource('grades', GradeController::class);
        Route::resource('maitres', MaitreController::class);
        Route::resource('ligues', LigueController::class);
        Route::resource('federations', FederationController::class);

        // Finances — Mensualités (cotisations)
        Route::get('mensualites', [MensualiteController::class, 'index'])->name('mensualites.index');
        Route::post('mensualites/generer', [MensualiteController::class, 'generate'])->name('mensualites.generate');
        Route::post('mensualites/paiement-groupe', [MensualiteController::class, 'bulkPay'])->name('mensualites.bulk-pay');
        Route::get('mensualites/disciples/{disciple}/impayes', [MensualiteController::class, 'disciplePending'])->name('mensualites.disciple-pending');
        Route::post('mensualites/{cotisation}/payer', [MensualiteController::class, 'pay'])->name('mensualites.pay');
        Route::delete('mensualites/{cotisation}', [MensualiteController::class, 'destroy'])->name('mensualites.destroy');
        Route::get('mensualites/{cotisation}/recu', [MensualiteController::class, 'receipt'])->name('mensualites.receipt');
        Route::get('mensualites/{cotisation}/recu/pdf', [MensualiteController::class, 'receiptPdf'])->name('mensualites.receipt.pdf');

        // Finances — Ceintures noires & cotisations annuelles
        Route::get('ceintures-noires/maitres/{maitre}/edit', [CeintureNoireController::class, 'editMaitre'])->name('ceintures-noires.maitres.edit');
        Route::put('ceintures-noires/maitres/{maitre}', [CeintureNoireController::class, 'updateMaitre'])->name('ceintures-noires.maitres.update');
        Route::post('ceintures-noires/faire-maitre', [CeintureNoireController::class, 'makeMaitre'])->name('ceintures-noires.make-maitre');
        Route::post('ceintures-noires/{ceintures_noire}/fusion', [CeintureNoireController::class, 'merge'])->name('ceintures-noires.merge');
        Route::resource('ceintures-noires', CeintureNoireController::class)->except(['show']);
        Route::post('cotisations-annuelles/{cotisations_annuelle}/actualiser', [CotisationAnnuelleController::class, 'refresh'])->name('cotisations-annuelles.refresh');
        Route::post('cotisations-annuelles/membres/{membre}/payer', [CotisationAnnuelleController::class, 'pay'])->name('cotisations-annuelles.pay');
        Route::resource('cotisations-annuelles', CotisationAnnuelleController::class)->except(['edit', 'update']);

        // Compétition — Passages de grade
        Route::post('grade-passage-tariffs/batch', [GradePassageTariffController::class, 'storeBatch'])->name('grade-passage-tariffs.batch');
        Route::resource('grade-passage-tariffs', GradePassageTariffController::class)->except(['show']);
        // Vues fidèles à PassageGrades.jsx : Configuration / Soumission / Examen
        Route::get('grade-passages/configuration', [GradePassageSessionController::class, 'configuration'])->name('grade-passages.configuration');
        Route::get('grade-passages/soumission', [GradePassageSessionController::class, 'soumission'])->name('grade-passages.soumission');
        Route::get('grade-passages/fiche-notation.pdf', [GradePassageSessionController::class, 'ficheNotation'])->name('grade-passages.fiche-notation');
        Route::get('grade-passages/examen', [GradePassageSessionController::class, 'examen'])->name('grade-passages.examen');
        Route::post('grade-passages/{grade_passage}/candidats/batch', [GradePassageSessionController::class, 'addCandidatesBatch'])->name('grade-passages.candidats.batch');
        Route::post('grade-passages/{grade_passage}/candidats/{candidate}/notes', [GradePassageSessionController::class, 'saveExamNotes'])->name('grade-passages.candidats.notes');
        Route::post('grade-passages/{grade_passage}/candidats', [GradePassageSessionController::class, 'addCandidate'])->name('grade-passages.candidats.add');
        Route::delete('grade-passages/{grade_passage}/candidats/{candidate}', [GradePassageSessionController::class, 'removeCandidate'])->name('grade-passages.candidats.remove');
        Route::post('grade-passages/{grade_passage}/candidats/{candidate}/payer', [GradePassageSessionController::class, 'pay'])->name('grade-passages.candidats.pay');
        Route::post('grade-passages/{grade_passage}/candidats/{candidate}/evaluer', [GradePassageSessionController::class, 'evaluate'])->name('grade-passages.candidats.evaluate');
        Route::get('grade-passages/{grade_passage}/candidats/{candidate}/attestation', [GradePassageSessionController::class, 'attestation'])->name('grade-passages.candidats.attestation');
        Route::post('grade-passages/{grade_passage}/decision', [GradePassageSessionController::class, 'decideBatch'])->name('grade-passages.decide');
        Route::post('grade-passages/{grade_passage}/rouvrir', [GradePassageSessionController::class, 'reopen'])->name('grade-passages.reopen');
        Route::post('grade-passages/{grade_passage}/finaliser', [GradePassageSessionController::class, 'finalize'])->name('grade-passages.finalize');
        Route::resource('grade-passages', GradePassageSessionController::class);

        // Compétitions : athlètes (saisie, import, liste à remplir), catégories et tirage
        Route::delete('competitions/{competition}/combats/{combat}', [CompetitionController::class, 'removeCombat'])->name('competitions.combats.remove');
        Route::scopeBindings()->prefix('competitions/{competition}')->name('competitions.')->group(function () {
            Route::put('athletes/{athlete}', [CompetitionAthleteController::class, 'update'])->name('athletes.update');
            Route::delete('athletes', [CompetitionAthleteController::class, 'destroyMany'])->name('athletes.destroy-many');
            Route::delete('athletes/{athlete}', [CompetitionAthleteController::class, 'destroy'])->name('athletes.destroy');
            Route::post('athletes-disciples', [CompetitionAthleteController::class, 'addDisciples'])->name('athletes.disciples');
            Route::post('athletes-ranger', [CompetitionAthleteController::class, 'assign'])->name('athletes.assign');
            Route::post('pesee', [CompetitionAthleteController::class, 'weighIn'])->name('athletes.weigh');
            Route::post('pesee/cloturer', [CompetitionAthleteController::class, 'closeWeighIn'])->name('athletes.weigh.close');
            Route::post('pesee/rouvrir', [CompetitionAthleteController::class, 'reopenWeighIn'])->name('athletes.weigh.reopen');
            // Absent : hors de athletes() (qui exclut les absents) ; l'appartenance est vérifiée dans le contrôleur.
            Route::post('pesee/athletes/{athlete}/reintegrer', [CompetitionAthleteController::class, 'reintegrate'])->name('athletes.reintegrate')->withoutScopedBindings();
            Route::post('pesee/ajout', [CompetitionAthleteController::class, 'quickAdd'])->name('athletes.quick');
            Route::post('pesee/athletes/{athlete}', [CompetitionAthleteController::class, 'quickUpdate'])->name('athletes.quick-update');
            Route::post('import', [CompetitionAthleteController::class, 'import'])->name('athletes.import');
            Route::get('import/apercu', [CompetitionAthleteController::class, 'preview'])->name('athletes.preview');
            Route::post('import/confirmer', [CompetitionAthleteController::class, 'confirm'])->name('athletes.confirm');
            Route::post('import/annuler', [CompetitionAthleteController::class, 'cancelImport'])->name('athletes.cancel-import');
            Route::get('modele-liste.xlsx', [CompetitionAthleteController::class, 'template'])->name('athletes.template');
            Route::get('liste.pdf', [CompetitionAthleteController::class, 'listPdf'])->name('athletes.pdf');
            Route::get('fiche-pesee-vierge.pdf', [CompetitionAthleteController::class, 'blankWeighPdf'])->name('athletes.blank-weigh');

            Route::post('categories/standard', [CompetitionDrawController::class, 'presets'])->name('categories.presets');
            Route::post('categories', [CompetitionDrawController::class, 'storeCategory'])->name('categories.store');
            Route::post('categories/durees', [CompetitionDrawController::class, 'groupDurations'])->name('categories.durations');
            Route::post('categories/groupe', [CompetitionDrawController::class, 'updateGroup'])->name('categories.group');
            Route::delete('categories/{category}', [CompetitionDrawController::class, 'destroyCategory'])->name('categories.destroy');

            Route::post('tirage', [CompetitionDrawController::class, 'drawAll'])->name('draw.all');
            Route::post('categories/{category}/tirage', [CompetitionDrawController::class, 'draw'])->name('draw');
            Route::post('categories/{category}/tirage/valider', [CompetitionDrawController::class, 'validateDraw'])->name('draw.validate');
            Route::post('categories/{category}/tirage/deverrouiller', [CompetitionDrawController::class, 'unlock'])->name('draw.unlock');
            Route::delete('categories/{category}/tirage', [CompetitionDrawController::class, 'cancel'])->name('draw.cancel');
            Route::post('combats/{combat}/resultat', [CompetitionDrawController::class, 'result'])->name('fights.result');
            Route::post('combats/{combat}/manches-en-cours', [CompetitionDrawController::class, 'roundsDraft'])->name('fights.rounds-draft');
            Route::delete('combats/{combat}/resultat', [CompetitionDrawController::class, 'clearResult'])->name('fights.clear');
            Route::get('tirage/etat', [CompetitionDrawController::class, 'liveState'])->name('draw.state');
            Route::get('categories/{category}/carte', [CompetitionDrawController::class, 'card'])->name('draw.card');
            Route::get('tirage.pdf', [CompetitionDrawController::class, 'bracketsPdf'])->name('draw.pdf');
            Route::get('combats.pdf', [CompetitionDrawController::class, 'fightsPdf'])->name('fights.pdf');
            Route::get('palmares.pdf', [CompetitionDrawController::class, 'palmaresPdf'])->name('palmares.pdf');
            Route::post('ordre-de-passage', [CompetitionDrawController::class, 'orderSettings'])->name('order.settings');
            Route::get('ordre-de-passage.pdf', [CompetitionDrawController::class, 'orderPdf'])->name('order.pdf');
            Route::get('chrono', [CompetitionDrawController::class, 'chrono'])->name('chrono');
            Route::get('rapport', [CompetitionDrawController::class, 'report'])->name('report');
        });
        Route::resource('competitions', CompetitionController::class);

        // Signatures officielles
        Route::resource('signatures', SignatureController::class)->except(['show']);

        // Paramètres
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');

        // Documentation utilisateur : accessible à tous, sans permission dédiée.
        Route::get('/documentation', [DocumentationController::class, 'index'])->name('documentation');
        Route::get('/documentation/pdf', [DocumentationController::class, 'pdf'])->name('documentation.pdf');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

        // Permissions
        Route::post('/permissions', [SettingsController::class, 'storePermission'])->name('permissions.store');
        Route::put('/permissions/{permission}', [SettingsController::class, 'updatePermission'])->name('permissions.update');
        Route::delete('/permissions/{permission}', [SettingsController::class, 'destroyPermission'])->name('permissions.destroy');
        Route::post('/permissions/assign', [SettingsController::class, 'assignPermissions'])->name('permissions.assign');
    });

    /**
     * Redirection dashboard générique
     */
    Route::get('/dashboard', function () {
        return redirect()->route('admin.dashboard');
    })->name('dashboard');
});
