<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Tenders\Tender;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/tenders.php';

/*
 * Findings of the final review of M3 (2026-12-11).
 */

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Paris'));
    $this->user = admin(twoFactor: true);
    $this->actingAs($this->user);
});

/** @return array<string, mixed> */
function rfPayload(array $overrides = []): array
{
    return ['title' => 'Formations HACCP 2027', 'buyer_organisation_id' => mkBuyer(), 'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id, ...$overrides];
}

it('asks for the DAS of a new appel d\'offres instead of failing', function () {
    $this->post('/marches/tenders', rfPayload(['das_id' => '']))->assertSessionHasErrors(['das_id' => 'Choisissez le DAS.']);

    expect(Tender::query()->count())->toBe(0);
});

it('keeps the creation rules of the opportunities: followed DAS, active responsible', function () {
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
    $other = crmItem(ReferenceList::Das, 'Métiers supports');
    $user = l2User(['crm.opportunities.view' => AccessScope::Das, 'crm.opportunities.update' => AccessScope::Das, 'crm.fiches.view' => null]);
    followDas($user, $das);
    $this->actingAs($user);

    $this->post('/marches/tenders', rfPayload(['das_id' => $other->id]))->assertSessionHasErrors(['das_id' => 'Vous ne suivez pas ce DAS.']);

    $gone = userWithPermissions(['crm.opportunities.view']);
    $gone->forceFill(['deactivated_at' => now()])->save();
    $this->post('/marches/tenders', rfPayload(['responsible_user_id' => $gone->id]))->assertSessionHasErrors('responsible_user_id');

    $this->post('/marches/tenders', rfPayload())->assertSessionHasNoErrors();
    expect(Tender::query()->count())->toBe(1);
});

it('frees the appel d\'offres of a deleted engagement so it can get a new one', function () {
    $tender = tdCreate();
    tdLot($tender, '1', '1000.00', 'Gagné');
    $this->post('/marches', [...mkData(), 'tender_id' => $tender->id])->assertSessionHasNoErrors();
    $commitment = PublicCommitment::query()->sole();

    $this->delete("/marches/{$commitment->id}")->assertSessionHasNoErrors();

    expect($tender->fresh()->commitment_id)->toBeNull();
    $this->get("/marches/create?tender={$tender->id}")->assertOk();
});

it('refuses to turn an appel d\'offres into one again, with a message', function () {
    $tender = tdCreate();

    $this->post("/marches/opportunities/{$tender->opportunity_id}/tender")
        ->assertSessionHasErrors(['opportunity' => 'Cette opportunité est déjà un appel d\'offres.']);
    expect(Tender::query()->count())->toBe(1);
});

it('gives the quick report the stages of each opportunity\'s own kind', function () {
    $tender = tdCreate();
    Activity::query()->create([
        'type_id' => crmItem(ReferenceList::ActionType, 'Rendez-vous physique')->id,
        'subject' => 'RDV Région',
        'due_at' => CarbonImmutable::parse('2027-01-04 14:00', 'Europe/Paris'),
        'organisation_id' => mkBuyer(),
        'opportunity_id' => $tender->opportunity_id,
        'responsible_user_id' => $this->user->id,
    ]);

    $this->get('/crm/report')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('meetings.0.opportunities.0.kind', 'tender')
        ->has('stages_by_kind.tender', 7)
        ->where('stages_by_kind.tender.0.label', 'Veille')
        ->has('stages_by_kind.standard'));
});
