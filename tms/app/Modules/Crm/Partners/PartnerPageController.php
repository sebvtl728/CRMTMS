<?php

namespace App\Modules\Crm\Partners;

use App\Http\Controllers\Controller;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * CRM › Partenaires: the sales of the period (list, totals) and the partner
 * offers. Prop keys avoid table names of the Crm (architecture test).
 */
class PartnerPageController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $filters = PartnerSaleListQuery::filters($request->query());
        $query = PartnerSaleListQuery::build($filters, $user);

        return Inertia::render('crm/partners/index', [
            'filters' => $filters,
            'sale_rows' => PartnerSaleListQuery::rows($query),
            'totals' => PartnerSaleListQuery::totals($query),
            'offer_rows' => self::offers(),
            'partner_options' => PartnerRoles::options(),
            'unit_options' => ReferenceItem::options(ReferenceList::PartnerUnit)->map(fn ($i) => ['id' => $i->id, 'label' => $i->label])->values()->all(),
            'das_options' => ReferenceItem::options(ReferenceList::Das)->map(fn ($i) => ['id' => $i->id, 'label' => $i->label])->values()->all(),
            'can' => [
                'manage' => $user->can(Permissions::PARTNERS_MANAGE),
                'manage_offers' => PartnerVisibility::managesOffers($user),
                'export' => $user->can(Permissions::EXPORT),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    /** Clients of a sale: identity only, whole organisme (like the dossier pickers). */
    public function clients(Request $request): JsonResponse
    {
        $q = $request->query('q');
        if (! is_string($q) || mb_strlen(trim($q)) < 2) {
            return response()->json(['entreprises' => [], 'personnes' => []]);
        }
        $q = mb_substr($q, 0, 100);

        return response()->json([
            'entreprises' => Organisation::query()->search($q)->orderBy('name')->limit(10)->get(['id', 'name'])
                ->map(fn (Organisation $o) => ['id' => $o->id, 'label' => $o->name])->all(),
            'personnes' => Person::query()->search($q)->orderBy('last_name')->limit(10)->get(['id', 'first_name', 'last_name'])
                ->map(fn (Person $p) => ['id' => $p->id, 'first_name' => $p->first_name, 'last_name' => $p->last_name, 'birth_date' => null, 'organisation_label' => null])->all(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function offers(): array
    {
        return PartnerOffer::query()->with(['partner:id,name', 'unit:id,label', 'das:id,label'])->withCount('sales')
            ->orderByRaw('archived_at is not null')->orderBy('label')->get()
            ->map(fn (PartnerOffer $o) => [
                'id' => $o->id, 'organisation_id' => $o->organisation_id, 'partner' => $o->partner?->name,
                'direction' => $o->direction, 'invoiced_by' => $o->invoiced_by, 'label' => $o->label, 'training_id' => $o->training_id,
                'das_id' => $o->das_id, 'das' => $o->das?->label, 'unit_id' => $o->unit_id, 'unit' => $o->unit?->label,
                'unit_price_cents' => $o->unit_price_cents, 'share_mode' => $o->share_mode,
                'share_amount_cents' => $o->share_amount_cents, 'share_rate_bp' => $o->share_rate_bp,
                'notes' => $o->notes, 'archived' => $o->archived_at !== null, 'sales_count' => (int) $o->sales_count,
            ])->all();
    }
}
