<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Billing\Dossiers;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceLine;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Billing\InstallmentWriter;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Todo\MarchesTodo;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/**
 * A commitment billed globally per lot (« Global par lot »), invoiced by
 * CAP FORMATION, its lot at 18,50 € per trainee hour; Léa did 37 h 30 in
 * January 2027 (three séances of 12 h 30), January closed.
 *
 * @return array{0: PublicCommitment, 1: CommitmentLot, 2: TrainingSession, 3: string}
 */
function cbSeed(string $mode = 'Global par lot', string $unit = 'Heure stagiaire', string $price = '18,50', string $reference = '2026-FOR-012'): array
{
    $c = mkCommitment(['billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, $mode)->id, 'reference' => $reference]);
    $c->forceFill(['company_id' => frCompany()->id])->save();
    $lot = mkLot($c, 20);
    $lot->forceFill(['unit_price' => str_replace(',', '.', $price), 'pricing_unit_id' => crmItem(ReferenceList::PricingUnit, $unit)->id])->save();
    $session = plSession('2027-01-01', '2027-03-31');
    $module = plModule($session);
    $seances = array_map(fn (string $d) => plSeance($module, $d, '09:00', '21:30'), ['2027-01-12', '2027-01-13', '2027-01-14']);
    [$lea] = bqFunded($c, $lot, $session, ['Léa']);
    cnPresent($seances, $lea);
    bqClose($session, '2027-01');

    return [$c->fresh(), $lot, $session, $lea->id];
}

function cbValidate(array $draft): Invoice
{
    return app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($draft['id']), frAccountant());
}

it('bills a period of a lot at the trainee hour, one line per session', function () {
    [$c, $lot] = cbSeed();

    $drafts = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin());
    $invoice = Invoice::query()->findOrFail($drafts[0]['id']);
    $line = InvoiceLine::query()->where('invoice_id', $invoice->id)->sole();

    // 37 h 30 × 18,50 € = 693,75 €
    expect($drafts)->toHaveCount(1)->and($invoice->total_ht_cents)->toBe(69375)
        ->and((string) $line->quantity)->toBe('37.50')->and($line->match_quantity)->toBe(2250)
        ->and($invoice->buyer_reference)->toBe('2026-FOR-012')
        ->and($invoice->commitment_label)->toBe('Marché n° 2026-FOR-012 – lot 1 – janvier 2027')
        ->and($invoice->period_from->toDateString())->toBe('2027-01-01')->and($invoice->period_to->toDateString())->toBe('2027-01-31');
});

it('takes the order number as the Chorus reference when the lines are of one ordered session', function () {
    [$c, $lot, $session] = cbSeed();
    cnOrder($c, $lot, $session, ['number' => 'BC-77']);

    $drafts = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin());
    expect(Invoice::query()->findOrFail($drafts[0]['id'])->buyer_reference)->toBe('BC-77');
});

it('requires the company that invoices the market', function () {
    [$c] = cbSeed();
    $c->forceFill(['company_id' => null])->save();

    expect(fn () => app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin()))
        ->toThrow(ValidationException::class, 'Choisissez la société qui facture ce marché.');
});

it('bills the places of a lot per place', function () {
    [$c, $lot] = cbSeed('Forfait par place', 'Place', '1200,00');

    $preview = app(CommitmentBilling::class)->preview($c, ['kind' => 'places']);
    expect($preview['invoices'][0]['total_ht_cents'])->toBe(120000);
    $drafts = app(CommitmentBilling::class)->draft($c, ['kind' => 'places'], admin());
    expect(Invoice::query()->findOrFail($drafts[0]['id'])->total_ht_cents)->toBe(120000);
});

it('refuses the second of two drafts settling the same hours at validation (Review Focus 3)', function () {
    [$c] = cbSeed();
    $first = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin());
    $second = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2026-12', 'to' => '2027-01'], admin());

    cbValidate($first[0]);
    expect(fn () => cbValidate($second[0]))->toThrow(UserFacingHttpException::class, 'Ces quantités viennent d\'être facturées par une autre facture. Recalculez le brouillon.');
    expect(Invoice::query()->whereNotNull('number')->count())->toBe(1);
});

it('refuses a second draft for the same period, and a commitment billed per dossier', function () {
    [$c] = cbSeed();
    app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin());
    expect(fn () => app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin()))->toThrow(ValidationException::class);

    [$d] = cbSeed('Par dossier', reference: '2026-FOR-013');
    expect(fn () => app(CommitmentBilling::class)->preview($d, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01']))
        ->toThrow(ValidationException::class, 'Cet engagement se facture par dossier.');
});

