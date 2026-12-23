<?php

use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Partners\PartnerSale;
use App\Modules\Crm\Partners\PartnerVisibility;
use App\Modules\Crm\Permissions;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

/** @return array{0: list<string>, 1: ReferenceItem, 2: ReferenceItem, 3: User} [ids mine/other/other DAS, DAS A, DAS B, me] */
function pvSales(User $me): array
{
    [$a, $b] = ReferenceItem::query()->where('list', ReferenceList::Das)->orderBy('position')->take(2)->get()->all();
    $other = chargeRelations();
    $offer = partnerOffer();
    $mine = partnerSale($offer, ['responsible_user_id' => $me->id, 'das_id' => $a->id]);
    $theirs = partnerSale($offer, ['responsible_user_id' => $other->id, 'das_id' => $a->id]);
    $elsewhere = partnerSale($offer, ['responsible_user_id' => $other->id, 'das_id' => $b->id]);

    return [[$mine->id, $theirs->id, $elsewhere->id], $a, $b, $me];
}

it('shows a chargé de relations his own sales only', function () {
    $me = chargeRelations();
    [$ids] = pvSales($me);
    expect(PartnerVisibility::sales(PartnerSale::query(), $me)->pluck('id')->all())->toBe([$ids[0]])
        ->and(PartnerVisibility::allows(PartnerSale::find($ids[1]), $me, Permissions::PARTNERS_MANAGE))->toBeFalse();
});

it('shows a responsable DAS the sales of his DAS', function () {
    $me = userWithRole(Role::ResponsableDas);
    [$ids, $a] = pvSales($me);
    followDas($me, $a);
    Scopes::forget();
    expect(PartnerVisibility::sales(PartnerSale::query(), $me)->pluck('id')->all())->toEqualCanonicalizing([$ids[0], $ids[1]]);
});

it('shows the direction every sale and nothing to a user without the right', function () {
    $me = direction();
    pvSales($me);
    expect(PartnerVisibility::sales(PartnerSale::query(), $me)->count())->toBe(3)
        ->and(PartnerVisibility::sales(PartnerSale::query(), userWithPermissions([Permissions::FICHES_VIEW]))->count())->toBe(0)
        ->and(PartnerVisibility::managesOffers($me))->toBeTrue()
        ->and(PartnerVisibility::managesOffers(chargeRelations()))->toBeFalse();
});

it('lists the partner rights in « Rôles et droits »', function () {
    expect(Permissions::GROUPS['Partenaires'])->toBe([Permissions::PARTNERS_VIEW, Permissions::PARTNERS_MANAGE, Permissions::PARTNERS_DELETE])
        ->and(Permissions::scoped())->toContain(Permissions::PARTNERS_VIEW, Permissions::PARTNERS_MANAGE)
        ->and(Permissions::requires()[Permissions::PARTNERS_MANAGE])->toBe(Permissions::PARTNERS_VIEW);
});
