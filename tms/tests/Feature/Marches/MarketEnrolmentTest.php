<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Links\SessionLinks;
use App\Modules\Marches\Permissions as MarchesPermissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\IndividualDossiers;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';

/*
 * Inscrire un stagiaire dans un marché public en un geste (spec
 * 2026-12-13-inscription-marche-un-geste): the block always tells how many
 * trainees the market funds, and « Inscrire des particuliers » on a session
 * filed under a lot proposes the buyer, agreed, at the price of the lot,
 * and links the fundings to the lot in its transaction.
 */

beforeEach(function () {
    mkSetUp();
    Company::query()->where('is_default', true)->exists() || Company::factory()->default()->create();
    $this->actingAs(admin(twoFactor: true));
});

/** @return array{0: PublicCommitment, 1: CommitmentLot, 2: TrainingSession} a lot priced $price per $unit, a 35 h session filed under it */
function meSeed(string $unit = 'Heure stagiaire', ?string $price = '15.00', string $reference = '2026-FOR-012', ?string $buyer = null): array
{
    $c = mkCommitment(['reference' => $reference, ...($buyer === null ? [] : ['buyer_organisation_id' => $buyer])]);
    $lot = mkLot($c, 20);
    $lot->forceFill(['unit_price' => $price, 'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, $unit)->id])->save();
    $session = plSession('2027-02-01', '2027-03-31', ['planned_hours' => '35']);
    app(SessionLinks::class)->attach($lot, $session->id, admin());

    return [$c->fresh(), $lot->fresh(), $session];
}

/** @return array<string, mixed> */
function mePayload(array $trainees, ?array $funding): array
{
    return [
        'company_id' => Company::query()->where('is_default', true)->value('id'),
        'unit_price' => '525,00', 'entered_on' => null, 'funding' => $funding, 'trainees' => $trainees,
    ];
}

function meFunding(string $funderId, ?string $proposal = 'marches'): array
{
    return ['funder_organisation_id' => $funderId, 'funding_type_id' => crmItem(ReferenceList::FundingType, 'France Travail')->id, 'status' => 'agreed', 'proposal' => $proposal];
}

it('always tells on the session block how many trainees the market funds', function () {
    [$c, $lot, $session] = meSeed();
    $state = fn () => SessionCommitmentBlock::for($session->id, admin())['props']['linked']['funding_state'];
    expect($state())->toBe(['held' => 0, 'funded' => 0]);

    $dossier = l2Dossier();
    l2Enrol($dossier, $session, cnPerson('Léa'));
    l2Enrol($dossier, $session, cnPerson('Tom'));
    expect($state())->toBe(['held' => 2, 'funded' => 0]);

    $this->post("/marches/{$c->id}/lots/{$lot->id}/sessions/{$session->id}/fund", ['funding_type_id' => crmItem(ReferenceList::FundingType, 'Région')->id])
        ->assertSessionHasNoErrors();
    $block = SessionCommitmentBlock::for($session->id, admin())['props']['linked'];
    expect($block['funding_state'])->toBe(['held' => 2, 'funded' => 2])
        ->and($block['funding_plan']['trainees'])->toBe(0)
        ->and(PlaceCounts::unfundedInSessions([$lot->id]))->toBe([]);
});

it('proposes the buyer, agreed, at the price of the lot in « Inscrire des particuliers »', function () {
    [$c, , $session] = meSeed();

    $options = app(IndividualDossiers::class)->options($session, admin());
    expect($options['proposal'])->toMatchArray(['name' => 'marches', 'funder_organisation_id' => $c->buyer_organisation_id, 'unit_price' => '525,00'])
        ->and($options['proposal']['label'])->toContain($c->title)
        ->and(collect($options['funders'])->pluck('value'))->toContain($c->buyer_organisation_id);

    $this->get(route('sessions.show', $session))->assertInertia(fn ($page) => $page
        ->where('individuals.proposal.funder_organisation_id', $c->buyer_organisation_id)
        ->where('individuals.proposal.status', 'agreed'));

    // A place lot: its price; a flat lot: typed.
    [, , $place] = meSeed('Place', '1200.00', 'P-1');
    expect(app(IndividualDossiers::class)->options($place, admin())['proposal']['unit_price'])->toBe('1 200,00');
    [, , $flat] = meSeed('Forfait', null, 'F-1');
    expect(app(IndividualDossiers::class)->options($flat, admin())['proposal']['unit_price'])->toBeNull();
});

it('proposes the funding type of the buyer and enrols with the defaults of the dialog', function () {
    [$c, $lot, $session] = meSeed();

    // No funding of the buyer yet: the type its name tells (« Région Grand Est »).
    $proposal = app(IndividualDossiers::class)->options($session, admin())['proposal'];
    expect($proposal['funding_type_id'])->toBe(crmItem(ReferenceList::FundingType, 'Région')->id);

    $result = app(IndividualDossiers::class)->create(admin(), $session, mePayload([['person_id' => cnPerson('Léa')->id]], [
        'funder_organisation_id' => $proposal['funder_organisation_id'], 'funding_type_id' => $proposal['funding_type_id'],
        'status' => $proposal['status'], 'proposal' => $proposal['name'],
    ]));
    expect($result['dossiers'])->toBe(1)
        ->and(Funding::query()->sole()->funding_type_id)->toBe(crmItem(ReferenceList::FundingType, 'Région')->id)
        ->and(CommitmentFundingLink::query()->where('lot_id', $lot->id)->count())->toBe(1);

    // The type already used for the buyer wins over its name.
    Funding::query()->update(['funding_type_id' => crmItem(ReferenceList::FundingType, 'France Travail')->id]);
    expect(app(IndividualDossiers::class)->options($session, admin())['proposal']['funding_type_id'])
        ->toBe(crmItem(ReferenceList::FundingType, 'France Travail')->id);

    // A buyer whose name tells nothing and never funded: no type, chosen in the dialog.
    [, , $other] = meSeed(reference: 'X-1', buyer: mkBuyer('Conseil départemental'));
    expect(app(IndividualDossiers::class)->options($other, admin())['proposal']['funding_type_id'])->toBeNull();
});

it('links the fundings of the particuliers to the lot in the same transaction', function () {
    [$c, $lot, $session] = meSeed();

    $result = app(IndividualDossiers::class)->create(admin(), $session, mePayload([
        ['person_id' => cnPerson('Léa')->id], ['person_id' => cnPerson('Tom')->id],
    ], meFunding($c->buyer_organisation_id)));

    expect($result['dossiers'])->toBe(2);
    $fundings = Funding::query()->get();
    expect($fundings)->toHaveCount(2)
        ->and($fundings->pluck('amount')->unique()->all())->toBe(['525.00'])
        ->and($fundings->pluck('status')->map->value->unique()->all())->toBe(['agreed'])
        ->and(CommitmentFundingLink::query()->where('lot_id', $lot->id)->count())->toBe(2)
        ->and(PlaceCounts::forLots([$lot->id])[$lot->id]['entered'])->toBe(2)
        ->and(SessionCommitmentBlock::for($session->id, admin())['props']['linked']['funding_state'])->toBe(['held' => 2, 'funded' => 2]);
});

it('keeps the market apart when unchecked or for another funder, and refuses a stale proposal', function () {
    [$c, , $session] = meSeed();
    $other = mkBuyer('OPCO Mobilités');

    // Unchecked: a funding of the buyer, not linked.
    app(IndividualDossiers::class)->create(admin(), $session, mePayload([['person_id' => cnPerson('Léa')->id]], meFunding($c->buyer_organisation_id, null)));
    expect(Funding::query()->count())->toBe(1)->and(CommitmentFundingLink::query()->count())->toBe(0);

    // The proposal with another funder: refused, nothing written.
    try {
        app(IndividualDossiers::class)->create(admin(), $session, mePayload([['person_id' => cnPerson('Tom')->id]], meFunding($other)));
        $errors = [];
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
    expect($errors)->toHaveKey('funding.proposal')->and(Dossier::query()->count())->toBe(1);

    // A user who cannot manage the commitment: no proposal, and none taken.
    $user = l2User([SessionsPermissions::SESSIONS_UPDATE => null, SessionsPermissions::SESSIONS_VIEW => null,
        SessionsPermissions::DOSSIERS_UPDATE => null, SessionsPermissions::DOSSIERS_VIEW => null, MarchesPermissions::VIEW => null]);
    expect(app(IndividualDossiers::class)->options($session, $user)['proposal'])->toBeNull();
    expect(fn () => app(IndividualDossiers::class)->create($user, $session, mePayload([['person_id' => cnPerson('Zoé')->id]], meFunding($c->buyer_organisation_id))))
        ->toThrow(ValidationException::class);
    expect(Dossier::query()->count())->toBe(1);
});

it('proposes nothing on a session filed under no lot', function () {
    $session = plSession('2027-02-01', '2027-03-31', ['planned_hours' => '35']);

    expect(app(IndividualDossiers::class)->options($session, admin())['proposal'])->toBeNull();
});
