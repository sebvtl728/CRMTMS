<?php

use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderDocument;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support/marches.php';

beforeEach(function () {
    mkSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Europe/Paris'));
    $this->user = chargeRelations();
    $this->actingAs($this->user);
});

function tdResult(string $label): string
{
    return crmItem(ReferenceList::TenderLotResult, $label)->id;
}

/** @param array<string, mixed> $overrides */
function tdCreate(array $overrides = []): Tender
{
    test()->post('/marches/tenders', [
        'title' => 'Formations HACCP 2027',
        'buyer_organisation_id' => mkBuyer(),
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'consultation_ref' => '2027-RGE-04',
        'subject' => 'Formations hygiène des demandeurs d\'emploi',
        'platform_url' => 'https://marches.example.test/consultation/4',
        'deadline_at' => '2027-01-15T12:00',
        'answer_expected_on' => '2027-03-01',
        ...$overrides,
    ])->assertSessionHasNoErrors()->assertRedirect();

    return Tender::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
}

function tdLot(Tender $tender, string $number, string $amount, string $result = 'En attente'): TenderLot
{
    test()->post("/marches/tenders/{$tender->id}/lots", ['number' => $number, 'title' => 'Lot '.$number, 'amount' => $amount, 'result_id' => tdResult($result)])
        ->assertSessionHasNoErrors();

    return TenderLot::query()->where('tender_id', $tender->id)->where('number', $number)->firstOrFail();
}

function tdResultOf(Tender $tender, TenderLot $lot, string $result): void
{
    test()->put("/marches/tenders/{$tender->id}/lots/{$lot->id}", ['number' => $lot->number, 'title' => $lot->title, 'amount' => $lot->amount, 'result_id' => tdResult($result)])
        ->assertSessionHasNoErrors();
}

function tdOpportunity(Tender $tender): Opportunity
{
    return Opportunity::query()->with(['stage', 'lossReason'])->findOrFail($tender->opportunity_id);
}

it('creates an appel d\'offres: an opportunity of the buyer at « Veille », its data and the checklist of documents', function () {
    $tender = tdCreate();
    $opportunity = tdOpportunity($tender);

    expect($opportunity->kind)->toBe('tender')
        ->and($opportunity->organisation_id)->toBe(mkBuyer())
        ->and($opportunity->title)->toBe('Formations HACCP 2027')
        ->and($opportunity->stage->label)->toBe('Veille')
        ->and($opportunity->responsible_user_id)->toBe($this->user->id)
        ->and($opportunity->stageChanges()->count())->toBe(1)
        ->and($tender->consultation_ref)->toBe('2027-RGE-04')
        ->and($tender->deadline_at->utc()->toIso8601String())->toBe('2027-01-15T11:00:00+00:00')
        ->and($tender->answer_expected_on->toDateString())->toBe('2027-03-01')
        ->and($tender->own_role_id)->toBe(crmItem(ReferenceList::TenderRole, 'Seul')->id)
        ->and(TenderDocument::query()->where('tender_id', $tender->id)->where('provided', false)->count())->toBe(7);
});

it('refuses a buyer that is not a funder of the directory', function () {
    $this->post('/marches/tenders', ['title' => 'AO', 'buyer_organisation_id' => Organisation::query()->create(['name' => 'Bistrot'])->id])
        ->assertSessionHasErrors(['buyer_organisation_id' => 'L\'acheteur doit être un financeur de l\'annuaire.']);
    expect(Tender::query()->count())->toBe(0)->and(Opportunity::query()->count())->toBe(0);
});

it('turns an open opportunity of a funder, without quote, into an appel d\'offres at « Veille »', function () {
    $opportunity = makeOpportunity(Organisation::query()->findOrFail(mkBuyer()), ['stage_id' => pipelineStage('Étude')->id]);

    $this->post("/marches/opportunities/{$opportunity->id}/tender")->assertSessionHasNoErrors()->assertRedirect("/crm/opportunities/{$opportunity->id}");

    $opportunity->refresh()->load('stage');
    expect($opportunity->kind)->toBe('tender')
        ->and($opportunity->stage->label)->toBe('Veille')
        ->and($opportunity->stageChanges()->count())->toBe(2)
        ->and(Tender::query()->where('opportunity_id', $opportunity->id)->count())->toBe(1);
});

