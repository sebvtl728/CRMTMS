<?php

use App\Modules\Api\Admin\ApiAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:api.manage'])->prefix('admin/api')->name('admin.api.')->group(function () {
    Route::get('/', [ApiAdminController::class, 'index'])->name('index');
    Route::put('functions/{function}', [ApiAdminController::class, 'updateFunction'])->name('functions.update');
    Route::put('origin', [ApiAdminController::class, 'updateOrigin'])->name('origin.update');
    Route::post('keys', [ApiAdminController::class, 'store'])->name('keys.store');
    Route::put('keys/{apiKey}', [ApiAdminController::class, 'update'])->name('keys.update');
    Route::delete('keys/{apiKey}', [ApiAdminController::class, 'revoke'])->name('keys.revoke');
    Route::get('organisations', [ApiAdminController::class, 'organisations'])->middleware('throttle:crm-search')->name('organisations');
});
