<?php

use App\Modules\Crm\Partners\PartnerOfferController;
use Illuminate\Support\Facades\Route;

// CRM › Partenaires (sous-traitants et revendeurs): the scope of the rights is applied by PartnerVisibility.
Route::middleware(['auth', 'can:crm.partners.manage'])->prefix('crm/partners')->name('crm.partners.')->group(function () {
    Route::post('offers', [PartnerOfferController::class, 'store'])->name('offers.store');
    Route::put('offers/{partnerOffer}', [PartnerOfferController::class, 'update'])->name('offers.update');
    Route::delete('offers/{partnerOffer}', [PartnerOfferController::class, 'destroy'])->name('offers.destroy');
});
