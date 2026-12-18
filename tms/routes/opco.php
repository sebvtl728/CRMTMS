<?php

use App\Modules\Opco\Http\OpcoDossierController;
use App\Modules\Opco\Http\OpcoInstalmentController;
use App\Modules\Opco\Http\OpcoLinkController;
use App\Modules\Opco\Http\OpcoToLinkController;
use App\Modules\Opco\Http\OpcoTransmissionController;
use Illuminate\Support\Facades\Route;

/*
 * Module Opco (connector API Convergence): linking a funding of an
 * apprenticeship contract to its OPCO dossier. Rights checked on the
 * dossier of the funding (404 out of reading reach, 403 without update).
 */
Route::middleware('auth')->prefix('opco')->name('opco.')->group(function () {
    Route::get('a-relier', OpcoToLinkController::class)->name('to-link');
    Route::post('fundings/{funding}/preview', [OpcoLinkController::class, 'preview'])->middleware('throttle:connector-test')->name('fundings.preview');
    Route::post('fundings/{funding}/link', [OpcoLinkController::class, 'link'])->name('fundings.link');
    Route::post('dossiers/{opcoDossier}/refresh', [OpcoDossierController::class, 'refresh'])->name('dossiers.refresh');
    Route::delete('dossiers/{opcoDossier}/link', [OpcoLinkController::class, 'unlink'])->name('dossiers.unlink');
    Route::post('instalments/{instalment}/draft', [OpcoInstalmentController::class, 'draft'])->name('instalments.draft');
    Route::post('instalments/{instalment}/portal', [OpcoInstalmentController::class, 'portal'])->name('instalments.portal');
    Route::delete('instalments/{instalment}/portal', [OpcoInstalmentController::class, 'portal'])->name('instalments.unportal');
    Route::post('transmissions/{transmission}/retry', [OpcoTransmissionController::class, 'retry'])->name('transmissions.retry');
});
