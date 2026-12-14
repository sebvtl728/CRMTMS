<?php

use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Marches\Region\PrescriberCodes;
use App\Modules\Marches\Region\RegionEnrolments;
use App\Modules\Marches\Region\RegionEntryForms;
use App\Modules\Marches\Region\RegionLines;
use App\Modules\Sessions\Public\Prescriptions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/region.php';

beforeEach(fn () => rgSetUp());
afterEach(fn () => rgTearDown());

/** One trainee of a Région lot (not AGORA), filed under an action, her form complete. */
function rlLine(array $person = [], array $lot = []): array
{
    [$c, $l, $session, [$e]] = rgFunded([rgTrainee('Martin', $person)], lot: ['region_agora' => false, ...$lot]);
    rgAction($l, $session);
    $form = rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($e->dossier_id, $e->id)));

    return [$c, $l, $session, $e, $form];
}

function rlOnly(string $lotId): array
{
    $lines = RegionLines::forLots([$lotId]);
    expect($lines)->toHaveCount(1);

    return $lines[0];
}

it('computes a complete line', function () {
    [$c, $l, , $e, $form] = rlLine();

    $line = rlOnly($l->id);

    expect($line['errors'])->toBe([])
        ->and($line['complete'])->toBeTrue()
        ->and($line)->toMatchArray(['enrolment_id' => $e->id, 'lot_id' => $l->id, 'form_id' => $form->id, 'person_id' => $e->person_id])
        ->and([$line['values'][1], $line['values'][2], $line['values'][5], $line['values'][7], $line['values'][9], $line['values'][10], $line['values'][21]])
        ->toBe([$c->reference, 'AC-2027-001', '2', 'Martin', '1990-04-12', '1', '0612345678'])
        ->and([$line['values'][25], $line['values'][26], $line['values'][27]])->toBe(['1', '00', ''])
        ->and([$line['values'][29], $line['values'][30], $line['values'][36], $line['values'][53]])->toBe(['4', 'O', 'N', '1'])
        ->and([$line['values'][56], $line['values'][57]])->toBe(['250', '44109'])
        ->and($form->fresh()->completed_at)->not->toBeNull();
});

it('writes the Région code of the prescriber', function () {
    [, $l, , $e] = rlLine();
    $ft = Organisation::query()->create(['name' => 'France Travail Nantes']);
    Prescriptions::register(fn (array $ids) => [$e->dossier_id => ['person_id' => $e->person_id, 'prescriber_id' => $ft->id, 'prescriber_label' => 'FT', 'number' => null, 'prescribed_on' => null]]);
    app(PrescriberCodes::class)->save($ft->id, ['prescriber_type_id' => rgItem(ReferenceList::RegionPrescriberType, '3')->id, 'department' => '44', 'region_key' => 'P123'], admin());

    $line = rlOnly($l->id);

    expect([$line['values'][25], $line['values'][26], $line['values'][27]])->toBe(['3', '44', 'P123'])->and($line['complete'])->toBeTrue();
});

it('reports what is missing or refused by the platform', function () {
    [$c, $l, $session, $e, $form] = rlLine(['mobile' => '+4915112345678']);
    rgAction($l, $session, null);

    $line = rlOnly($l->id);

    expect(array_column($line['errors'], 'column'))->toBe([2, 21])
        ->and($line['errors'][1]['code'])->toBe('315')
        ->and($line['complete'])->toBeFalse()
        ->and($form->fresh()->completed_at)->toBeNull();
});

it('takes the contract number of the lot first and asks the NIR of an AGORA lot', function () {
    [$c, $l] = rlLine(lot: ['region_contract_number' => 'CT-LOT-1', 'region_agora' => true]);

    $line = rlOnly($l->id);

    expect($line['values'][1])->toBe('CT-LOT-1')
        ->and(array_column($line['errors'], 'column'))->toBe([3]);
});

it('marks a list value without Région key, and clears completed_at when data goes missing', function () {
    [, $l, , , $form] = rlLine();
    RegionLines::forLots([$l->id]);
    expect($form->fresh()->completed_at)->not->toBeNull();

    $mine = ReferenceItem::query()->create(['list' => ReferenceList::RegionSocioCategory, 'code' => 'maison', 'label' => 'Maison', 'position' => 99, 'is_system' => false, 'meta' => []]);
    $form->forceFill(['socio_category_id' => $mine->id])->save();

    $line = rlOnly($l->id);
    expect($line['values'][48])->toBe('?')
        ->and($line['errors'][0])->toMatchArray(['column' => 48, 'code' => '356'])
        ->and($form->fresh()->completed_at)->toBeNull();
});

it('lists abandons, not waitlisted trainees, and enrolments without form as incomplete', function () {
    [, $l, $session, $e] = rgFunded([rgTrainee('Abandon'), rgTrainee('Attente'), rgTrainee('Sans fiche')]);
    rgAction($l, $session);
    rgState($e[0], 'abandoned');
    rgState($e[1], 'waitlisted');

    $lines = RegionLines::forLots([$l->id]);

    expect(array_column($lines, 'enrolment_id'))->toBe([$e[0]->id, $e[2]->id])
        ->and($lines[1]['form_id'])->toBeNull()
        ->and($lines[1]['complete'])->toBeFalse()
        ->and($lines[1]['values'][6])->toBe('Sans fiche')
        ->and(RegionLines::forDossier($e[0]->dossier_id))->toHaveCount(2);
});

it('reads the lines in a fixed number of queries', function () {
    $count = function (array $lotIds): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        RegionLines::forLots($lotIds);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    [, $l1, $s1, $e1] = rgFunded([rgTrainee('Un'), rgTrainee('Deux')]);
    rgAction($l1, $s1);
    foreach ($e1 as $e) {
        rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($e->dossier_id, $e->id)));
    }
    RegionLines::forLots([$l1->id]);
    $two = $count([$l1->id]);

    [, $l2, $s2, $e2] = rgFunded([rgTrainee('Trois'), rgTrainee('Quatre'), rgTrainee('Cinq'), rgTrainee('Six')]);
    rgAction($l2, $s2);
    foreach ($e2 as $e) {
        rgCompleteForm(RegionEntryForms::open(RegionEnrolments::find($e->dossier_id, $e->id)));
    }
    RegionLines::forLots([$l1->id, $l2->id]);

    expect($count([$l1->id, $l2->id]))->toBe($two);
});
