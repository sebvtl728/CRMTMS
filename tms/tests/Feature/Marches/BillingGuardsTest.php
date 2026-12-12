<?php

use App\Modules\Core\References\ReferenceList;
use App\Modules\Finance\Invoices\CreditNotes;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Marches\Billing\CommitmentBilling;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Links\FundingLinks;
use App\Modules\Sessions\Enrolments\Enrolment;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/marches.php';
require_once __DIR__.'/../Finance/Support/free.php';
require_once __DIR__.'/Support/billing.php';

beforeEach(function () {
    mkSetUp();
    frGotenberg();
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
});

/** cbSeed() with January invoiced (validated when $validate). */
function bgInvoiced(bool $validate = true): array
{
    [$c, $lot, $session, $lea] = cbSeed();
    $draft = app(CommitmentBilling::class)->draft($c, ['kind' => 'period', 'from' => '2027-01', 'to' => '2027-01'], admin())[0];
    $invoice = $validate ? cbValidate($draft) : null;
    $funding = CommitmentFundingLink::query()->where('lot_id', $lot->id)->value('funding_id');

    return [$c, $lot, $funding, $invoice, Enrolment::query()->findOrFail($lea)->dossier_id];
}

function bgModeData($c, string $mode): array
{
    return [...mkData(), 'reference' => $c->reference, 'company_id' => $c->company_id,
        'billing_mode_id' => crmItem(ReferenceList::CommitmentBillingMode, $mode)->id];
}

it('refuses to detach or move a funding covered by a validated market invoice (Review Focus 4)', function () {
    [$c, $lot, $funding, , $dossier] = bgInvoiced();

    expect(fn () => app(FundingLinks::class)->detach($funding, admin()))
        ->toThrow(ValidationException::class, 'Ce financement figure sur une facture de marché validée : faites d\'abord un avoir.');
    expect(fn () => app(FundingLinks::class)->setDossierLot($dossier, null, admin()))->toThrow(ValidationException::class);
    expect(CommitmentFundingLink::query()->where('funding_id', $funding)->exists())->toBeTrue();
});

it('refuses to change the billing mode once a market invoice is validated', function () {
    [$c] = bgInvoiced();

    expect(fn () => app(CommitmentWriter::class)->update($c, bgModeData($c, 'Par dossier'), admin()))
        ->toThrow(ValidationException::class, 'Cet engagement a des factures validées : son mode de facturation ne change plus.');
    expect(app(CommitmentWriter::class)->update($c, bgModeData($c, 'Global par lot'), admin())->id)->toBe($c->id);
});

it('lets the funding and the mode change again after a total credit note', function () {
    [$c, , $funding, $invoice] = bgInvoiced();
    $user = frAccountant();
    app(InvoiceValidator::class)->validate(app(CreditNotes::class)->create($user, $invoice), $user);

    app(CommitmentWriter::class)->update($c, bgModeData($c, 'Par dossier'), admin());
    app(FundingLinks::class)->detach($funding, admin());
    expect(CommitmentFundingLink::query()->where('funding_id', $funding)->exists())->toBeFalse();
});

it('lets a funding go while its market invoice is only a draft', function () {
    [, , $funding] = bgInvoiced(validate: false);

    app(FundingLinks::class)->detach($funding, admin());
    expect(CommitmentFundingLink::query()->where('funding_id', $funding)->exists())->toBeFalse();
});