it('lets the lead of a grouping add a co-contractor line, only for a member', function () {
    [$c] = cbSeed();
    $partner = frCotraitant();
    $c->forceFill(['own_role_id' => crmItem(ReferenceList::TenderRole, 'Mandataire')->id])->save();
    DB::table('commitment_members')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'commitment_id' => $c->id,
        'organisation_id' => $partner->id, 'role_id' => crmItem(ReferenceList::TenderRole, 'Co-traitant')->id, 'created_at' => now(), 'updated_at' => now()]);
    $stranger = frCotraitant('Inconnu');

    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];
    $line = fn (string $org) => InvoiceLine::query()->create(['invoice_id' => $draft['id'], 'position' => 9, 'kind' => InvoiceLine::FREE, 'label' => 'Part co-traitant',
        'quantity' => '1', 'unit' => 'forfait', 'unit_price_cents' => 1000, 'vat_rate' => '0.00', 'total_ht_cents' => 1000, 'cotraitant_id' => $org]);
    $extra = $line($stranger->id);
    expect(fn () => cbValidate($draft))->toThrow(UserFacingHttpException::class, 'Ce co-traitant n\'est pas membre du groupement de ce marché.');

    $extra->delete();
    $line($partner->id);
    expect(cbValidate($draft)->number)->not->toBeNull();
});

it('saves a schedule in amounts or percents, within the maximum amount', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $writer = app(InstallmentWriter::class);

    $writer->save($c, [['label' => 'Avance', 'due_on' => '2027-01-15', 'percent' => '30'], ['label' => 'Acompte', 'due_on' => '2027-06-15', 'amount' => '20 000,00']], admin());
    expect($c->installments()->orderBy('position')->get()->map->amountCents($c)->all())->toBe([3600000, 2000000]);

    expect(fn () => $writer->save($c, [['label' => 'Tout', 'due_on' => '2027-01-15', 'amount' => '200 000,00']], admin()))
        ->toThrow(ValidationException::class, 'L\'échéancier dépasse le montant maximum de l\'engagement.');
    $c->forceFill(['max_amount' => null])->save();
    expect(fn () => $writer->save($c, [['label' => 'Avance', 'due_on' => '2027-01-15', 'percent' => '30']], admin()))
        ->toThrow(ValidationException::class, 'Saisissez le montant maximum de l\'engagement pour un échéancier.');
});

it('bills an instalment, lists it in « À traiter » until invoiced, then the balance on what was consumed', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['responsible_user_id' => ($user = admin())->id, 'max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($c, [['label' => 'Avance', 'due_on' => '2027-02-01', 'amount' => '300,00']], $user);
    expect(MarchesTodo::installmentsDue($user))->toBe(1);

    $installment = $c->installments()->sole();
    cbValidate(app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $installment->id], $user)[0]);
    expect(MarchesTodo::installmentsDue($user))->toBe(0);

    // Consumed: 37 h 30 × 18,50 € = 693,75 € ; balance 693,75 − 300 = 393,75 €.
    $balance = app(CommitmentBilling::class)->draft($c, ['kind' => 'balance'], $user);
    expect(Invoice::query()->findOrFail($balance[0]['id'])->total_ht_cents)->toBe(39375);
});

it('credits the instalments back, the most recent first, when the balance is negative', function () {
    [$c] = cbSeed('Avance – acomptes – solde');
    $c->forceFill(['max_amount' => '1000.00'])->save();
    app(InstallmentWriter::class)->save($c, [['label' => 'Avance', 'due_on' => '2027-01-10', 'amount' => '500,00'], ['label' => 'Acompte', 'due_on' => '2027-02-10', 'amount' => '300,00']], admin());
    foreach ($c->installments()->orderBy('position')->get() as $installment) {
        cbValidate(app(CommitmentBilling::class)->draft($c, ['kind' => 'installment', 'installment_id' => $installment->id], admin())[0]);
    }

    // Billed 800 €, consumed 693,75 € : 106,25 € to credit, on the last instalment (300 €).
    $credits = app(CommitmentBilling::class)->draft($c, ['kind' => 'balance'], admin());
    expect($credits)->toHaveCount(1)->and(Invoice::query()->findOrFail($credits[0]['id'])->total_ht_cents)->toBe(-10625);
});

it('declares the market fundings invoiced elsewhere and the market reference of a dossier funding', function () {
    [$c, $lot, , $lea] = cbSeed();
    $dossierId = App\Modules\Sessions\Enrolments\Enrolment::query()->findOrFail($lea)->dossier_id;

    $funding = Dossiers::one($dossierId)['fundings'][0];
    expect($funding['external_billing'])->toBeTrue()->and($funding['market_billed'])->toBe('Marché n° 2026-FOR-012 – lot 1');

    $c->forceFill(['billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, 'Par dossier')->id])->save();
    expect(Dossiers::one($dossierId)['fundings'][0]['market_billed'])->toBeNull()
        ->and(App\Modules\Finance\Public\CommitmentReferences::of($funding['id']))->toBe(['buyer_reference' => '2026-FOR-012', 'label' => 'Marché n° 2026-FOR-012 – lot 1']);
});
