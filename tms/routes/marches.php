<?php

use App\Modules\Marches\Http\CommitmentController;
use App\Modules\Marches\Http\CommitmentLinkController;
use App\Modules\Marches\Http\MarchesSettingsController;
use App\Modules\Marches\Http\OrderController;
use Illuminate\Support\Facades\Route;

/*
 * Marchés publics: read with marches.view (and its scope: Route::bind
 * « commitment » answers 404 outside it), written with marches.manage.
 */
Route::middleware(['auth', 'can:marches.view'])->prefix('marches')->name('marches.')->group(function () {
    Route::get('/', [CommitmentController::class, 'index'])->name('index');

    Route::middleware('can:marches.manage')->group(function () {
        Route::put('dossiers/{dossierId}/lot', [CommitmentLinkController::class, 'setDossierLot'])->name('dossiers.lot');
        Route::get('create', [CommitmentController::class, 'create'])->name('create');
        Route::post('/', [CommitmentController::class, 'store'])->name('store');
        Route::get('{commitment}/edit', [CommitmentController::class, 'edit'])->name('edit');
        Route::put('{commitment}', [CommitmentController::class, 'update'])->name('update');
        Route::delete('{commitment}', [CommitmentController::class, 'destroy'])->name('destroy');
        Route::post('{commitment}/lots', [CommitmentController::class, 'saveLot'])->name('lots.save');
        Route::delete('{commitment}/lots/{lotId}', [CommitmentController::class, 'destroyLot'])->name('lots.destroy');
        Route::get('{commitment}/lots/{lotId}/sessions/search', [CommitmentLinkController::class, 'searchSessions'])->name('sessions.search');
        Route::post('{commitment}/lots/{lotId}/sessions', [CommitmentLinkController::class, 'attachSession'])->name('sessions.attach');
        Route::delete('{commitment}/sessions/{sessionId}', [CommitmentLinkController::class, 'detachSession'])->name('sessions.detach');
        Route::post('{commitment}/lots/{lotId}/fundings', [CommitmentLinkController::class, 'attachFunding'])->name('fundings.attach');
        Route::post('{commitment}/orders', [OrderController::class, 'save'])->name('orders.save');
        Route::delete('{commitment}/orders/{orderId}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::delete('{commitment}/fundings/{fundingId}', [CommitmentLinkController::class, 'detachFunding'])->name('fundings.detach');
    });

    Route::get('{commitment}', [CommitmentController::class, 'show'])->name('show');
});

// Administration › Marchés publics: the notice before the end of a commitment or an order (M2).
Route::middleware(['auth', 'can:settings.manage'])->prefix('admin/marches-settings')->name('admin.marches-settings.')->group(function () {
    Route::get('/', [MarchesSettingsController::class, 'edit'])->name('edit');
    Route::put('/', [MarchesSettingsController::class, 'update'])->name('update');
});
