<?php

use App\Modules\Crm\Export\ExportController;
use App\Modules\Crm\Partners\PartnerOfferController;
use App\Modules\Crm\Partners\PartnerPageController;
use App\Modules\Crm\Partners\PartnerSaleController;
use Illuminate\Support\Facades\Route;

// CRM › Partenaires (sous-traitants et revendeurs): the scope of the rights is applied by PartnerVisibility.
Route::middleware(['auth'])->prefix('crm/partners')->name('crm.partners.')->group(function () {
    Route::get('/', [PartnerPageController::class, 'index'])->middleware('can:crm.partners.view')->name('index');
    Route::get('export', [ExportController::class, 'partners'])->middleware(['can:crm.partners.view', 'can:crm.export', 'throttle:crm-export'])->name('export');

    Route::middleware('can:crm.partners.manage')->group(function () {
        Route::get('clients', [PartnerPageController::class, 'clients'])->middleware('throttle:crm-search')->name('clients');
        Route::post('offers', [PartnerOfferController::class, 'store'])->name('offers.store');
        Route::put('offers/{partnerOffer}', [PartnerOfferController::class, 'update'])->name('offers.update');
        Route::delete('offers/{partnerOffer}', [PartnerOfferController::class, 'destroy'])->name('offers.destroy');
        Route::post('sales', [PartnerSaleController::class, 'store'])->name('sales.store');
        Route::put('sales/{partnerSale}', [PartnerSaleController::class, 'update'])->name('sales.update');
        Route::put('sales/{partnerSale}/actual', [PartnerSaleController::class, 'actual'])->name('sales.actual');
        Route::delete('sales/{partnerSale}', [PartnerSaleController::class, 'destroy'])->name('sales.destroy');
    });
});
