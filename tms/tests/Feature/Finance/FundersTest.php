<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\Funders;
use App\Modules\Finance\Funders\FunderBalances;
use App\Modules\Finance\Funders\FunderCatalogue;
use App\Modules\Finance\Funders\FunderProfile;
use App\Modules\Finance\Funders\FunderProfiles;
use App\Modules\Finance\Invoices\CreditNotes;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Permissions;
use App\Modules\Sessions\Fundings\FundingRows;
use App\Modules\Sessions\Public\Billing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Sessions/Support/lot2a.php';
require_once __DIR__.'/../Sessions/Support/planning.php';
require_once __DIR__.'/Support/invoices.php';
require_once __DIR__.'/Support/payments.php';

beforeEach(function () {
    plSetUp();
    fakeImportDisk();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'Europe/Paris'));
});

/** The funder type of $kind (seeded: « OPCO », « Financeur public »). */
function fuType(string $kind): ReferenceItem
{
    return ReferenceItem::query()->where('list', ReferenceList::OrganisationType)->get()
        ->firstOrFail(fn (ReferenceItem $i) => ($i->meta['funder_kind'] ?? null) === $kind);
}

/** Makes an entreprise a funder of $kind. */
function fuMark(string $organisationId, string $kind = Funders::OPCO): void
{
    expect(app(Funders::class)->markAsFunder($organisationId, fuType($kind)->id))->toBeTrue();
}

function fuUser(bool $manage = true): User
{
    return fiManager([Permissions::FUNDERS_VIEW => null, ...($manage ? [Permissions::FUNDERS_MANAGE => null] : []), Permissions::VALIDATE => null, Permissions::PAYMENTS => null]);
}

// ------------------------------------------------------------------ directory

it('tells an OPCO from a public funder by meta.funder_kind', function () {
    $types = app(Funders::class)->types();

    expect(array_column($types, 'kind', 'label'))->toBe(['OPCO' => 'opco', 'Financeur public' => 'public']);
});

it('lists the funders only, with their types, and finds one', function () {
    $opco = Organisation::query()->create(['name' => 'AKTO']);
    Organisation::query()->create(['name' => 'Hôtel Bellevue']);
    fuMark($opco->id);

    $all = app(Funders::class)->all();
    expect($all)->toHaveCount(1)
        ->and($all[0]['name'])->toBe('AKTO')
        ->and($all[0]['types'][0]['kind'])->toBe('opco')
        ->and(app(Funders::class)->find($opco->id)['name'])->toBe('AKTO')
        ->and(app(Funders::class)->find(Organisation::query()->where('name', 'Hôtel Bellevue')->value('id')))->toBeNull();

    $opco->delete();
    expect(app(Funders::class)->all())->toBe([]);
});

it('never creates a duplicate fiche of a funder of the catalogue', function () {
    $existing = Organisation::query()->create(['name' => 'Région  ile-de-france']);
    $atlas = Organisation::query()->create(['name' => 'OPCO Atlas']);
    $funders = app(Funders::class);

    expect($funders->ensure('Région Île-de-France', Funders::PUBLIC))->toBe(['id' => $existing->id, 'created' => false])
        ->and($funders->ensure('ATLAS', Funders::OPCO, 'atlas'))->toBe(['id' => $atlas->id, 'created' => false]);
    $new = $funders->ensure('Agefiph', Funders::PUBLIC);
    expect($new['created'])->toBeTrue()
        ->and($funders->ensure('AGEFIPH', Funders::PUBLIC))->toBe(['id' => $new['id'], 'created' => false])
        ->and(Organisation::query()->where('name', 'Agefiph')->count())->toBe(1)
        ->and(array_column($funders->all(), 'name'))->toBe(['Agefiph', 'OPCO Atlas', 'Région  ile-de-france']);
});

it('prefills the directory with initial rules, never overwriting the organisme\'s', function () {
    $user = fuUser();
    $bretagne = Organisation::query()->create(['name' => 'Région Bretagne']);
    FunderProfile::query()->create(['organisation_id' => $bretagne->id, 'pays_directly' => false, 'chorus_pro' => false]);
    $catalogue = app(FunderCatalogue::class);

    expect($catalogue->prefill(['france_travail', 'region_bretagne', 'etat_dreets', 'opco_akto', 'inconnu'], $user))
        ->toBe(['created' => 3, 'existing' => 1]);

    $profiles = collect(FunderProfiles::for(null))->mapWithKeys(fn (FunderProfile $p) => [Organisation::query()->whereKey($p->organisation_id)->value('name') => [$p->pays_directly, $p->chorus_pro]]);
    expect($profiles->all())->toEqual([
        'Région Bretagne' => [false, false],
        'France Travail' => [true, false],
        'État (DREETS)' => [true, true],
        'AKTO' => [true, false],
    ]);
    expect(AuditLog::query()->where('event', 'finance.funders.prefilled')->value('new_values'))->toMatchArray(['created' => 3, 'existing' => 1]);

    // Present ones are marked as such.
    $present = collect($catalogue->withPresence(app(Funders::class)->all()))->where('present', '!=', null)->pluck('key')->sort()->values()->all();
    expect($present)->toBe(['etat_dreets', 'france_travail', 'opco_akto', 'region_bretagne']);
});

