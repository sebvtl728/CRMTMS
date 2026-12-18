<?php

use App\Modules\Api\Http\ApiDispatchController;
use Illuminate\Support\Facades\Route;

// External API (prefix api/v1, middleware in bootstrap/app.php): every
// address runs ApiDispatchController; the function of a route is its
// « function » default, its handler is declared by the owning module.
Route::get('moi', ApiDispatchController::class)->name('api.me');
Route::get('formations', ApiDispatchController::class)->defaults('function', 'catalogue.read')->name('api.catalogue');
Route::get('formations/{id}', ApiDispatchController::class)->defaults('function', 'catalogue.read')->whereUuid('id')->name('api.catalogue.show');
Route::get('sessions', ApiDispatchController::class)->defaults('function', 'sessions.read')->name('api.sessions');
Route::post('candidatures', ApiDispatchController::class)->defaults('function', 'candidatures.receive')->name('api.candidatures');
Route::post('listes-stagiaires', ApiDispatchController::class)->defaults('function', 'trainee_lists.receive')->name('api.trainee-lists');
Route::get('chiffres', ApiDispatchController::class)->defaults('function', 'figures.read')->name('api.figures');