it('refuses to turn a closed, quoted or non-funder opportunity into an appel d\'offres', function () {
    $closed = makeOpportunity(Organisation::query()->findOrFail(mkBuyer()), ['stage_id' => pipelineStage('Perdu')->id, 'loss_reason_id' => crmItem(ReferenceList::LossReason, 'Prix')->id]);
    $quoted = makeOpportunity(Organisation::query()->findOrFail(mkBuyer()));
    makeQuote($quoted);
    $client = makeOpportunity(Organisation::query()->create(['name' => 'Bistrot']));

    $this->post("/marches/opportunities/{$closed->id}/tender")->assertSessionHasErrors(['opportunity' => 'Seule une opportunité ouverte peut devenir un appel d\'offres.']);
    $this->post("/marches/opportunities/{$quoted->id}/tender")->assertSessionHasErrors(['opportunity' => 'Une opportunité avec un devis ne peut pas devenir un appel d\'offres.']);
    $this->post("/marches/opportunities/{$client->id}/tender")->assertSessionHasErrors(['opportunity' => 'L\'acheteur doit être un financeur de l\'annuaire.']);
    expect(Tender::query()->count())->toBe(0)
        ->and(Opportunity::query()->where('kind', 'tender')->count())->toBe(0);
});

it('sums the lots still in play as the amount and does not move while a lot waits', function () {
    $tender = tdCreate();
    $one = tdLot($tender, '1', '1000.00');
    $two = tdLot($tender, '2', '2500.50');
    expect(tdOpportunity($tender)->amount)->toBe('3500.50');

    tdResultOf($tender, $two, 'Perdu');

    expect(tdOpportunity($tender)->amount)->toBe('1000.00')
        ->and(tdOpportunity($tender)->stage->label)->toBe('Veille')
        ->and($one->fresh()->result_id)->toBe(tdResult('En attente'));
});

it('wins the appel d\'offres as soon as the last lot is decided with one won', function () {
    $tender = tdCreate();
    $one = tdLot($tender, '1', '1000.00');
    tdLot($tender, '2', '2000.00', 'Perdu');

    tdResultOf($tender, $one, 'Gagné');

    $opportunity = tdOpportunity($tender);
    expect($opportunity->stage->label)->toBe('Gagné')
        ->and($opportunity->won_on?->toDateString())->toBe('2027-01-04')
        ->and($opportunity->amount)->toBe('1000.00')
        ->and($opportunity->loss_reason_id)->toBeNull();
});

it('closes as « Infructueux » when every lot is unsuccessful, as « Perdu » otherwise, with the reason the lots give', function () {
    $empty = tdCreate();
    $lot = tdLot($empty, '1', '1000.00');
    tdLot($empty, '2', '500.00', 'Infructueux');
    tdResultOf($empty, $lot, 'Infructueux');

    $lost = tdCreate(['title' => 'AO 2']);
    $a = tdLot($lost, '1', '1000.00');
    tdLot($lost, '2', '500.00', 'Infructueux');
    tdResultOf($lost, $a, 'Perdu');

    expect(tdOpportunity($empty)->stage->label)->toBe('Infructueux')
        ->and(tdOpportunity($empty)->lossReason->meta)->toBe(['tender' => 'unsuccessful'])
        ->and(tdOpportunity($empty)->amount)->toBe('0.00')
        ->and(tdOpportunity($lost)->stage->label)->toBe('Perdu')
        ->and(tdOpportunity($lost)->lossReason->meta)->toBe(['tender' => 'lots_lost']);
});

it('refuses « Gagné » by hand without a won lot and lets a no-go close the appel d\'offres with its lots waiting', function () {
    $tender = tdCreate();
    $lot = tdLot($tender, '1', '1000.00');
    $opportunityId = $tender->opportunity_id;

    $this->post("/crm/opportunities/{$opportunityId}/stage", ['stage_id' => crmItem(ReferenceList::TenderStage, 'Gagné')->id])
        ->assertSessionHasErrors(['stage_id' => 'Indiquez d\'abord le lot gagné.']);
    expect(tdOpportunity($tender)->stage->label)->toBe('Veille');

    $noGo = ReferenceItem::query()->where('list', ReferenceList::LossReason)->get()->first(fn ($i) => ($i->meta['tender'] ?? null) === 'no_go');
    $this->post("/crm/opportunities/{$opportunityId}/stage", ['stage_id' => crmItem(ReferenceList::TenderStage, 'Perdu')->id, 'loss_reason_id' => $noGo->id])
        ->assertSessionHasNoErrors();

    expect(tdOpportunity($tender)->stage->label)->toBe('Perdu')
        ->and($lot->fresh()->result_id)->toBe(tdResult('En attente'));

    // A lot decided later on the closed appel d'offres applies the same rule.
    tdResultOf($tender, $lot, 'Gagné');
    expect(tdOpportunity($tender)->stage->label)->toBe('Gagné');
});

