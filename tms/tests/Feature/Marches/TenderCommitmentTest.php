<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Marches\Commitments\CommitmentMember;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Tenders\Tender;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/tenders.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Paris'));
    $this->user = admin(twoFactor: true);
    $this->actingAs($this->user);
});

/** A won appel d'offres: lots 1 and 3 won, lot 2 lost; CAP lead, GRETA co-contractor (30 %). */
function tcWon(): Tender
{
    $tender = tdCreate();
    test()->put("/marches/tenders/{$tender->id}", ['own_role_id' => crmItem(ReferenceList::TenderRole, 'Mandataire')->id])->assertSessionHasNoErrors();
    test()->post("/marches/tenders/{$tender->id}/members", [
        'organisation_id' => Organisation::query()->create(['name' => 'GRETA'])->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'share' => '30',
    ])->assertSessionHasNoErrors();
    tdLot($tender, '2', '500.00', 'Perdu');
    tdLot($tender, '3', '2000.00', 'Gagné');
    tdLot($tender, '1', '1000.00', 'Gagné');

    return $tender->fresh();
}

/** @param array<string, mixed> $overrides */
function tcPayload(Tender $tender, array $overrides = []): array
{
    return [...mkData(['reference' => '2027-RGE-04', 'title' => 'Formations HACCP 2027', 'max_amount' => '3000,00']),
        'tender_id' => $tender->id,
        'own_role_id' => crmItem(ReferenceList::TenderRole, 'Mandataire')->id,
        'members' => [['organisation_id' => Organisation::query()->where('name', 'GRETA')->value('id'), 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'share' => '30']],
        ...$overrides];
}

it('prefills the commitment form from a won appel d\'offres', function () {
    $tender = tcWon();
    $greta = Organisation::query()->where('name', 'GRETA')->value('id');

    $this->get("/marches/create?tender={$tender->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('marches/form')
        ->where('commitment', null)
        ->where('prefill.tender_id', $tender->id)
        ->where('prefill.buyer_organisation_id', mkBuyer())
        ->where('prefill.reference', '2027-RGE-04')
        ->where('prefill.title', 'Formations HACCP 2027')
        ->where('prefill.das_id', crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id)
        ->where('prefill.responsible_user_id', $this->user->id)
        ->where('prefill.max_amount_input', '3000,00')
        ->where('prefill.own_role_id', crmItem(ReferenceList::TenderRole, 'Mandataire')->id)
        ->where('prefill.members', [['organisation_id' => $greta, 'label' => 'GRETA', 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'share' => '30.00']])
        ->where('prefill.lots', [['number' => '1', 'title' => 'Lot 1'], ['number' => '3', 'title' => 'Lot 3']])
        ->has('options.roles', 4));
});

it('creates one commitment from the won lots of the appel d\'offres, never two', function () {
    $tender = tcWon();

    // The first lot asked by the form gives way to the won lots.
    $this->post('/marches', tcPayload($tender, ['first_lot_number' => '9', 'first_lot_title' => 'Restauration']))->assertSessionHasNoErrors();
    $this->post('/marches', tcPayload($tender))->assertSessionHasErrors(['tender_id' => 'Cet appel d\'offres a déjà son engagement.']);

    $commitment = PublicCommitment::query()->sole();
    expect($tender->fresh()->commitment_id)->toBe($commitment->id)
        ->and($commitment->own_role_id)->toBe(crmItem(ReferenceList::TenderRole, 'Mandataire')->id)
        ->and($commitment->lots()->orderBy('position')->get(['number', 'title'])->toArray())->toBe([['number' => '1', 'title' => 'Lot 1'], ['number' => '3', 'title' => 'Lot 3']])
        ->and(CommitmentMember::query()->where('commitment_id', $commitment->id)->get(['share'])->pluck('share')->all())->toBe(['30.00']);
});

it('refuses the commitment of an appel d\'offres not won', function () {
    $tender = tdCreate();
    tdLot($tender, '1', '1000.00');

    $this->get("/marches/create?tender={$tender->id}")->assertStatus(422);
    $this->post('/marches', tcPayload($tender, ['members' => []]))->assertSessionHasErrors(['tender_id' => 'Cet appel d\'offres n\'est pas gagné.']);
    expect(PublicCommitment::query()->count())->toBe(0);
});

it('lets the groupement change on the commitment, with or without an appel d\'offres', function () {
    $alone = mkCommitment();
    $afpa = Organisation::query()->create(['name' => 'AFPA'])->id;
    $member = crmItem(ReferenceList::TenderRole, 'Co-traitant')->id;

    $this->put("/marches/{$alone->id}", [...mkData(), 'own_role_id' => crmItem(ReferenceList::TenderRole, 'Mandataire')->id,
        'members' => [['organisation_id' => $afpa, 'role_id' => $member, 'share' => '45,5']]])->assertSessionHasNoErrors();
    expect(CommitmentMember::query()->where('commitment_id', $alone->id)->sole()->share)->toBe('45.50');

    $this->put("/marches/{$alone->id}", [...mkData(), 'members' => [
        ['organisation_id' => $afpa, 'role_id' => $member, 'share' => '20'], ['organisation_id' => $afpa, 'role_id' => $member, 'share' => '10'],
    ]])->assertSessionHasErrors(['members' => 'Un membre figure deux fois dans le groupement.']);
    $this->put("/marches/{$alone->id}", [...mkData(), 'members' => [['organisation_id' => $afpa, 'role_id' => $member, 'share' => '120']]])
        ->assertSessionHasErrors(['members.0.share' => 'La part est comprise entre 0 et 100 %.']);

    $this->put("/marches/{$alone->id}", [...mkData(), 'members' => []])->assertSessionHasNoErrors();
    expect(CommitmentMember::query()->count())->toBe(0)
        ->and($alone->fresh()->own_role_id)->toBeNull();

    $this->get("/marches/{$alone->id}/edit")->assertInertia(fn (Assert $page) => $page->where('commitment.members', [])->where('commitment.own_role_id', null));
});

it('shows the groupement and the appel d\'offres on the commitment page', function () {
    $tender = tcWon();
    $this->post('/marches', tcPayload($tender))->assertSessionHasNoErrors();
    $commitment = PublicCommitment::query()->sole();

    $this->get("/marches/{$commitment->id}")->assertInertia(fn (Assert $page) => $page
        ->where('commitment.own_role', 'Mandataire')
        ->where('commitment.members', [['label' => 'GRETA', 'role' => 'Co-traitant', 'share' => '30.00']])
        ->where('commitment.tender', ['opportunity_id' => $tender->opportunity_id, 'reference' => '2027-RGE-04']));
});

it('finds the entreprises a groupement may name, for whoever writes commitments or opportunities', function () {
    Organisation::query()->create(['name' => 'GRETA Lorraine']);

    $this->getJson('/marches/organisations/search?q=greta')->assertOk()->assertJsonPath('entreprises.0.label', 'GRETA Lorraine');
    $this->actingAs(userWithPermissions(['crm.fiches.view']))->getJson('/marches/organisations/search?q=greta')->assertForbidden();
});
