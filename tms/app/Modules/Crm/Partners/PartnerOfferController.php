<?php

namespace App\Modules\Crm\Partners;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $attributes = $request->offerAttributes();
        if ($partnerOffer->sales()->withTrashed()->exists()) {
            // The sales read their partner, label and unit from the offer: those stay as they were.
            foreach (['organisation_id' => 'Le partenaire', 'direction' => 'Le sens', 'unit_id' => "L'unité"] as $key => $label) {
                if (($attributes[$key] ?? null) !== $partnerOffer->{$key}) {
                    throw ValidationException::withMessages([$key => "{$label} d'une formation déjà utilisée ne se change pas : archivez-la et créez-en une autre."]);
                }
            }
        }
        $partnerOffer->update([...$attributes, 'archived_at' => null]);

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
