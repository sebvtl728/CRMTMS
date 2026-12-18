<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Sessions\Dossiers\DossierTransitions;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Public\BillingGuards;
use App\Modules\Sessions\Public\FundingUpdates;
use App\Modules\Sessions\SessionsServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/lot2a.php';

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    SessionsServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00', 'Europe/Paris'));
});

it('records the OPCO agreement on a funding under the dossier lock', function () {
    $f = l2Funding(l2Dossier(), ['amount' => '100,00', 'status' => 'requested', 'pays_directly' => false]);

    FundingUpdates::apply($f->id, ['agreement_number' => '2027-APP-1', 'amount_cents' => 650000, 'agreed' => true, 'pays_directly' => true]);

    $fresh = $f->fresh();
    expect($fresh->status)->toBe(FundingStatus::Agreed)->and($fresh->agreement_number)->toBe('2027-APP-1')
        ->and((string) $fresh->amount)->toBe('6500.00')->and($fresh->pays_directly)->toBeTrue()
        ->and($fresh->agreed_on?->toDateString())->toBe('2026-11-16');
    expect(FundingUpdates::of([$f->id])[$f->id])->toMatchArray(['status' => 'agreed', 'amount_cents' => 650000, 'agreement_number' => '2027-APP-1', 'pays_directly' => true]);
});

it('keeps the other columns and refuses what the invoicing locked', function () {
    $f = l2Funding(l2Dossier(), ['amount' => '100,00', 'status' => 'agreed', 'agreed_on' => '2026-10-01', 'pays_directly' => false, 'notes' => 'Note']);
    FundingUpdates::apply($f->id, ['agreement_number' => 'A-1']);
    expect($f->fresh()->notes)->toBe('Note')->and($f->fresh()->agreed_on?->toDateString())->toBe('2026-10-01');

    BillingGuards::register(BillingGuards::FUNDING_LOCKED, 'test', fn () => 'Facturé.');
    expect(fn () => FundingUpdates::apply($f->id, ['pays_directly' => true]))->toThrow(ValidationException::class);
});

it('refuses a cancelled dossier', function () {
    $dossier = l2Dossier();
    $f = l2Funding($dossier);
    app(DossierTransitions::class)->cancel($dossier, crmItem(ReferenceList::CancelReason, 'Demande du client')->id);

    expect(fn () => FundingUpdates::apply($f->id, ['agreement_number' => 'X']))->toThrow(UserFacingHttpException::class);
});
