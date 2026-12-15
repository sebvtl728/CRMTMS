<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Links\LotFundingProposal;
use App\Modules\Marches\Links\SessionFunding;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Permissions as MarchesPermissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Sessions\Dossiers\DossierLine;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->actingAs(admin(twoFactor: true));
});

/** A commitment whose lot costs $price per $unit, a 35 h session filed under it. */
function sfSeed(string $unit = 'Heure stagiaire', ?string $price = '15,00'): array
{
    $c = mkCommitment();
    $lot = mkLot($c, 20);
    $lot->forceFill(['unit_price' => $price === null ? null : str_replace(',', '.', $price), 'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, $unit)->id])->save();
    $session = plSession('2027-02-01', '2027-03-31', ['planned_hours' => '35']);
    app(SessionLinks::class)->attach($lot, $session->id, admin());

    return [$c->fresh(), $lot->fresh(), $session];
}

function sfFund(PublicCommitment $c, CommitmentLot $lot, TrainingSession $session, array $data = [])
{
    return test()->post("/marches/{$c->id}/lots/{$lot->id}/sessions/{$session->id}/fund", [
        'funding_type_id' => crmItem(ReferenceList::FundingType, 'Région')->id, 'agreement_number' => 'CONV-9', ...$data,
    ]);
}

it('funds every unfunded trainee of the session by the buyer and links the fundings to the lot, priced from the lot', function () {
    [$c, $lot, $session] = sfSeed();
    $dossier = l2Dossier();
    $lea = l2Enrol($dossier, $session, cnPerson('Léa'));
    $tom = l2Enrol($dossier, $session, cnPerson('Tom'), ['planned_hours' => '30']);
    l2Enrol($dossier, $session, cnPerson('Zoé'))->forceFill(['status' => 'waitlisted', 'waitlist_position' => 1])->save();

    sfFund($c, $lot, $session)->assertSessionHasNoErrors()->assertRedirect();

    $fundings = Funding::query()->where('dossier_id', $dossier->id)->get()->keyBy('enrolment_id');
    expect($fundings)->toHaveCount(2)
        ->and($fundings[$lea->id]->funder_organisation_id)->toBe($c->buyer_organisation_id)
        ->and($fundings[$lea->id]->status->value)->toBe('agreed')
        ->and($fundings[$lea->id]->agreement_number)->toBe('CONV-9')
        ->and($fundings[$lea->id]->amount)->toBe('525.00')   // 35 h × 15 €
        ->and($fundings[$tom->id]->amount)->toBe('450.00')   // 30 h × 15 €
        ->and(CommitmentFundingLink::query()->where('lot_id', $lot->id)->count())->toBe(2)
        ->and(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(2);

    // Twice: nothing more to fund.
    sfFund($c, $lot, $session)->assertSessionHasErrors('session_id');
    expect(Funding::query()->count())->toBe(2);
});

it('skips the trainees a funding of the buyer already covers, and prices a place lot per trainee', function () {
    [$c, $lot, $session] = sfSeed('Place', '1200,00');
    $covered = l2Dossier();
    l2Enrol($covered, $session, cnPerson('Léa'));
    l2Funding($covered, ['funder_organisation_id' => $c->buyer_organisation_id]);
    $other = l2Dossier();
    $tom = l2Enrol($other, $session, cnPerson('Tom'));

    sfFund($c, $lot, $session)->assertSessionHasNoErrors();

    expect(Funding::query()->where('dossier_id', $covered->id)->count())->toBe(1)
        ->and(Funding::query()->where('enrolment_id', $tom->id)->value('amount'))->toBe('1200.00');
});

it('asks the amount of a flat lot and funds a group line once', function () {
    [$c, $lot, $session] = sfSeed('Forfait', null);
    $dossier = l2Dossier();
    $dossier->lines()->firstOrFail()->forceFill(['pricing_mode' => DossierLine::GROUP])->save();
    l2Enrol($dossier, $session, cnPerson('Léa'));
    l2Enrol($dossier, $session, cnPerson('Tom'));

    sfFund($c, $lot, $session)->assertSessionHasErrors('amount');
    sfFund($c, $lot, $session, ['amount' => '2 000,00'])->assertSessionHasNoErrors();

    $funding = Funding::query()->where('dossier_id', $dossier->id)->sole();
    expect($funding->dossier_line_id)->toBe($dossier->lines()->value('id'))
        ->and($funding->enrolment_id)->toBeNull()
        ->and($funding->amount)->toBe('2000.00')
        ->and(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(2);
});

it('previews the trainees and the amount on the session block, leaving out the dossiers out of reach', function () {
    [$c, $lot, $session] = sfSeed();
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, cnPerson('Léa'));
    l2Enrol($dossier, $session, cnPerson('Tom'));

    $block = SessionCommitmentBlock::for($session->id, admin());
    expect($block['props']['linked']['funding_plan'])->toMatchArray(['trainees' => 2, 'amount' => '1 050,00 €', 'needs_amount' => false, 'out_of_reach' => 0])
        ->and($block['props']['linked']['funding_plan']['types'])->not->toBeEmpty()
        ->and($block['props']['linked']['funding_plan']['funding_type_id'])->toBe(crmItem(ReferenceList::FundingType, 'Région')->id);

    // A user who updates only his own dossiers sees them out of reach, and they are not funded.
    $own = l2User([MarchesPermissions::VIEW => null, MarchesPermissions::MANAGE => null, SessionsPermissions::SESSIONS_VIEW => null,
        SessionsPermissions::DOSSIERS_VIEW => null, SessionsPermissions::DOSSIERS_UPDATE => AccessScope::Own]);
    $plan = SessionCommitmentBlock::for($session->id, $own)['props']['linked']['funding_plan'];
    expect($plan['trainees'])->toBe(0)->and($plan['out_of_reach'])->toBe(2);
    $this->actingAs($own);
    sfFund($c, $lot, $session)->assertSessionHasErrors('session_id');
    expect(Funding::query()->count())->toBe(0);
});

it('refuses a user who cannot manage the commitment, and funds nothing on a failure', function () {
    [$c, $lot, $session] = sfSeed();
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, cnPerson('Léa'));

    $this->actingAs(l2User([MarchesPermissions::VIEW => null, SessionsPermissions::DOSSIERS_UPDATE => null]));
    sfFund($c, $lot, $session)->assertForbidden();
    $this->actingAs(l2User([MarchesPermissions::VIEW => null, MarchesPermissions::MANAGE => AccessScope::Own, SessionsPermissions::DOSSIERS_UPDATE => null]));
    sfFund($c, $lot, $session)->assertForbidden();

    $this->actingAs(admin(twoFactor: true));
    sfFund($c, $lot, $session, ['funding_type_id' => '00000000-0000-7000-8000-000000000000'])->assertSessionHasErrors('funding_type_id');
    expect(Funding::query()->count())->toBe(0)->and(CommitmentFundingLink::query()->count())->toBe(0);
});

it('refuses a session that is not filed under the lot', function () {
    [$c, $lot] = sfSeed();
    $other = plSession('2027-02-01', '2027-03-31');
    l2Enrol(l2Dossier(), $other, cnPerson('Léa'));

    sfFund($c, $lot, $other)->assertNotFound();
});

it('shows the planned hours and amount of a lot beside the realised ones', function () {
    [$c, $lot, $session] = sfSeed();
    $dossier = l2Dossier();
    l2Enrol($dossier, $session, cnPerson('Léa'));
    l2Enrol($dossier, $session, cnPerson('Tom'), ['planned_hours' => '30']);
    sfFund($c, $lot, $session)->assertSessionHasNoErrors();

    $lots = Consumption::forCommitments([$c->id])[$c->id]['lots'];
    expect($lots[$lot->id]['planned'])->toBe(['places' => 2, 'minutes' => 65 * 60, 'amount_cents' => 97500])
        ->and($lots[$lot->id]['total']['minutes'])->toBe(0);

    $this->get("/marches/{$c->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('lots.0.consumption.planned_label.hours', '65 h')
        ->where('lots.0.consumption.planned_label.amount', '975,00 €'));

    // A fixed number of queries whatever the number of trainees.
    $count = function () use ($c): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Consumption::forCommitments([$c->id]);

        return count(DB::getQueryLog());
    };
    $before = $count();
    $more = l2Dossier();
    foreach (['Ana', 'Bob', 'Eva'] as $name) {
        l2Enrol($more, $session, cnPerson($name));
    }
    sfFund($c, $lot, $session)->assertSessionHasNoErrors();
    expect($count())->toBe($before);
});

it('names the first lot at the creation of a commitment', function () {
    $c = mkCommitment(['reference' => 'A-1', 'first_lot_number' => ' 9 ', 'first_lot_title' => 'Restauration']);
    expect($c->lots()->get(['number', 'title', 'position'])->toArray())->toBe([['number' => '9', 'title' => 'Restauration', 'position' => 1]]);

    // Defaults: « 1 » / « Lot unique ».
    expect(mkCommitment(['reference' => 'A-2'])->lots()->get(['number', 'title'])->toArray())->toBe([['number' => '1', 'title' => 'Lot unique']]);

    $this->post('/marches', [...mkData(['reference' => 'A-3']), 'first_lot_number' => '', 'first_lot_title' => str_repeat('x', 201)])
        ->assertSessionHasErrors(['first_lot_number', 'first_lot_title']);
});

it('saves the places, price, hours and pricing unit of the first lot', function () {
    $hour = crmItem(ReferenceList::PricingUnit, 'Heure stagiaire')->id;
    $c = mkCommitment(['reference' => 'B-1', 'first_lot_places' => '20', 'first_lot_unit_price' => '15,50',
        'first_lot_hours' => '6 400', 'first_lot_pricing_unit_id' => $hour]);
    $lot = $c->lots()->sole();
    expect($lot->places)->toBe(20)
        ->and($lot->unitPriceCents())->toBe(1550)
        ->and((string) $lot->hours)->toBe('6400.00')
        ->and($lot->pricing_unit_id)->toBe($hour);

    // All optional.
    expect(mkCommitment(['reference' => 'B-2'])->lots()->sole()->only(['places', 'unit_price', 'hours', 'pricing_unit_id']))
        ->toBe(['places' => null, 'unit_price' => null, 'hours' => null, 'pricing_unit_id' => null]);

    $this->post('/marches', [...mkData(['reference' => 'B-3']), 'first_lot_places' => '-1', 'first_lot_unit_price' => 'abc', 'first_lot_hours' => 'x', 'first_lot_pricing_unit_id' => 'nope'])
        ->assertSessionHasErrors(['first_lot_places', 'first_lot_unit_price', 'first_lot_hours', 'first_lot_pricing_unit_id']);
});

it('proposes no funding for a session lot', function () {
    [, $lot, $session] = sfSeed('Session (forfait)', '16000,00');
    l2Enrol(l2Dossier(), $session, cnPerson('Léa'));

    expect(SessionFunding::plan($lot, $session->id, admin()))
        ->toMatchArray(['targets' => [], 'trainees' => 0, 'amount_cents' => 0, 'needs_amount' => false, 'out_of_reach' => 0])
        ->and(LotFundingProposal::propose($session->id, 2100, admin()))->toBeNull();
});