// ------------------------------------------------------------------ rules

it('saves the rules at the first change and journals the contact without its value', function () {
    $user = fuUser();
    $opco = Organisation::query()->create(['name' => 'AKTO']);

    expect(fn () => app(FunderProfiles::class)->save($opco->id, ['pays_directly' => true, 'chorus_pro' => true, 'chorus_siret' => '123', 'payment_terms_days' => 200], $user))
        ->toThrow(ValidationException::class);

    $profile = app(FunderProfiles::class)->save($opco->id, [
        'pays_directly' => '1', 'chorus_pro' => '1', 'chorus_siret' => '130 005 481 00010', 'chorus_service_code' => 'FACTURES',
        'payment_terms_days' => '45', 'required_documents' => 'Feuilles d\'émargement', 'billing_contact_email' => 'factures@akto.test',
    ], $user);
    expect($profile->chorus_siret)->toBe('13000548100010')
        ->and($profile->payment_terms_days)->toBe(45)
        ->and(FunderProfile::query()->count())->toBe(1);

    $log = AuditLog::query()->where('auditable_type', 'funder_profile')->latest('id')->firstOrFail();
    expect(json_encode($log->new_values))->not->toContain('factures@akto.test');
});

it('gives a new funding the « pays directly » of its funder', function () {
    $x = fiSeed(opco: false);
    $opco = Organisation::query()->create(['name' => 'AKTO']);
    FunderProfile::query()->create(['organisation_id' => $opco->id, 'pays_directly' => false]);

    expect((array) FundingRows::options($x['dossier']->refresh())['funder_defaults'])->toBe([$opco->id => ['pays_directly' => false]]);
});

it('dates the due day of an invoice by the funder\'s terms and sends it to its billing e-mail', function () {
    payGotenberg();
    $x = fiSeed();
    $user = fuUser();
    $funder = $x['funding']->funder_organisation_id;
    FunderProfile::query()->create(['organisation_id' => $funder, 'payment_terms_days' => 45, 'billing_contact_email' => 'factures@opco-ep.test',
        'chorus_pro' => true, 'chorus_service_code' => 'SERV-1']);

    fiDrafts()->prepare($user, [$x['dossier']->id.'|funding:'.$x['funding']->id]);
    $draft = Invoice::query()->where('funding_id', $x['funding']->id)->where('status', InvoiceStatus::Draft)->sole();
    expect($draft->service_code)->toBe('SERV-1')->and($draft->buyer_reference)->toBe('PEC-42');

    $invoice = app(InvoiceValidator::class)->validate($draft, $user)->refresh();
    expect($invoice->due_on->toDateString())->toBe('2027-01-01')
        ->and($invoice->recipient_snapshot['email'])->toBe('factures@opco-ep.test');

    // The contractor keeps the company's terms and no Chorus reference.
    fiDrafts()->prepare($user, [$x['dossier']->id.'|contractor']);
    $contractor = Invoice::query()->where('funding_id', null)->where('status', InvoiceStatus::Draft)->sole();
    expect($contractor->service_code)->toBeNull();
    expect(app(InvoiceValidator::class)->validate($contractor, $user)->refresh()->due_on->toDateString())->toBe('2026-12-17');
});

// ------------------------------------------------------------------ outstanding

it('sums what a funder owes: billed, paid, remaining, overdue', function () {
    [$invoice, , $user] = payInvoice();
    $client = $invoice->recipient_id;

    expect(FunderBalances::of([$client])[$client])->toBe(['billed_cents' => 17143, 'paid_cents' => 0, 'remaining_cents' => 17143, 'overdue_cents' => 0, 'invoices' => 1]);

    payRecord($user, $invoice, 10000);
    $this->travelTo(CarbonImmutable::parse('2026-12-18 09:00', 'Europe/Paris'));
    expect(FunderBalances::of([$client])[$client])->toMatchArray(['paid_cents' => 10000, 'remaining_cents' => 7143, 'overdue_cents' => 7143]);

    $credit = app(CreditNotes::class)->create($user, $invoice, null);
    app(InvoiceValidator::class)->validate($credit->refresh(), $user);
    expect(FunderBalances::of([$client])[$client])->toMatchArray(['billed_cents' => 0, 'paid_cents' => 10000, 'remaining_cents' => -10000, 'overdue_cents' => 0]);
});

it('sums the agreed fundings of funders out of the trash and of cancelled dossiers', function () {
    $x = fiSeed();
    $funder = $x['funding']->funder_organisation_id;

    expect(Billing::agreedByFunders([$funder]))->toBe([$funder => ['agreed_cents' => 60000, 'dossier_count' => 1]])
        ->and(Billing::fundingsOfFunder($funder)[0])->toMatchArray(['amount_cents' => 60000, 'status' => 'agreed', 'agreement_number' => 'PEC-42', 'pays_directly' => true]);

    DB::table('dossiers')->where('id', $x['dossier']->id)->update([
        'status' => 'cancelled', 'cancelled_on' => '2026-11-17',
        'cancelled_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason)->value('id'),
    ]);
    expect(Billing::agreedByFunders([$funder]))->toBe([]);
});

