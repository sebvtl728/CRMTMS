<?php

use App\Modules\Core\Trash\TrashController;
use Illuminate\Support\Facades\Route;

// Administration › Corbeille (spec 2026-12-06): everything trashed, restored by its module's single door.
Route::middleware(['auth', 'can:trash.manage'])->prefix('admin/corbeille')->name('admin.trash.')->group(function () {
    Route::get('/', [TrashController::class, 'index'])->name('index');
    Route::post('{key}/{id}', [TrashController::class, 'restore'])->whereUuid('id')->where('key', '[a-z][a-z0-9_.]{0,63}')
        ->middleware('throttle:trash-restore')->name('restore');
});
