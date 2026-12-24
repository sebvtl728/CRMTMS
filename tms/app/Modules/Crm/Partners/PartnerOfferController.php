<?php

namespace App\Modules\Crm\Partners;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Partner offers (« formations partenaires »): « Gérer les partenaires » on
 * the « Tout » scope. An offer used by a sale is archived; with the right
 * « Supprimer les formations partenaires » and a reason, it is deleted with
 * its sales instead.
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

    public function destroy(Request $request, PartnerOffer $partnerOffer, AuditRecorder $audit): RedirectResponse
    {
        $this->authorizeOffers($request);
        $inUse = $partnerOffer->sales()->withTrashed()->exists();
        if ($request->has('reason')) {
            abort_unless($request->user()?->can(Permissions::PARTNERS_DELETE), 403);
            $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'max:500']], [
                'reason.required' => 'Indiquez pourquoi vous supprimez cette formation.',
            ])['reason']);
            $count = DB::transaction(function () use ($partnerOffer, $reason, $audit): int {
                $sales = $partnerOffer->sales()->lockForUpdate()->get();
                $sales->each(fn (PartnerSale $sale) => $sale->delete());
                $partnerOffer->update(['deletion_reason' => $reason]);
                $partnerOffer->delete();
                $audit->record('crm.partners.offer_deleted', $partnerOffer, [], ['reason' => PartnerOffer::AUDIT_PERSONAL_MASK, 'sales' => $sales->count()]);

                return $sales->count();
            });

            return back()->with('status', $count > 0 ? "Formation partenaire supprimée avec ses {$count} mouvements." : 'Formation partenaire supprimée.');
        }
        if ($inUse) {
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
