<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\References\ReferenceUsage;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\OpportunityKinds;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderDocument;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Support/marches.php';

beforeEach(fn () => mkSetUp());

/** @return array<string, mixed> label => meta of a list, in order */
function ttList(ReferenceList $list): array
{
    return ReferenceItem::query()->where('list', $list)->orderBy('position')->get()->mapWithKeys(fn (ReferenceItem $i) => [$i->label => $i->meta])->all();
}

function ttTender(): Tender
{
    $opportunity = makeOpportunity(Organisation::query()->findOrFail(mkBuyer()), [
        'kind' => 'tender', 'stage_id' => crmItem(ReferenceList::TenderStage, 'Veille')->id,
    ]);

    return Tender::query()->create(['opportunity_id' => $opportunity->id, 'consultation_ref' => '2027-RGE-04', 'subject' => 'Formations HACCP']);
}

it('delivers the tender lists once, with the meta the code reads', function () {
    CapFormationReferenceSeeder::run(tenant());

    expect(ttList(ReferenceList::TenderStage))->toEqual([
        'Veille' => ['probability' => 10, 'outcome' => null],
        'Go/No-go' => ['probability' => 20, 'outcome' => null],
        'En rédaction' => ['probability' => 40, 'outcome' => null],
        'Déposé' => ['probability' => 60, 'outcome' => null],
        'Gagné' => ['probability' => 100, 'outcome' => 'won'],
        'Perdu' => ['probability' => 0, 'outcome' => 'lost'],
        'Infructueux' => ['probability' => 0, 'outcome' => 'lost', 'tender' => 'unsuccessful'],
    ])
        ->and(ttList(ReferenceList::TenderRole))->toBe(['Seul' => ['role' => 'solo'], 'Mandataire' => ['role' => 'lead'], 'Co-traitant' => ['role' => 'member'], 'Sous-traitant' => ['role' => 'subcontractor']])
        ->and(ttList(ReferenceList::TenderLotResult))->toBe(['En attente' => null, 'Gagné' => ['outcome' => 'won'], 'Perdu' => ['outcome' => 'lost'], 'Infructueux' => ['outcome' => 'unsuccessful']])
        ->and(array_keys(ttList(ReferenceList::TenderDocumentType)))->toBe(['DC1', 'DC2', 'Mémoire technique', 'BPU / DPGF', 'Attestations fiscales et sociales', 'Kbis', 'Références'])
        ->and(collect(ttList(ReferenceList::LossReason))->only(['Non répondu', 'Lots non retenus', 'Infructueux'])->all())
        ->toBe(['Non répondu' => ['tender' => 'no_go'], 'Lots non retenus' => ['tender' => 'lots_lost'], 'Infructueux' => ['tender' => 'unsuccessful']])
        ->and(ReferenceItem::query()->where('list', ReferenceList::TenderStage)->where('is_system', true)->count())->toBe(3)
        ->and(ReferenceItem::query()->where('list', ReferenceList::TenderStage)->count())->toBe(7);
});

it('declares the tender kind with its own stage list', function () {
    expect(OpportunityKinds::exists('tender'))->toBeTrue()
        ->and(OpportunityKinds::stagesOf('tender'))->toBe(ReferenceList::TenderStage)
        ->and(OpportunityKinds::label('tender'))->toBe('Appel d\'offres');
});

it('keeps a tender value in use from being deleted', function () {
    $tender = ttTender();
    $lead = crmItem(ReferenceList::TenderRole, 'Mandataire');
    $tender->update(['own_role_id' => $lead->id]);
    $lot = TenderLot::query()->create(['tender_id' => $tender->id, 'number' => '1', 'title' => 'Lot 1', 'result_id' => crmItem(ReferenceList::TenderLotResult, 'En attente')->id]);
    TenderMember::query()->create(['tender_id' => $tender->id, 'organisation_id' => Organisation::query()->create(['name' => 'GRETA'])->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'share' => '40.00']);
    TenderDocument::query()->create(['tender_id' => $tender->id, 'type_id' => crmItem(ReferenceList::TenderDocumentType, 'DC1')->id]);

    foreach ([$lead, crmItem(ReferenceList::TenderRole, 'Co-traitant'), crmItem(ReferenceList::TenderLotResult, 'En attente'), crmItem(ReferenceList::TenderDocumentType, 'DC1')] as $item) {
        expect(ReferenceUsage::isInUse($item))->toBeTrue($item->label);
    }
    expect(ReferenceUsage::isInUse(crmItem(ReferenceList::TenderDocumentType, 'Kbis')))->toBeFalse()
        ->and($tender->fresh()->lots->pluck('id')->all())->toBe([$lot->id])
        ->and($tender->fresh()->deadline_notice_sent)->toBe([]);
});

it('keeps the tenders of an organisme out of the others', function () {
    $tender = ttTender();
    TenderLot::query()->create(['tender_id' => $tender->id, 'number' => '1', 'title' => 'Lot 1', 'result_id' => crmItem(ReferenceList::TenderLotResult, 'En attente')->id]);

    app(TenantContext::class)->run(Tenant::factory()->create(), function () {
        expect(Tender::query()->count())->toBe(0)
            ->and(TenderLot::query()->count())->toBe(0);
    });
    expect(Tender::query()->count())->toBe(1);
});

it('refuses a member share over 100 % and a second row of the same member', function () {
    $tender = ttTender();
    $greta = Organisation::query()->create(['name' => 'GRETA'])->id;
    $role = crmItem(ReferenceList::TenderRole, 'Co-traitant')->id;

    // Each refused insert in a savepoint: the test transaction goes on.
    $insert = fn (?string $share) => DB::transaction(fn () => TenderMember::query()->create(['tender_id' => $tender->id, 'organisation_id' => $greta, 'role_id' => $role, 'share' => $share]));

    expect(fn () => $insert('120.00'))->toThrow(QueryException::class);
    $insert('100.00');
    expect(fn () => $insert(null))->toThrow(QueryException::class);
});
