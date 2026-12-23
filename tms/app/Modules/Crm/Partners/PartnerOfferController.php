<?php

namespace App\Modules\Crm\Partners;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Partner offers (« formations partenaires »): « Gérer les partenaires » on
 * the « Tout » scope. An offer used by a sale is archived, never deleted.
 */
class PartnerOfferController extends Controller
{
    public function store(PartnerOfferRequest $request): RedirectResponse
    {
        $this->authorizeOffers($request);
        PartnerOffer::create($request->offerAttributes());

        return back()->with('status', 'Formation partenaire enregistrée.');
    }

    public function update(PartnerOfferRequest $request, PartnerOffer $partnerOffer): RedirectResponse
    {
        $this->authorizeOffers($request);
        $partnerOffer->update([...$request->offerAttributes(), 'archived_at' => null]);

        return back()->with('status', 'Formation partenaire modifiée.');
    }

    public function destroy(Request $request, PartnerOffer $partnerOffer): RedirectResponse
    {
        $this->authorizeOffers($request);
        if ($partnerOffer->sales()->withTrashed()->exists()) {
            $partnerOffer->update(['archived_at' => now()]);

            return back()->with('status', "Formation archivée : des mouvements l'utilisent.");
        }
        $partnerOffer->delete();

        return back()->with('status', 'Formation partenaire supprimée.');
    }

    private function authorizeOffers(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && PartnerVisibility::managesOffers($user), 403);
    }
}
