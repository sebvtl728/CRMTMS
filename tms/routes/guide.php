<?php

use App\Modules\Core\Guide\GuideAdminController;
use App\Modules\Core\Guide\GuideController;
use Illuminate\Support\Facades\Route;

// « Ma documentation »: every signed-in user, content limited by his rights.
Route::middleware(['auth'])->get('aide', [GuideController::class, 'show'])->name('guide.show');

// Administration › Documentation: preview, welcome text and sending.
Route::middleware(['auth', 'can:users.manage'])->prefix('admin/guide')->name('admin.guide.')->group(function () {
    Route::get('/', [GuideAdminController::class, 'index'])->name('index');
    Route::put('settings', [GuideAdminController::class, 'settings'])->name('settings');
    Route::middleware('throttle:guide-send')->group(function () {
        Route::post('users/{user}', [GuideAdminController::class, 'sendUser'])->whereUuid('user')->name('send-user');
        Route::post('roles/{role}', [GuideAdminController::class, 'sendRole'])->whereUuid('role')->name('send-role');
    });
});
