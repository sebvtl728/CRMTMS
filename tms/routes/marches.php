<?php

use App\Modules\Marches\Http\CommitmentBillingController;
use App\Modules\Marches\Http\CommitmentController;
use App\Modules\Marches\Http\CommitmentLinkController;
use App\Modules\Marches\Http\CommitmentReportController;
use App\Modules\Marches\Http\FollowupController;
use App\Modules\Marches\Http\MarchesSettingsController;
use App\Modules\Marches\Http\OrderController;
use App\Modules\Marches\Http\RegionFormController;
use App\Modules\Marches\Http\RegionImportController;
use App\Modules\Marches\Http\RegionPrescriberController;
use App\Modules\Marches\Http\TenderController;
use Illuminate\Support\Facades\Route;

/*
 * Appels d'offres (M3): opportunities of kind « tender », read and written
 * with the rights of the opportunities (Route::bind « tender »: 404 out of
 * reading reach; each write checks the writing reach).
 */
Route::middleware(['auth', 'can:crm.opportunities.view'])->prefix('marches')->name('marches.')->group(function () {
    Route::get('tenders/{tender}/documents/{documentId}/file', [TenderController::class, 'downloadFile'])->name('tenders.documents.file');

    Route::middleware('can:crm.opportunities.update')->group(function () {
        Route::get('tenders/create', [TenderController::class, 'create'])->name('tenders.create');
        Route::post('tenders', [TenderController::class, 'store'])->name('tenders.store');
        Route::post('opportunities/{opportunityId}/tender', [TenderController::class, 'convert'])->name('tenders.convert');
        Route::put('tenders/{tender}', [TenderController::class, 'update'])->name('tenders.update');
        Route::post('tenders/{tender}/lots', [TenderController::class, 'storeLot'])->name('tenders.lots.store');
        Route::put('tenders/{tender}/lots/{lotId}', [TenderController::class, 'updateLot'])->name('tenders.lots.update');
        Route::delete('tenders/{tender}/lots/{lotId}', [TenderController::class, 'destroyLot'])->name('tenders.lots.destroy');
        Route::post('tenders/{tender}/members', [TenderController::class, 'storeMember'])->name('tenders.members.store');
        Route::put('tenders/{tender}/members/{memberId}', [TenderController::class, 'updateMember'])->name('tenders.members.update');
        Route::delete('tenders/{tender}/members/{memberId}', [TenderController::class, 'destroyMember'])->name('tenders.members.destroy');
        Route::post('tenders/{tender}/documents/{documentId}', [TenderController::class, 'updateDocument'])->name('tenders.documents.update');
        Route::delete('tenders/{tender}/documents/{documentId}/file', [TenderController::class, 'destroyFile'])->name('tenders.documents.file.destroy');
    });
});

// The entreprises a groupement may name (commitment form, appel d'offres).
Route::middleware('auth')->get('marches/organisations/search', [TenderController::class, 'searchOrganisations'])->name('marches.organisations.search');

/*
 * Fiche Région of a trainee (M6b): marches.view / marches.manage in the scope
 * of the commitment, or sessions.dossiers.update on the dossier, checked by
 * the controller (404 out of reach, 403 to write without the right).
 */
Route::middleware('auth')->prefix('marches')->name('marches.')->group(function () {
    Route::get('region/communes', [RegionFormController::class, 'communes'])->name('region.communes');
    Route::get('dossiers/{dossierId}/region-forms/{enrolmentId}', [RegionFormController::class, 'show'])->name('region.show');
    Route::put('dossiers/{dossierId}/region-forms/{enrolmentId}', [RegionFormController::class, 'update'])->name('region.update');
    Route::post('dossiers/{dossierId}/region-forms/{enrolmentId}/address-proposal', [RegionFormController::class, 'addressProposal'])->name('region.address');
});

/*
 * Marchés publics: read with marches.view (and its scope: Route::bind
 * « commitment » answers 404 outside it), written with marches.manage.
 */