it('reads the outstanding of many funders in a fixed number of queries', function () {
    [$invoice] = payInvoice();
    $others = collect(range(1, 20))->map(fn (int $i) => Organisation::query()->create(['name' => 'Financeur '.$i])->id)->all();

    $count = function (array $ids): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        FunderBalances::of($ids);
        Billing::agreedByFunders($ids);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    expect($count([$invoice->recipient_id]))->toBe($count([$invoice->recipient_id, ...$others]));
});

// ------------------------------------------------------------------ screens

it('reserves Finance › Financeurs to its rights', function () {
    $opco = Organisation::query()->create(['name' => 'AKTO']);
    fuMark($opco->id);

    $this->actingAs(fiManager())->get('/finance/funders')->assertForbidden();
    $this->actingAs(fuUser(manage: false))->get('/finance/funders')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('finance/funders/index')->has('rows', 1)->where('catalogue', null)->where('can.manage', false));
    $this->actingAs(fuUser(manage: false))->put('/finance/funders/'.$opco->id, ['pays_directly' => true, 'chorus_pro' => false])->assertForbidden();
});

it('filters the list by name, type and outstanding', function () {
    [$invoice] = payInvoice();
    fuMark($invoice->recipient_id, Funders::PUBLIC);
    $opco = Organisation::query()->create(['name' => 'AKTO']);
    fuMark($opco->id);
    $user = fuUser();

    $this->actingAs($user)->get('/finance/funders')->assertInertia(fn (Assert $p) => $p->has('rows', 2)
        ->where('rows.0.name', 'AKTO')->where('rows.1.remaining_cents', 17143)->where('totals.remaining_cents', 17143)
        ->has('catalogue.entries', 35));
    $this->actingAs($user)->get('/finance/funders?open=1')->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.name', 'Hôtel du Parc'));
    $this->actingAs($user)->get('/finance/funders?type='.fuType('opco')->id)->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.name', 'AKTO'));
    $this->actingAs($user)->get('/finance/funders?q=hotel')->assertInertia(fn (Assert $p) => $p->has('rows', 1)->where('rows.0.name', 'Hôtel du Parc'));
});

it('shows a funder with its rules, fundings and invoices; 404 for another fiche', function () {
    [$invoice, $x] = payInvoice();
    $funder = $x['funding']->funder_organisation_id;
    fuMark($funder);
    fuMark($invoice->recipient_id, Funders::PUBLIC);
    $user = fuUser();

    $this->actingAs($user)->get('/finance/funders/'.$funder)->assertOk()->assertInertia(fn (Assert $p) => $p->component('finance/funders/show')
        ->where('funder.name', 'OPCO EP')->where('has_rules', false)->where('rules.pays_directly', true)
        ->where('balance.agreed_cents', 60000)->has('funding_rows', 1)->has('invoices', 0));
    $this->actingAs($user)->get('/finance/funders/'.$invoice->recipient_id)->assertInertia(fn (Assert $p) => $p
        ->has('invoices', 1)->where('invoices.0.remaining_cents', 17143));
    $this->actingAs($user)->get('/finance/funders/'.Organisation::query()->create(['name' => 'Autre'])->id)->assertNotFound();

    $this->actingAs($user)->put('/finance/funders/'.$funder, ['pays_directly' => false, 'chorus_pro' => false, 'payment_terms_days' => '60'])
        ->assertRedirect()->assertSessionHas('status', 'Règles de facturation enregistrées.');
    expect(FunderProfiles::of($funder)?->payment_terms_days)->toBe(60);
});

it('adds an existing fiche or the ticked funders of the catalogue', function () {
    $user = fuUser();
    $fiche = Organisation::query()->create(['name' => 'Opcalia']);

    $this->actingAs($user)->post('/finance/funders', ['organisation_id' => $fiche->id, 'type_id' => fuType('opco')->id])
        ->assertRedirect('/finance/funders/'.$fiche->id);
    $this->actingAs($user)->post('/finance/funders', ['organisation_id' => $fiche->id, 'type_id' => 'x'])->assertSessionHasErrors('organisation_id');
    $this->actingAs($user)->post('/finance/funders-catalogue', ['keys' => []])->assertSessionHasErrors(['keys' => FunderCatalogue::NOTHING]);
    $this->actingAs($user)->post('/finance/funders-catalogue', ['keys' => ['agefiph', 'fiphfp']])
        ->assertSessionHas('status', '2 financeurs ajoutés à l\'annuaire, 0 déjà présent.');
    expect(array_column(app(Funders::class)->all(), 'name'))->toBe(['Agefiph', 'FIPHFP', 'Opcalia']);
});

it('keeps the rules of another organisme apart', function () {
    $opco = Organisation::query()->create(['name' => 'AKTO']);
    FunderProfile::query()->create(['organisation_id' => $opco->id]);

    plSetUp(Tenant::factory()->create());
    expect(FunderProfile::query()->count())->toBe(0)
        ->and(app(Funders::class)->all())->toBe([]);
});
