<?php

use App\Modules\Telephonie\Http\PhoneExtensionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:connectors.manage'])->prefix('admin/telephonie')->name('telephonie.')->group(function () {
    Route::get('postes', [PhoneExtensionController::class, 'edit'])->name('extensions.edit');
    Route::put('postes', [PhoneExtensionController::class, 'update'])->name('extensions.update');
});
