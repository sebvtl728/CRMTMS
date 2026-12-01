<?php

use App\Modules\Core\Guide\GuideController;
use Illuminate\Support\Facades\Route;

// « Ma documentation »: every signed-in user, content limited by his rights.
Route::middleware(['auth'])->get('aide', [GuideController::class, 'show'])->name('guide.show');
