<?php

use App\Modules\Core\Backups\BackupController;
use Illuminate\Support\Facades\Route;

// « Sauvegardes »: settings.manage, self-hosted install only (404 in multi mode, checked by the controller).
Route::middleware(['auth', 'can:settings.manage'])->prefix('admin/backups')->name('admin.backups.')->group(function () {
    Route::get('/', [BackupController::class, 'show'])->name('show');
    Route::post('request', [BackupController::class, 'request'])->name('request');
    // Confirms the user's password before the forms show (comes back to the page, nothing retyped).
    Route::get('confirm', fn () => to_route('admin.backups.show'))->middleware('password.confirm')->name('confirm');
    Route::get('export/download', [BackupController::class, 'download'])->name('export.download');
    // NAS copy and export: carried out by the host; password confirmed, 5 per hour.
    Route::middleware(['password.confirm', 'throttle:backup-ops'])->group(function () {
        Route::post('nas', [BackupController::class, 'nas'])->name('nas');
        Route::post('nas/disconnect', [BackupController::class, 'nasDisconnect'])->name('nas.disconnect');
        Route::post('export', [BackupController::class, 'export'])->name('export');
    });
});
