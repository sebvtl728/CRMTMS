<?php

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Marches\Blocks\SessionCommitmentBlock;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\SessionLinks;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
});

function rcObjective(int $i = 0): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::RegionGeneralObjective)->orderBy('position')->skip($i)->firstOrFail();
}

function rcLotData(array $overrides = []): array
{
    return ['number' => '2', 'title' => 'Lot 2', 'places' => 5, 'unit_price' => null, 'pricing_unit_id' => null, 'hours' => null, 'training_ids' => [], ...$overrides];
}

it('keeps the Région export flag unless the form sends it', function () {
    $c = mkCommitment();
    expect($c->refresh()->region_export)->toBeFalse();

    app(CommitmentWriter::class)->update($c, mkData(['region_export' => true]), admin());
    expect($c->refresh()->region_export)->toBeTrue();

    app(CommitmentWriter::class)->update($c, mkData(), admin());
    expect($c->refresh()->region_export)->toBeTrue();
});

it('gives a new lot the Région defaults and keeps them', function () {
    $c = mkCommitment();
    $lot = app(CommitmentWriter::class)->saveLot($c, rcLotData(), admin())->refresh();
    expect($lot->region_agora)->toBeTrue()
        ->and($lot->region_remuneration_open)->toBeFalse()
        ->and($lot->region_contract_number)->toBeNull();

    $objective = rcObjective();
    app(CommitmentWriter::class)->saveLot($c, rcLotData(['id' => $lot->id, 'region_agora' => false, 'region_contract_number' => 'CV-2027-9',
        'region_general_objective_id' => $objective->id, 'region_remuneration_open' => true]), admin());
    app(CommitmentWriter::class)->saveLot($c, rcLotData(['id' => $lot->id, 'title' => 'Lot 2 bis']), admin());

    expect($lot->refresh()->only(['region_agora', 'region_contract_number', 'region_general_objective_id', 'region_remuneration_open']))
        ->toBe(['region_agora' => false, 'region_contract_number' => 'CV-2027-9', 'region_general_objective_id' => $objective->id, 'region_remuneration_open' => true]);
});

it('refuses a general objective of another list, and keeps a used one', function () {
    $c = mkCommitment();

    try {
        app(CommitmentWriter::class)->saveLot($c, rcLotData(['region_general_objective_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id]), admin());
        $this->fail('ValidationException attendue');
    } catch (ValidationException $e) {
        expect($e->errors()['region_general_objective_id'][0])->toBe('Valeur inconnue.');
    }

    $objective = rcObjective();
    app(CommitmentWriter::class)->saveLot($c, rcLotData(['region_general_objective_id' => $objective->id]), admin());
    $this->actingAs(admin(twoFactor: true))->deleteJson("/admin/references/region_general_objective/{$objective->id}")->assertUnprocessable()->assertJsonValidationErrors('item');
});

it('sets the Région action number of a filed session', function () {
    $c = mkCommitment();
    $session = l2Session();
    app(SessionLinks::class)->attach(mkLot($c), $session->id, admin());

    $this->actingAs(admin(twoFactor: true))->put("/marches/{$c->id}/sessions/{$session->id}/region-action", ['region_action_number' => ' AC-2026-114 '])
        ->assertRedirect();
    expect(CommitmentSessionLink::query()->where('training_session_id', $session->id)->value('region_action_number'))->toBe('AC-2026-114');

    $this->put("/marches/{$c->id}/sessions/{$session->id}/region-action", ['region_action_number' => ''])->assertRedirect();
    expect(CommitmentSessionLink::query()->where('training_session_id', $session->id)->value('region_action_number'))->toBeNull();

    $this->put("/marches/{$c->id}/sessions/{$session->id}/region-action", ['region_action_number' => str_repeat('9', 51)])->assertSessionHasErrors('region_action_number');

    $other = mkCommitment(['reference' => 'AUTRE-1']);
    $this->put("/marches/{$other->id}/sessions/{$session->id}/region-action", ['region_action_number' => 'X'])->assertNotFound();

    $this->actingAs(assistant(twoFactor: true))->put("/marches/{$c->id}/sessions/{$session->id}/region-action", ['region_action_number' => 'X'])->assertForbidden();
});

it('shows the Région fields on the commitment page and the session block', function () {
    $c = mkCommitment(['region_export' => true]);
    $session = l2Session();
    app(SessionLinks::class)->attach(mkLot($c), $session->id, admin());
    app(SessionLinks::class)->setRegionActionNumber($c, $session->id, 'AC-1', admin());

    $this->actingAs(admin(twoFactor: true))->get("/marches/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('commitment.region_export', true)
        ->where('lots.0.region_agora', true)
        ->where('lots.0.region_contract_number', null)
        ->where('lots.0.region_general_objective_id', null)
        ->where('lots.0.region_remuneration_open', false));

    $block = SessionCommitmentBlock::for($session->id, admin());
    expect($block['props']['linked']['region_action_number'])->toBe('AC-1')
        ->and($block['props']['linked']['region_export'])->toBeTrue();
});