Route::middleware(['auth', 'can:marches.view'])->prefix('marches')->name('marches.')->group(function () {
    Route::get('/', [CommitmentController::class, 'index'])->name('index');
    Route::get('suivis', [FollowupController::class, 'index'])->name('followups');

    Route::middleware('can:marches.manage')->group(function () {
        Route::put('dossiers/{dossierId}/lot', [CommitmentLinkController::class, 'setDossierLot'])->name('dossiers.lot');
        Route::get('prescribers/{organisationId}', [RegionPrescriberController::class, 'edit'])->name('prescribers.edit');
        Route::put('prescribers/{organisationId}', [RegionPrescriberController::class, 'update'])->name('prescribers.update');
        Route::get('create', [CommitmentController::class, 'create'])->name('create');
        Route::post('/', [CommitmentController::class, 'store'])->name('store');
        Route::get('{commitment}/edit', [CommitmentController::class, 'edit'])->name('edit');
        Route::put('{commitment}', [CommitmentController::class, 'update'])->name('update');
        Route::delete('{commitment}', [CommitmentController::class, 'destroy'])->name('destroy');
        Route::post('{commitment}/lots', [CommitmentController::class, 'saveLot'])->name('lots.save');
        Route::delete('{commitment}/lots/{lotId}', [CommitmentController::class, 'destroyLot'])->name('lots.destroy');
        Route::get('{commitment}/lots/{lotId}/sessions/search', [CommitmentLinkController::class, 'searchSessions'])->name('sessions.search');
        Route::post('{commitment}/lots/{lotId}/sessions', [CommitmentLinkController::class, 'attachSession'])->name('sessions.attach');
        Route::post('{commitment}/lots/{lotId}/sessions/{sessionId}/fund', [CommitmentLinkController::class, 'fundSession'])->name('sessions.fund');
        Route::delete('{commitment}/sessions/{sessionId}', [CommitmentLinkController::class, 'detachSession'])->name('sessions.detach');
        Route::put('{commitment}/sessions/{sessionId}/region-action', [CommitmentLinkController::class, 'setRegionAction'])->name('sessions.region-action');
        Route::post('{commitment}/lots/{lotId}/fundings', [CommitmentLinkController::class, 'attachFunding'])->name('fundings.attach');
        Route::post('{commitment}/orders', [OrderController::class, 'save'])->name('orders.save');
        Route::delete('{commitment}/orders/{orderId}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::delete('{commitment}/fundings/{fundingId}', [CommitmentLinkController::class, 'detachFunding'])->name('fundings.detach');
        Route::post('{commitment}/billing', [CommitmentBillingController::class, 'store'])->name('billing.store');
        Route::put('{commitment}/installments', [CommitmentBillingController::class, 'installments'])->name('installments.save');
    });

    // Exports (M6a): the report to readers, the nominative list to managers (checked in the controller).
    // M6b: the Région trainee import file (managers, checked in the controller).
    Route::get('{commitment}/import-region.csv', [RegionImportController::class, 'download'])->name('region.import');
    Route::delete('{commitment}/region-forms/{enrolmentId}/exported', [RegionImportController::class, 'unmark'])->name('region.unmark');
    Route::get('{commitment}/bilan.csv', [CommitmentReportController::class, 'csv'])->name('report.csv');
    Route::get('{commitment}/bilan.pdf', [CommitmentReportController::class, 'pdf'])->name('report.pdf');
    Route::get('{commitment}/stagiaires.csv', [CommitmentReportController::class, 'trainees'])->name('report.trainees');
    Route::get('{commitment}', [CommitmentController::class, 'show'])->name('show');
});

// Administration › Marchés publics: the notice before the end of a commitment or an order (M2).
Route::middleware(['auth', 'can:marches.settings'])->prefix('admin/marches-settings')->name('admin.marches-settings.')->group(function () {
    Route::get('/', [MarchesSettingsController::class, 'edit'])->name('edit');
    Route::put('/', [MarchesSettingsController::class, 'update'])->name('update');
});
