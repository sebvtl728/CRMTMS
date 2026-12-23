<?php

namespace App\Modules\Crm\Partners;

use App\Http\Controllers\Controller;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Visibility\CrmVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Partner sales (« mouvements »): « Gérer les partenaires » within its scope;
 * a new sale is the user's (responsible) unless the scope allows more.
 */
class PartnerSaleController extends Controller
{
    public function store(PartnerSaleRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $sale = new PartnerSale([...$request->saleAttributes(), 'responsible_user_id' => $this->responsible($request, $user, $user->id)]);
        $this->guardScope($sale, $user);
        $sale->save();

        return back()->with('status', 'Mouvement enregistré.');
    }

    public function update(PartnerSaleRequest $request, PartnerSale $partnerSale): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(PartnerVisibility::allows($partnerSale, $user, Permissions::PARTNERS_MANAGE), 404);
        $partnerSale->fill([...$request->saleAttributes(), 'responsible_user_id' => $this->responsible($request, $user, $partnerSale->responsible_user_id)]);
        $this->guardScope($partnerSale, $user);
        // The actual share was typed against the old amounts: it no longer holds.
        $cleared = $partnerSale->actual_share_cents !== null
            && $partnerSale->isDirty(['partner_offer_id', 'direction', 'invoiced_by', 'quantity', 'unit_price_cents', 'share_mode', 'share_amount_cents', 'share_rate_bp']);
        if ($cleared) {
            $partnerSale->actual_share_cents = null;
            $partnerSale->actual_reference = null;
        }
        $partnerSale->save();

        return back()->with('status', $cleared ? 'Mouvement modifié. Les montants ont changé : saisissez à nouveau le réel.' : 'Mouvement modifié.');
    }

    public function actual(Request $request, PartnerSale $partnerSale): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(PartnerVisibility::allows($partnerSale, $user, Permissions::PARTNERS_MANAGE), 404);
        $data = $request->validate([
            'actual_share' => ['nullable', 'string', 'max:30'],
            'received' => ['nullable', 'string', 'max:30'],
            'actual_reference' => ['nullable', 'string', 'max:100'],
        ]);
        $fromReceived = $partnerSale->direction === PartnerOffer::RESALE && $partnerSale->invoiced_by === PartnerOffer::PARTNER;
        $field = $fromReceived ? 'received' : 'actual_share';
        $typed = $data[$field] ?? null;
        $cents = PartnerAmounts::cents($typed);
        if ($typed !== null && $typed !== '' && $cents === null) {
            throw ValidationException::withMessages([$field => 'Saisissez un montant, par exemple 1 800,00.']);
        }
        if ($fromReceived && $cents !== null) {
            $sale = PartnerMargin::forSale($partnerSale)['sale_cents'];
            if ($cents > $sale) {
                throw ValidationException::withMessages(['received' => 'Le montant reçu dépasse le prix de vente.']);
            }
            $cents = $sale - $cents;
        }
        $partnerSale->update(['actual_share_cents' => $cents, 'actual_reference' => $cents === null ? null : ($data['actual_reference'] ?? null)]);

        return back()->with('status', $cents === null ? 'Réel retiré.' : 'Réel enregistré.');
    }

    public function destroy(Request $request, PartnerSale $partnerSale): RedirectResponse
    {
        abort_unless(PartnerVisibility::allows($partnerSale, $this->user($request), Permissions::PARTNERS_MANAGE), 404);
        $partnerSale->delete();

        return back()->with('status', 'Mouvement supprimé.');
    }

    /** A sale written outside the « Gérer » scope (another DAS) is refused. */
    private function guardScope(PartnerSale $sale, User $user): void
    {
        $scope = Scopes::of($user, Permissions::PARTNERS_MANAGE);
        if ($scope === AccessScope::Das && ! in_array($sale->das_id, CrmVisibility::followedDas($user), true)) {
            throw ValidationException::withMessages(['das_id' => 'Choisissez un des DAS que vous suivez.']);
        }
    }

    /** The responsible chosen in the form, only with a manage scope wider than « Ses fiches ». */
    private function responsible(Request $request, User $user, ?string $current): string
    {
        $chosen = $request->input('responsible_user_id');
        if (! is_string($chosen) || $chosen === '' || Scopes::of($user, Permissions::PARTNERS_MANAGE) === AccessScope::Own) {
            return $current ?? $user->id;
        }

        return User::query()->whereKey($chosen)->exists() ? $chosen : throw ValidationException::withMessages(['responsible_user_id' => 'Choisissez un utilisateur de la liste.']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
