<?php

use App\Modules\Core\Companies\CompanyController;
use App\Modules\Core\Companies\CompanyEstablishmentController;
use App\Modules\Core\Companies\PartnerLogoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:companies.manage'])->prefix('admin/companies')->name('admin.companies.')->group(function () {
    Route::get('/', [CompanyController::class, 'index'])->name('index');
    Route::get('create', [CompanyController::class, 'create'])->name('create');
    Route::post('preview', [CompanyController::class, 'preview'])->name('preview');
    Route::post('/', [CompanyController::class, 'store'])->name('store');
    Route::get('{company}/edit', [CompanyController::class, 'edit'])->name('edit');
    Route::put('{company}', [CompanyController::class, 'update'])->name('update');
    Route::post('{company}/logo', [CompanyController::class, 'storeLogo'])->name('logo.store');
    Route::delete('{company}/logo', [CompanyController::class, 'destroyLogo'])->name('logo.destroy');
    Route::post('{company}/signature', [CompanyController::class, 'storeSignature'])->name('signature.store');
    Route::delete('{company}/signature', [CompanyController::class, 'destroySignature'])->name('signature.destroy');
    Route::post('{company}/partner-logos', [PartnerLogoController::class, 'store'])->name('partner-logos.store');
    Route::get('{company}/partner-logos/{partnerLogo}', [PartnerLogoController::class, 'show'])->name('partner-logos.show');
    Route::patch('{company}/partner-logos/{partnerLogo}', [PartnerLogoController::class, 'update'])->name('partner-logos.update');
    Route::delete('{company}/partner-logos/{partnerLogo}', [PartnerLogoController::class, 'destroy'])->name('partner-logos.destroy');
    Route::post('{company}/establishments', [CompanyEstablishmentController::class, 'store'])->name('establishments.store');
    Route::put('{company}/establishments/{establishment}', [CompanyEstablishmentController::class, 'update'])->name('establishments.update');
    Route::delete('{company}/establishments/{establishment}', [CompanyEstablishmentController::class, 'destroy'])->name('establishments.destroy');
});
