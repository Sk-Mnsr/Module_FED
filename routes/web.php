<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('auth/Login', [
        'canRegister' => Features::enabled(Features::registration()),
        'canResetPassword' => true,
    ]);
})->name('home');

use App\Http\Controllers\PortalController;

Route::redirect('dashboard', '/portal')->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('portal', [PortalController::class, 'index'])->name('portal');
    Route::get('portal/modules/{module}', [PortalController::class, 'enter'])->name('portal.enter');
});

require __DIR__.'/settings.php';

use App\Http\Controllers\AchatsFedController;
use App\Http\Controllers\AppelOffreController;
use App\Http\Controllers\AppSettingController;
use App\Http\Controllers\BanqueController;
use App\Http\Controllers\BonDeCommandeController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategorieDepenseController;
use App\Http\Controllers\CGFedController;
use App\Http\Controllers\ComiteController;
use App\Http\Controllers\Configuration\AgenceController;
use App\Http\Controllers\Configuration\ApporteurAffaireController;
use App\Http\Controllers\Configuration\ArticleController;
use App\Http\Controllers\Configuration\CategorieController;
use App\Http\Controllers\Configuration\FamilleController;
use App\Http\Controllers\Configuration\SousCategorieController;
use App\Http\Controllers\Configuration\ZoneController;
use App\Http\Controllers\DafFedController;
use App\Http\Controllers\DemandeApprovisionnementController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DgaFedController;
use App\Http\Controllers\EcritureComptableController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\FacilitiesFedController;
use App\Http\Controllers\FedController;
use App\Http\Controllers\FournisseurController;
use App\Http\Controllers\Monetique\CampaignController;
use App\Http\Controllers\Monetique\CarteController;
use App\Http\Controllers\Monetique\ChefAgenceController;
use App\Http\Controllers\Monetique\CoficarteController;
use App\Http\Controllers\Monetique\EncaissementController;
use App\Http\Controllers\Monetique\PilotageController;
use App\Http\Controllers\Monetique\RechargeController;
use App\Http\Controllers\Monetique\StockThresholdController;
use App\Http\Controllers\Monetique\SupplyRequestController;
use App\Http\Controllers\Monetique\TransfertController;
use App\Http\Controllers\Monetique\VenteController;
use App\Http\Controllers\N1FedController;
use App\Http\Controllers\OffreController;
use App\Http\Controllers\OperationDiverseController;
use App\Http\Controllers\PodDataTableController;
use App\Http\Controllers\PodOperationController;
use App\Http\Controllers\PodProduitController;
use App\Http\Controllers\PublicSoumissionController;
use App\Http\Controllers\Reconciliation\HistoriqueController;
use App\Http\Controllers\Reconciliation\PartenaireController;
use App\Http\Controllers\Reconciliation\ReconciliationController;
use App\Http\Controllers\ReconciliationFlexcubeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TypeDepenseController;
use App\Http\Controllers\TypologieDepenseController;
use App\Http\Controllers\UserController;