it('accepts « Gagné » by hand once a lot is won while another still waits', function () {
    $tender = tdCreate();
    tdLot($tender, '1', '1000.00', 'Gagné');
    tdLot($tender, '2', '800.00');

    $this->post("/crm/opportunities/{$tender->opportunity_id}/stage", ['stage_id' => crmItem(ReferenceList::TenderStage, 'Gagné')->id])
        ->assertSessionHasNoErrors();
    expect(tdOpportunity($tender)->stage->label)->toBe('Gagné');
});

it('stores a document of the response, ticks it, serves it and removes its file', function () {
    Storage::fake(TenantStorage::DISK);
    $tender = tdCreate();
    $dc1 = TenderDocument::query()->where('tender_id', $tender->id)->where('type_id', crmItem(ReferenceList::TenderDocumentType, 'DC1')->id)->firstOrFail();

    $this->post("/marches/tenders/{$tender->id}/documents/{$dc1->id}", ['provided' => '0', 'comment' => 'Signé par la direction', 'file' => UploadedFile::fake()->create('dc1.pdf', 40, 'application/pdf')])
        ->assertSessionHasNoErrors();

    $dc1->refresh();
    expect($dc1->provided)->toBeTrue()
        ->and($dc1->original_name)->toBe('dc1.pdf')
        ->and($dc1->comment)->toBe('Signé par la direction')
        ->and($dc1->path)->toStartWith('tenants/'.tenant()->id.'/tenders/');
    Storage::disk(TenantStorage::DISK)->assertExists($dc1->path);
    $this->get("/marches/tenders/{$tender->id}/documents/{$dc1->id}/file")->assertOk();

    $this->delete("/marches/tenders/{$tender->id}/documents/{$dc1->id}/file")->assertSessionHasNoErrors();
    Storage::disk(TenantStorage::DISK)->assertMissing($dc1->path);
    expect($dc1->fresh()->path)->toBeNull()->and($dc1->fresh()->provided)->toBeTrue();

    $this->post("/marches/tenders/{$tender->id}/documents/{$dc1->id}", ['provided' => '0', 'comment' => ''])->assertSessionHasNoErrors();
    expect($dc1->fresh()->provided)->toBeFalse()->and($dc1->fresh()->comment)->toBeNull();
});

it('keeps the members of the groupement with a share between 0 and 100, once each', function () {
    $tender = tdCreate();
    $greta = Organisation::query()->create(['name' => 'GRETA'])->id;
    $member = crmItem(ReferenceList::TenderRole, 'Co-traitant')->id;

    $this->post("/marches/tenders/{$tender->id}/members", ['organisation_id' => $greta, 'role_id' => $member, 'share' => '120'])
        ->assertSessionHasErrors(['share' => 'La part est comprise entre 0 et 100 %.']);
    $this->post("/marches/tenders/{$tender->id}/members", ['organisation_id' => $greta, 'role_id' => $member, 'share' => '40'])->assertSessionHasNoErrors();
    $this->post("/marches/tenders/{$tender->id}/members", ['organisation_id' => $greta, 'role_id' => $member, 'share' => '10'])
        ->assertSessionHasErrors(['organisation_id' => 'Ce membre fait déjà partie du groupement.']);

    $row = TenderMember::query()->where('tender_id', $tender->id)->sole();
    expect($row->share)->toBe('40.00');
    $this->delete("/marches/tenders/{$tender->id}/members/{$row->id}")->assertSessionHasNoErrors();
    expect(TenderMember::query()->count())->toBe(0);
});

it('writes an appel d\'offres with the rights of the opportunities, unseen ones answer 404', function () {
    $tender = tdCreate();
    $lotPayload = ['number' => '1', 'title' => 'Lot 1', 'amount' => '1000', 'result_id' => tdResult('En attente')];

    $reader = userWithPermissions(['crm.opportunities.view']);
    $this->actingAs($reader)->post("/marches/tenders/{$tender->id}/lots", $lotPayload)->assertForbidden();
    $this->actingAs($reader)->post('/marches/tenders', ['title' => 'AO', 'buyer_organisation_id' => mkBuyer()])->assertForbidden();

    $own = userWithPermissions(['crm.opportunities.view', 'crm.opportunities.update']);
    $role = $own->roles()->firstOrFail();
    foreach (['crm.opportunities.view', 'crm.opportunities.update'] as $permission) {
        DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => $permission, 'scope' => 'own']);
    }
    Scopes::forget();
    $this->actingAs($own)->post("/marches/tenders/{$tender->id}/lots", $lotPayload)->assertNotFound();
    $this->actingAs($own)->post("/marches/opportunities/{$tender->opportunity_id}/tender")->assertNotFound();

    expect(TenderLot::query()->count())->toBe(0);
    expect(User::query()->find($own->id))->not->toBeNull();
});