// Routes pour les utilisateurs
// - SuperAdmin uniquement : toutes les opérations (fait partie de Configuration)
Route::middleware(['auth'])->group(function () {
    Route::post('users/import', [UserController::class, 'import'])->name('users.import')->middleware('role:it,administrateur');
    Route::get('users/export-template', [UserController::class, 'exportTemplate'])->name('users.export-template')->middleware('role:it,administrateur');
    Route::resource('users', UserController::class)->middleware('role:it,administrateur');
    Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle')->middleware('role:it,administrateur');
    Route::resource('departments', DepartmentController::class)->middleware('role:it,administrateur');
    Route::resource('roles', RoleController::class)->middleware('role:it,administrateur')->except(['show']);
    Route::middleware('module:budget')->group(function () {
        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
        Route::get('budgets/n1', [BudgetController::class, 'indexForN1'])->name('budgets.n1');
        Route::get('budgets/create', [BudgetController::class, 'create'])->name('budgets.create');
        Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');
        Route::get('budgets/{budget}/edit', [BudgetController::class, 'edit'])->name('budgets.edit');
        Route::put('budgets/{budget}', [BudgetController::class, 'update'])->name('budgets.update');
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');
        Route::put('budget-lines/{line}', [BudgetController::class, 'updateLine'])->name('budget-lines.update');
        Route::delete('budget-lines/{line}', [BudgetController::class, 'destroyLine'])->name('budget-lines.destroy');
        Route::get('budgets/export/excel', [BudgetController::class, 'exportExcel'])->name('budgets.export.excel');
        Route::get('budgets/export/pdf', [BudgetController::class, 'exportPdf'])->name('budgets.export.pdf');
        Route::post('budgets/import', [BudgetController::class, 'import'])->name('budgets.import');
    });
    Route::middleware('module:config')->group(function () {
        Route::resource('typologies', TypologieDepenseController::class);
        Route::resource('categories', CategorieDepenseController::class);
        Route::get('banques', [BanqueController::class, 'index'])->name('banques.index');
        Route::post('banques', [BanqueController::class, 'store'])->name('banques.store');
        Route::put('banques/{banque}', [BanqueController::class, 'update'])->name('banques.update');
        Route::delete('banques/{banque}', [BanqueController::class, 'destroy'])->name('banques.destroy');
        Route::get('type-depenses', [TypeDepenseController::class, 'index'])->name('type-depenses.index');
        Route::post('type-depenses', [TypeDepenseController::class, 'store'])->name('type-depenses.store');
        Route::put('type-depenses/{typeDepense}', [TypeDepenseController::class, 'update'])->name('type-depenses.update');
        Route::delete('type-depenses/{typeDepense}', [TypeDepenseController::class, 'destroy'])->name('type-depenses.destroy');
        Route::get('fournisseurs', [FournisseurController::class, 'index'])->name('fournisseurs.index');
        Route::post('fournisseurs', [FournisseurController::class, 'store'])->name('fournisseurs.store');
        Route::put('fournisseurs/{fournisseur}', [FournisseurController::class, 'update'])->name('fournisseurs.update');
        Route::delete('fournisseurs/{fournisseur}', [FournisseurController::class, 'destroy'])->name('fournisseurs.destroy');
    });

    // Administration système (SuperAdmin IT + Administrateur)
    Route::middleware('role:it,administrateur')->group(function () {
        // Articles & Agences & Familles
        Route::get('articles/export-template', [ArticleController::class, 'exportTemplate'])->name('articles.export-template');
        Route::post('articles/import', [ArticleController::class, 'import'])->name('articles.import');
        Route::resource('articles', ArticleController::class);
        Route::resource('agences', AgenceController::class);
        Route::post('zones', [ZoneController::class, 'store'])->name('zones.store');
        Route::put('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update');
        Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy');
        Route::post('apporteurs-affaires/sync-flexcube', [ApporteurAffaireController::class, 'syncFlexcube'])->name('apporteurs-affaires.sync-flexcube');
        Route::get('apporteurs-affaires', [ApporteurAffaireController::class, 'index'])->name('apporteurs-affaires.index');
        Route::post('apporteurs-affaires', [ApporteurAffaireController::class, 'store'])->name('apporteurs-affaires.store');
        Route::put('apporteurs-affaires/{coficarteApporteur}', [ApporteurAffaireController::class, 'update'])->name('apporteurs-affaires.update');
        Route::delete('apporteurs-affaires/{coficarteApporteur}', [ApporteurAffaireController::class, 'destroy'])->name('apporteurs-affaires.destroy');

        // Familles → Catégories → Sous-Catégories
        Route::get('familles/export-template', [FamilleController::class, 'exportTemplate'])->name('familles.template');
        Route::post('familles/import', [FamilleController::class, 'import'])->name('familles.import');
        Route::resource('familles', FamilleController::class);
        Route::get('familles/{famille}/categories', [FamilleController::class, 'categories'])->name('familles.categories');
        Route::get('categories/{categorie}/sous-categories', [FamilleController::class, 'sousCategories'])->name('categories.sous-categories');
        Route::resource('categories', CategorieController::class)->except(['index', 'show']);
        Route::resource('sous-categories', SousCategorieController::class)->except(['index', 'show']);
    });

    // Routes pour les validations N+1 (AVANT le resource pour éviter que "n1" soit interprété comme {fed})
    Route::get('feds/n1', [N1FedController::class, 'index'])->name('feds.n1.index')->middleware('role:n_plus_1');
    Route::get('feds/n1/{fed}', [N1FedController::class, 'show'])->name('feds.n1.show')->middleware('role:n_plus_1');
    Route::post('feds/n1/{fed}/approve', [N1FedController::class, 'approve'])->name('feds.n1.approve')->middleware('role:n_plus_1');
    Route::post('feds/n1/{fed}/reject', [N1FedController::class, 'reject'])->name('feds.n1.reject')->middleware('role:n_plus_1');
    Route::post('feds/n1/{fed}/needs-info', [N1FedController::class, 'needsInfo'])->name('feds.n1.needs_info')->middleware('role:n_plus_1');
    Route::post('feds/n1/{fed}/expert-opinion', [N1FedController::class, 'expertOpinion'])->name('feds.n1.expert_opinion')->middleware('role:n_plus_1');

    // Routes pour le responsable Achats
    Route::get('achats/tableaux-comparatifs', [AchatsFedController::class, 'tableauxComparatifs'])
        ->name('achats.tableaux-comparatifs')->middleware(['auth', 'role:responsable_achats']);
    Route::get('feds/achats', [AchatsFedController::class, 'index'])->name('feds.achats.index')->middleware('role:responsable_achats');
    Route::get('feds/achats/{fed}', [AchatsFedController::class, 'show'])->name('feds.achats.show')->middleware('role:responsable_achats');
    Route::get('feds/achats/{fed}/cotation', [AchatsFedController::class, 'cotation'])->name('feds.achats.cotation')->middleware('role:responsable_achats');
    Route::post('feds/achats/{fed}/offres', [AchatsFedController::class, 'storeOffres'])->name('feds.achats.offres')->middleware('role:responsable_achats');
    Route::post('feds/achats/{fed}/transmit', [AchatsFedController::class, 'transmitToFacilities'])->name('feds.achats.transmit')->middleware('role:responsable_achats');
    Route::post('feds/achats/{fed}/reject', [AchatsFedController::class, 'reject'])->name('feds.achats.reject')->middleware('role:responsable_achats');
    Route::post('feds/achats/{fed}/needs-info', [AchatsFedController::class, 'needsInfo'])->name('feds.achats.needs_info')->middleware('role:responsable_achats');

    // Routes pour le responsable Facilities
    Route::get('feds/facilities', [FacilitiesFedController::class, 'index'])->name('feds.facilities.index')->middleware('role:responsable_facilities');
    Route::get('feds/facilities/{fed}', [FacilitiesFedController::class, 'show'])->name('feds.facilities.show')->middleware('role:responsable_facilities');
    Route::post('feds/facilities/{fed}/approve', [FacilitiesFedController::class, 'approve'])->name('feds.facilities.approve')->middleware('role:responsable_facilities');
    Route::post('feds/facilities/{fed}/reject', [FacilitiesFedController::class, 'reject'])->name('feds.facilities.reject')->middleware('role:responsable_facilities');
    Route::post('feds/facilities/{fed}/needs-info', [FacilitiesFedController::class, 'needsInfo'])->name('feds.facilities.needs_info')->middleware('role:responsable_facilities');

    Route::get('feds/cg', [CGFedController::class, 'index'])->name('feds.cg.index')->middleware('role:controle_de_gestion');
    Route::get('feds/cg/{fed}', [CGFedController::class, 'show'])->name('feds.cg.show')->middleware('role:controle_de_gestion');
    Route::get('feds/cg/{fed}/reclasser', [CGFedController::class, 'showReclasser'])->name('feds.cg.reclasser')->middleware('role:controle_de_gestion');
    Route::post('feds/cg/{fed}/treat', [CGFedController::class, 'treat'])->name('feds.cg.treat')->middleware('role:controle_de_gestion');
    Route::post('feds/cg/{fed}/reclassify-transfer', [CGFedController::class, 'reclassifyTransfer'])->name('feds.cg.reclassify_transfer')->middleware('role:controle_de_gestion');
    Route::post('feds/cg/{fed}/change-budget-line', [CGFedController::class, 'changeBudgetLine'])->name('feds.cg.change_budget_line')->middleware('role:controle_de_gestion');

    // Routes pour le DAF
    Route::get('feds/daf', [DafFedController::class, 'index'])->name('feds.daf.index')->middleware('role:daf');
    Route::get('feds/daf/{fed}', [DafFedController::class, 'show'])->name('feds.daf.show')->middleware('role:daf');
    Route::post('feds/daf/{fed}/approve', [DafFedController::class, 'approve'])->name('feds.daf.approve')->middleware('role:daf');
    Route::post('feds/daf/{fed}/reject', [DafFedController::class, 'reject'])->name('feds.daf.reject')->middleware('role:daf');
    Route::post('feds/daf/{fed}/approve-reclass', [DafFedController::class, 'approveReclass'])->name('feds.daf.approve_reclass')->middleware('role:daf');
    Route::post('feds/daf/{fed}/reject-reclass', [DafFedController::class, 'rejectReclass'])->name('feds.daf.reject_reclass')->middleware('role:daf');

    // Routes pour le DGA
    Route::get('feds/dga', [DgaFedController::class, 'index'])->name('feds.dga.index')->middleware('role:dga');
    Route::get('feds/dga/{fed}', [DgaFedController::class, 'show'])->name('feds.dga.show')->middleware('role:dga');
    Route::post('feds/dga/{fed}/approve', [DgaFedController::class, 'approve'])->name('feds.dga.approve')->middleware('role:dga');
    Route::post('feds/dga/{fed}/reject', [DgaFedController::class, 'reject'])->name('feds.dga.reject')->middleware('role:dga');

    // Routes pour les Paramètres (IT uniquement)
    Route::get('settings/app', [AppSettingController::class, 'index'])->name('settings.app.index')->middleware('role:it,administrateur');
    Route::put('settings/app', [AppSettingController::class, 'update'])->name('settings.app.update')->middleware('role:it,administrateur');

    // Routes pour les bons de commande
    Route::get('bons-de-commande', [BonDeCommandeController::class, 'index'])->name('bons-de-commande.index');
    Route::get('bons-de-commande/{fed}', [BonDeCommandeController::class, 'show'])->name('bons-de-commande.show');

    // Écritures comptables
    Route::middleware('module:ecritures')->group(function () {
        Route::get('ecritures-comptables/export', [EcritureComptableController::class, 'export'])->name('ecritures-comptables.export');
        Route::get('ecritures-comptables', [EcritureComptableController::class, 'index'])->name('ecritures-comptables.index');
    });

    // Reconciliation Flexcube (front)
    Route::middleware('module:reconciliation')->group(function () {
        Route::get('reconciliation-flexcube', [ReconciliationFlexcubeController::class, 'index'])
            ->name('reconciliation-flexcube.index');

        Route::get('reconciliation-flexcube/historique', [HistoriqueController::class, 'index'])
            ->name('reconciliation-flexcube.historique.index');
        Route::get('reconciliation-flexcube/historique/{run}/download', [HistoriqueController::class, 'download'])
            ->name('reconciliation-flexcube.historique.download');
        Route::post('reconciliation-flexcube/historique/{run}/relancer', [HistoriqueController::class, 'relancer'])
            ->name('reconciliation-flexcube.historique.relancer');

        Route::get('reconciliation-flexcube/reconciliation', [ReconciliationController::class, 'index'])
            ->name('reconciliation-flexcube.reconciliation.index');
        Route::get('reconciliation-flexcube/gateway/health', [ReconciliationController::class, 'health'])
            ->name('reconciliation-flexcube.gateway.health');
        Route::get('reconciliation-flexcube/gateway/partenaires', [ReconciliationController::class, 'gatewayPartenaires'])
            ->name('reconciliation-flexcube.gateway.partenaires');
        Route::get('reconciliation-flexcube/gateway/statuts', [ReconciliationController::class, 'gatewayStatuts'])
            ->name('reconciliation-flexcube.gateway.statuts');
        Route::get('reconciliation-flexcube/gateway/tables', [ReconciliationController::class, 'gatewayTables'])
            ->name('reconciliation-flexcube.gateway.tables');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}', [ReconciliationController::class, 'show'])
            ->name('reconciliation-flexcube.reconciliation.show');
        Route::post('reconciliation-flexcube/reconciliation/{partenaire}/charger', [ReconciliationController::class, 'charger'])
            ->name('reconciliation-flexcube.reconciliation.charger');
        Route::post('reconciliation-flexcube/reconciliation/{partenaire}/run', [ReconciliationController::class, 'run'])
            ->name('reconciliation-flexcube.reconciliation.run');
        Route::post('reconciliation-flexcube/reconciliation/{partenaire}/reset', [ReconciliationController::class, 'reset'])
            ->name('reconciliation-flexcube.reconciliation.reset');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}/results', [ReconciliationController::class, 'results'])
            ->name('reconciliation-flexcube.reconciliation.results');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}/carte', [ReconciliationController::class, 'carte'])
            ->name('reconciliation-flexcube.reconciliation.carte');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}/graphe/statut', [ReconciliationController::class, 'grapheStatut'])
            ->name('reconciliation-flexcube.reconciliation.graphe.statut');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}/graphe/evolution', [ReconciliationController::class, 'grapheEvolution'])
            ->name('reconciliation-flexcube.reconciliation.graphe.evolution');
        Route::get('reconciliation-flexcube/reconciliation/{partenaire}/db/{resource}', [ReconciliationController::class, 'db'])
            ->where('resource', 'excel|excel-w2b|excel-b2w|flex|flex-w2b|flex-b2w|reconciliation|reconciliation-resume|reconciliation-taux|reconciliation-summary|reconciliation-carte-resume|reconciliation-agence|reconciliation-agence-resume|reconciliation-agence-taux')
            ->name('reconciliation-flexcube.reconciliation.db');

        // Référentiel partenaires : superadmin (IT) ou administrateur uniquement
        Route::middleware('role:administrateur')->group(function () {
            Route::get('reconciliation-flexcube/partenaires', [PartenaireController::class, 'index'])
                ->name('reconciliation-flexcube.partenaires.index');
            Route::post('reconciliation-flexcube/partenaires', [PartenaireController::class, 'store'])
                ->name('reconciliation-flexcube.partenaires.store');
            Route::put('reconciliation-flexcube/partenaires/{partenaire}', [PartenaireController::class, 'update'])
                ->name('reconciliation-flexcube.partenaires.update');
            Route::patch('reconciliation-flexcube/partenaires/{partenaire}/actif', [PartenaireController::class, 'toggleActif'])
                ->name('reconciliation-flexcube.partenaires.toggle-actif');
            Route::delete('reconciliation-flexcube/partenaires/{partenaire}', [PartenaireController::class, 'destroy'])
                ->name('reconciliation-flexcube.partenaires.destroy');
        });
    });

    // Opérations diverses
    Route::middleware('module:od')->group(function () {
        Route::get('operations-diverses', [OperationDiverseController::class, 'index'])->name('operations-diverses.index');
        Route::get('operations-diverses/piece-comptable/template-csv', [OperationDiverseController::class, 'pieceComptableTemplateCsv'])->name('operations-diverses.piece-comptable.template-csv');
        Route::post('operations-diverses/piece-comptable', [OperationDiverseController::class, 'pieceComptableStore'])->name('operations-diverses.piece-comptable.store');
        Route::get('operations-diverses/piece-comptable/manuelle', [OperationDiverseController::class, 'pieceComptableManuelle'])->name('operations-diverses.piece-comptable.manuelle');
        Route::post('operations-diverses/piece-comptable/manuelle', [OperationDiverseController::class, 'pieceComptableManuelleStore'])->name('operations-diverses.piece-comptable.manuelle.store');
        Route::get('operations-diverses/piece-comptable/{classeur}/modifier', [OperationDiverseController::class, 'pieceComptableModifier'])->name('operations-diverses.piece-comptable.modifier');
        Route::put('operations-diverses/piece-comptable/{classeur}', [OperationDiverseController::class, 'pieceComptableUpdate'])->name('operations-diverses.piece-comptable.update');
        Route::put('operations-diverses/piece-comptable/{classeur}/manuelle', [OperationDiverseController::class, 'pieceComptableManuelleUpdate'])->name('operations-diverses.piece-comptable.manuelle.update');
        Route::get('operations-diverses/piece-comptable/{classeur}/resume', [OperationDiverseController::class, 'pieceComptableResume'])->name('operations-diverses.piece-comptable.resume');
        Route::post('operations-diverses/piece-comptable/{classeur}/integrer', [OperationDiverseController::class, 'pieceComptableIntegrer'])->name('operations-diverses.piece-comptable.integrer');
        Route::post('operations-diverses/piece-comptable/{classeur}/valider-checker', [OperationDiverseController::class, 'pieceComptableValiderChecker'])->name('operations-diverses.piece-comptable.valider-checker');
        Route::post('operations-diverses/piece-comptable/{classeur}/rejeter-checker', [OperationDiverseController::class, 'pieceComptableRejeterChecker'])->name('operations-diverses.piece-comptable.rejeter-checker');
        Route::post('operations-diverses/piece-comptable/{classeur}/reaffecter-checker', [OperationDiverseController::class, 'pieceComptableReaffecterChecker'])->name('operations-diverses.piece-comptable.reaffecter-checker');
        Route::post('operations-diverses/piece-comptable/{classeur}/controle', [OperationDiverseController::class, 'pieceComptableControle'])->name('operations-diverses.piece-comptable.controle');
        Route::post('operations-diverses/piece-comptable/{classeur}/controle-anomalie', [OperationDiverseController::class, 'pieceComptableControleAnomalie'])->name('operations-diverses.piece-comptable.controle-anomalie');
        Route::post('operations-diverses/piece-comptable/{classeur}/ack-correction', [OperationDiverseController::class, 'pieceComptableAckCorrection'])->name('operations-diverses.piece-comptable.ack-correction');
        Route::post('operations-diverses/piece-comptable/{classeur}/ajouter-justificatifs', [OperationDiverseController::class, 'pieceComptableAjouterJustificatifs'])->name('operations-diverses.piece-comptable.ajouter-justificatifs');
        Route::post('operations-diverses/piece-comptable/{classeur}/restaurer', [OperationDiverseController::class, 'pieceComptableRestore'])->withTrashed()->name('operations-diverses.piece-comptable.restaurer');
        Route::delete('operations-diverses/piece-comptable/{classeur}/definitif', [OperationDiverseController::class, 'pieceComptableForceDestroy'])->withTrashed()->name('operations-diverses.piece-comptable.force-destroy');
        Route::delete('operations-diverses/piece-comptable/{classeur}', [OperationDiverseController::class, 'pieceComptableDestroy'])->name('operations-diverses.piece-comptable.destroy');
        Route::get('operations-diverses/piece-comptable/{classeur}/pdf', [OperationDiverseController::class, 'pieceComptablePdf'])->name('operations-diverses.piece-comptable.pdf');
        Route::get('operations-diverses/classeurs/{classeur}/pieces/{piece}/download', [OperationDiverseController::class, 'justificatifDownload'])->name('operations-diverses.justificatif.download');
        Route::get('operations-diverses/classeurs/{classeur}/pieces/{piece}/preview', [OperationDiverseController::class, 'justificatifPreview'])->name('operations-diverses.justificatif.preview');
        Route::delete('operations-diverses/classeurs/{classeur}/pieces/{piece}', [OperationDiverseController::class, 'justificatifDestroy'])->name('operations-diverses.justificatif.destroy');
        Route::get('operations-diverses/piece-comptable', [OperationDiverseController::class, 'pieceComptable'])->name('operations-diverses.piece-comptable');
        Route::get('operations-diverses/integrations', [OperationDiverseController::class, 'integrations'])->name('operations-diverses.integrations');
        Route::get('operations-diverses/attente-validation', [OperationDiverseController::class, 'attenteValidation'])->name('operations-diverses.attente-validation');
        Route::get('operations-diverses/corbeille', [OperationDiverseController::class, 'corbeille'])->name('operations-diverses.corbeille');
        Route::get('operations-diverses/archivage', [OperationDiverseController::class, 'archivage'])->name('operations-diverses.archivage');
    });

    // Produits divers (clé technique module: pod)
    Route::middleware('module:pod')->prefix('pod')->name('pod.')->group(function () {
        Route::get('/', fn () => redirect()->route('pod.produits.index'))->name('index');
        Route::get('produits', [PodProduitController::class, 'index'])->name('produits.index');
        Route::get('produits/create', [PodProduitController::class, 'create'])->name('produits.create');
        Route::post('produits', [PodProduitController::class, 'store'])->name('produits.store');
        Route::get('produits/{produit}', [PodProduitController::class, 'show'])->name('produits.show');
        Route::get('produits/{produit}/edit', [PodProduitController::class, 'edit'])->name('produits.edit');
        Route::put('produits/{produit}', [PodProduitController::class, 'update'])->name('produits.update');
        Route::delete('produits/{produit}', [PodProduitController::class, 'destroy'])->name('produits.destroy');
        Route::post('produits/{produit}/statut', [PodProduitController::class, 'updateStatut'])->name('produits.statut');
        Route::post('parametres/taux-taf', [PodProduitController::class, 'updateTauxTafDefaut'])->name('parametres.taux-taf');
        Route::post('parametres/sync-cache-prets', [PodProduitController::class, 'syncCachePrets'])
            ->middleware('throttle:2,10')
            ->name('parametres.sync-cache-prets');
        Route::get('import', [PodProduitController::class, 'importForm'])->name('import');
        Route::post('import', [PodProduitController::class, 'import'])->name('import.store');

        Route::get('tables', [PodDataTableController::class, 'index'])->name('tables.index');
        Route::get('tables/create', [PodDataTableController::class, 'create'])->name('tables.create');
        Route::post('tables', [PodDataTableController::class, 'store'])->name('tables.store');
        Route::get('tables/options/{code}', [PodDataTableController::class, 'options'])->name('tables.options');
        Route::get('tables/cache-prets', [PodDataTableController::class, 'showCachePrets'])->name('tables.cache-prets');
        Route::get('tables/{podDataTable}', [PodDataTableController::class, 'show'])->name('tables.show');
        Route::get('tables/{podDataTable}/edit', [PodDataTableController::class, 'edit'])->name('tables.edit');
        Route::put('tables/{podDataTable}', [PodDataTableController::class, 'update'])->name('tables.update');
        Route::delete('tables/{podDataTable}', [PodDataTableController::class, 'destroy'])->name('tables.destroy');
        Route::post('tables/{podDataTable}/import', [PodDataTableController::class, 'import'])->name('tables.import');
        Route::post('tables/{podDataTable}/rows', [PodDataTableController::class, 'storeRow'])->name('tables.rows.store');
        Route::delete('tables/{podDataTable}/rows/{row}', [PodDataTableController::class, 'destroyRow'])->name('tables.rows.destroy');

        Route::get('operations', [PodOperationController::class, 'index'])->name('operations.index');
        Route::get('operations/create', [PodOperationController::class, 'create'])->name('operations.create');
        Route::post('operations/preview', [PodOperationController::class, 'preview'])->name('operations.preview');
        Route::post('operations/recherche', [PodOperationController::class, 'recherche'])
            ->middleware('throttle:30,1')
            ->name('operations.recherche');
        Route::post('operations', [PodOperationController::class, 'store'])->name('operations.store');
        Route::get('operations/{operation}', [PodOperationController::class, 'show'])->name('operations.show');
        Route::post('operations/{operation}/valider', [PodOperationController::class, 'valider'])->name('operations.valider');
        Route::post('operations/{operation}/suspendre', [PodOperationController::class, 'suspendre'])->name('operations.suspendre');
        Route::post('operations/{operation}/reprendre', [PodOperationController::class, 'reprendre'])->name('operations.reprendre');
        Route::post('operations/{operation}/rejeter', [PodOperationController::class, 'rejeter'])->name('operations.rejeter');
        Route::post('operations/{operation}/annuler', [PodOperationController::class, 'annuler'])->name('operations.annuler');
        Route::get('operations/{operation}/pieces/{piece}', [PodOperationController::class, 'piece'])->name('operations.pieces');
        Route::get('operations/{operation}/pdf', [PodOperationController::class, 'pdf'])->name('operations.pdf');
        Route::delete('operations/{operation}', [PodOperationController::class, 'destroy'])->name('operations.destroy');
    });

    // Routes pour les FED (demandeur)
    Route::resource('feds', FedController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::post('feds/{fed}/submit', [FedController::class, 'submit'])->name('feds.submit');

    // Routes pour les Appels d'Offres (TDR)
    Route::resource('appel-offres', AppelOffreController::class);
    Route::post('appel-offres/{appelOffre}/publish', [AppelOffreController::class, 'publish'])->name('appel-offres.publish');
    Route::get('appel-offres/{appelOffre}/opening-session', [AppelOffreController::class, 'openingSession'])->name('appel-offres.opening-session');
    Route::post('appel-offres/{appelOffre}/start-evaluation', [AppelOffreController::class, 'startEvaluation'])->name('appel-offres.start-evaluation');
    Route::get('appel-offres/{appelOffre}/pv-ouverture', [AppelOffreController::class, 'pvOuverture'])->name('appel-offres.pv-ouverture');
    Route::get('appel-offres/{appelOffre}/compare', [EvaluationController::class, 'compare'])->name('evaluations.compare');
    Route::get('appel-offres/{appelOffre}/pv-evaluation', [EvaluationController::class, 'pvEvaluation'])->name('evaluations.pv_evaluation');

    // Routes pour le Comité
    Route::get('comites', [ComiteController::class, 'index'])->name('comites.index');
    Route::get('appel-offres/{appelOffre}/comites/create', [ComiteController::class, 'create'])->name('comites.create');
    Route::post('appel-offres/{appelOffre}/comites', [ComiteController::class, 'store'])->name('comites.store');
    Route::get('comites/{comite}/edit', [ComiteController::class, 'edit'])->name('comites.edit');
    Route::put('comites/{comite}', [ComiteController::class, 'update'])->name('comites.update');

    // Routes pour les Offres
    Route::get('appel-offres/{appelOffre}/offres/create', [OffreController::class, 'create'])->name('offres.create');
    Route::post('appel-offres/{appelOffre}/offres', [OffreController::class, 'store'])->name('offres.store');

    // Routes pour les Évaluations
    Route::get('offres/{offre}/evaluations/create', [EvaluationController::class, 'create'])->name('evaluations.create');
    Route::post('offres/{offre}/evaluations', [EvaluationController::class, 'store'])->name('evaluations.store');

    // Routes pour la Gestion de Stock
    Route::middleware('role:it,responsable_achats,responsable_stock')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('stock/movements', [StockController::class, 'movements'])->name('stock.movements');
        Route::post('stock/movements', [StockController::class, 'store'])->name('stock.movements.store');

        Route::post('demandes-approvisionnement/{demande}/status', [DemandeApprovisionnementController::class, 'updateStatus'])->name('demandes-approvisionnement.update-status');
    });

    Route::resource('demandes-approvisionnement', DemandeApprovisionnementController::class)->parameters([
        'demandes-approvisionnement' => 'demande',
    ]);

    // Module Monétique
    Route::middleware('module:monetique')->prefix('monetique')->group(function () {
        Route::get('coficarte', [CoficarteController::class, 'index'])->name('monetique.coficarte');

        Route::get('pilotage', [PilotageController::class, 'index'])->name('monetique.pilotage');
        Route::get('pilotage/export', [PilotageController::class, 'export'])->name('monetique.pilotage.export');

        Route::middleware('role:monetique')->group(function () {
            Route::get('demandes-approvisionnement', [SupplyRequestController::class, 'monetiqueIndex'])
                ->name('monetique.demandestransfert.index');
            Route::post('demandes-approvisionnement/{coficarte_supply_request}/refuser', [SupplyRequestController::class, 'monetiqueRefuser'])
                ->name('monetique.demandestransfert.refuser');
            Route::get('parametrage/seuils-stock', [StockThresholdController::class, 'edit'])->name('monetique.parametrage.seuils-stock');
            Route::put('parametrage/seuils-stock', [StockThresholdController::class, 'update'])->name('monetique.parametrage.seuils-stock.update');
            Route::get('campagnes', [CampaignController::class, 'index'])->name('monetique.campagnes.index');
            Route::post('campagnes', [CampaignController::class, 'store'])->name('monetique.campagnes.store');
            Route::put('campagnes/{campagne}', [CampaignController::class, 'update'])->name('monetique.campagnes.update');
        });

        Route::prefix('cartes')->group(function () {
            Route::get('ajouter', [CarteController::class, 'create'])->name('monetique.cartes.ajouter');
            Route::post('/', [CarteController::class, 'store'])->name('monetique.cartes.store');
            Route::get('modifier-prix', [CarteController::class, 'modifierPrix'])->name('monetique.cartes.modifier-prix');
            Route::put('prix', [CarteController::class, 'updateBulkPrix'])->name('monetique.cartes.prix');
            Route::get('modifier-lots', [CarteController::class, 'modifierLots'])->name('monetique.cartes.modifier-lots');
            Route::put('lots', [CarteController::class, 'updateBulkLot'])->name('monetique.cartes.lots');
            Route::get('en-stock', [CarteController::class, 'enStock'])->name('monetique.cartes.en-stock');
            Route::put('{coficarte_card}/lot', [CarteController::class, 'updateLot'])->name('monetique.cartes.lot');
            Route::put('{coficarte_card}', [CarteController::class, 'update'])->name('monetique.cartes.update');
            Route::delete('{coficarte_card}', [CarteController::class, 'destroy'])->name('monetique.cartes.destroy');
            Route::get('vendus', [CarteController::class, 'vendus'])->name('monetique.cartes.vendus');
            Route::get('{coficarte_card}/mouvements', [CarteController::class, 'mouvements'])->name('monetique.cartes.mouvements');
        });

        Route::prefix('transferts')->group(function () {
            Route::get('nouveau', [TransfertController::class, 'create'])->name('monetique.transferts.nouveau');
            Route::post('/', [TransfertController::class, 'store'])->name('monetique.transferts.store');
            Route::get('en-attente', [TransfertController::class, 'enAttente'])->name('monetique.transferts.en-attente');
            Route::get('historique', [TransfertController::class, 'historique'])->name('monetique.transferts.historique');
            Route::post('{coficarte_transfer}/annuler', [TransfertController::class, 'annuler'])->name('monetique.transferts.annuler');
            Route::post('{coficarte_transfer}/valider-reception', [TransfertController::class, 'validerReception'])->name('monetique.transferts.valider-reception');
            Route::get('{coficarte_transfer}/bon-pdf', [TransfertController::class, 'bonPdf'])->name('monetique.transferts.bon-pdf');
            Route::get('{coficarte_transfer}', [TransfertController::class, 'show'])->name('monetique.transferts.show');
        });

        Route::middleware('role:ca')->prefix('agence')->group(function () {
            Route::get('retour-cartes', [ChefAgenceController::class, 'retourCartes'])->name('monetique.agence.retour-cartes');
            Route::post('retour-cartes', [ChefAgenceController::class, 'retourCartesStore'])->name('monetique.agence.retour-cartes.store');
            Route::get('approvisionnement-cc', [ChefAgenceController::class, 'approvisionnementCc'])->name('monetique.agence.approvisionnement-cc');
            Route::post('approvisionnement-cc', [ChefAgenceController::class, 'approvisionnementCcStore'])->name('monetique.agence.approvisionnement-cc.store');
            Route::get('suivi', [ChefAgenceController::class, 'suivi'])->name('monetique.agence.suivi');
            Route::get('demandes-approvisionnement', [SupplyRequestController::class, 'chefIndex'])->name('monetique.agence.demandes-approvisionnement');
            Route::post('demandes-approvisionnement', [SupplyRequestController::class, 'chefStore'])->name('monetique.agence.demandes-approvisionnement.store');
            Route::post('demandes-approvisionnement/{coficarte_supply_request}/annuler', [SupplyRequestController::class, 'chefAnnuler'])
                ->name('monetique.agence.demandes-approvisionnement.annuler');
        });

        Route::middleware('role:cc')->prefix('cc')->group(function () {
            Route::get('delester-chef-agence', [ChefAgenceController::class, 'delesterCcVersChefAgence'])->name('monetique.cc.delester-chef-agence');
            Route::post('delester-chef-agence', [ChefAgenceController::class, 'delesterCcVersChefAgenceStore'])->name('monetique.cc.delester-chef-agence.store');
            Route::permanentRedirect('retour-chef-agence', '/monetique/cc/delester-chef-agence');
        });

        Route::prefix('ventes')->group(function () {
            Route::get('nouveau', [VenteController::class, 'create'])->name('monetique.ventes.nouveau');
            Route::post('/', [VenteController::class, 'store'])->name('monetique.ventes.store');
            Route::get('historique', [VenteController::class, 'historique'])->name('monetique.ventes.historique');
            Route::get('{coficarte_sale}/fiche-enrolement', [VenteController::class, 'ficheEnrolement'])->name('monetique.ventes.fiche-enrolement');
        });

        Route::prefix('recharges')->group(function () {
            Route::get('nouveau', [RechargeController::class, 'create'])->name('monetique.recharges.nouveau');
            Route::post('/', [RechargeController::class, 'store'])->name('monetique.recharges.store');
            Route::get('historique', [RechargeController::class, 'historique'])->name('monetique.recharges.historique');
        });

        Route::middleware('role:caissier,monetique,it')->group(function () {
            Route::get('encaissements', [EncaissementController::class, 'caisse'])->name('monetique.encaissements');
            Route::get('encaissements/ventes', fn () => redirect()->route('monetique.encaissements'))->name('monetique.encaissements.ventes');
            Route::get('encaissements/recharges', fn () => redirect()->route('monetique.encaissements'))->name('monetique.encaissements.recharges');
            Route::post('encaissements/ventes/{coficarte_sale}/confirmer', [EncaissementController::class, 'confirmerVente'])->name('monetique.encaissements.ventes.confirmer');
            Route::post('encaissements/ventes/{coficarte_sale}/rejeter', [EncaissementController::class, 'rejeterVente'])->name('monetique.encaissements.ventes.rejeter');
            Route::post('encaissements/recharges/{coficarte_recharge}/confirmer', [EncaissementController::class, 'confirmerRecharge'])->name('monetique.encaissements.recharges.confirmer');
            Route::post('encaissements/recharges/{coficarte_recharge}/rejeter', [EncaissementController::class, 'rejeterRecharge'])->name('monetique.encaissements.recharges.rejeter');
        });
    });

});

// Routes publiques pour les Fournisseurs (Soumission via URL signée)
Route::middleware(['signed'])->group(function () {
    Route::get('fournisseur/soumission/{appelOffre}/{fournisseur}', [PublicSoumissionController::class, 'create'])->name('public.soumission.create');
    Route::post('fournisseur/soumission/{appelOffre}/{fournisseur}', [PublicSoumissionController::class, 'store'])->name('public.soumission.store');
});
