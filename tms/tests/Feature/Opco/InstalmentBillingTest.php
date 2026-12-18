<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\CompanyEstablishment;
use App\Modules\Core\Companies\VatRegime;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceValidator;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Billing\InstalmentStatus;
use App\Modules\Opco\Billing\OpcoInstalmentBilling;
use App\Modules\Opco\Linking\OpcoLinker;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/opco.php';
require_once __DIR__.'/../Finance/Support/invoices.php';

beforeEach(function () {
    opSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    $company = Company::factory()->create(['is_default' => true, 'siret' => '12345678900011', 'vat_regime' => VatRegime::Exempt]);
    CompanyEstablishment::query()->create(['company_id' => $company->id, 'label' => 'Mayenne', 'siret' => '98765432400019']);
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/**
 * A linked OPCO dossier with two instalments: n° 1 opened on 2027-01-05
 * (2 500 €, of which $rqth € RQTH), n° 2 opening on 2027-07-01.
 */
function ibLinked(float $total = 2500, float $rqth = 0, float $pedagogy = 0, string $siret = '98765432400019', string $codification = ''): OpcoInstalment
{
    opContract();
    $api = opApiDossier();
    $base = $api['echeances'][0];
    $api['echeances'] = [
        [...$base, 'numero' => 1, 'dateOuverture' => '2027-01-05T00:00:00+01:00', 'dateDebut' => '2027-01-04', 'dateFin' => '2027-06-30',
            'montantTotal' => $total, 'dontMajorationRqth' => $rqth, 'dontMontantPedagogie' => $pedagogy, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => $siret, 'codification' => $codification],
        [...$base, 'numero' => 2, 'dateOuverture' => '2027-07-01T00:00:00+02:00', 'dateDebut' => '2027-07-01', 'dateFin' => '2027-12-31',
            'montantTotal' => 4000, 'dontMajorationRqth' => 0, 'dontMontantPedagogie' => 4000, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => $siret, 'codification' => 'E2'],
    ];
    app(OpcoLinker::class)->autoLink(opConfig(), ApiDossier::fromApi($api));

    return OpcoInstalment::query()->where('numero', 1)->sole();
}

it('drafts the opened instalment with the OPCO amounts and the issuing establishment', function () {
    $i = ibLinked(2500, 300, 2200);
    expect(OpcoInstalmentBilling::status($i))->toBe(InstalmentStatus::OPEN);

    $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);

    $invoice = Invoice::query()->with('lines')->findOrFail($r['id']);
    $d = OpcoDossier::query()->sole();
    expect($invoice->draft_key)->toBe('opco:'.$d->id.':1')->and($invoice->recipient_type)->toBe('organisation')
        ->and($invoice->total_ttc_cents)->toBe(250000)
        ->and($invoice->lines->pluck('total_ht_cents', 'match_key')->all())->toBe(['opco:PEDAGOGIE' => 220000, 'opco:MAJORATION_RQTH' => 30000])
        ->and($invoice->lines->first()->label)->toBe('Pédagogie')
        ->and($invoice->lines->first()->description)->toBe('Dossier OPCO 2027-APP-1 (DECA 0102030405), échéance 1 du 04/01/2027 au 30/06/2027 — Établissement Mayenne, SIRET 98765432400019')
        ->and($invoice->period_from->toDateString())->toBe('2027-01-04')
        ->and(OpcoInstalmentBilling::status($i->fresh()))->toBe(InstalmentStatus::DRAFTED);
});

it('bills the total minus the RQTH as pedagogy when the pedagogy share is zero', function () {
    $i = ibLinked(1000.5, 0, 0);
    $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);

    expect(Invoice::query()->findOrFail($r['id'])->lines()->pluck('total_ht_cents', 'match_key')->all())->toBe(['opco:PEDAGOGIE' => 100050]);
});

it('drafts an instalment whose codification is empty', function () {
    $i = ibLinked(codification: '');
    $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);

    expect(Invoice::query()->findOrFail($r['id'])->draft_key)->toBe('opco:'.$i->opco_dossier_id.':1');
});

it('blocks the draft of an unknown SIRET with the French message', function () {
    $i = ibLinked(siret: '11122233300044');

    expect(fn () => app(OpcoInstalmentBilling::class)->draft(fiManager(), $i))
        ->toThrow(ValidationException::class, 'SIRET 11122233300044 inconnu : ajoutez l\'établissement dans Administration › Sociétés');
    expect(Invoice::query()->count())->toBe(0);
});

it('refuses a draft whose VAT would change the OPCO amount', function () {
    $i = ibLinked();
    Company::query()->update(['vat_regime' => VatRegime::Subject]);

    expect(fn () => app(OpcoInstalmentBilling::class)->draft(fiManager(), $i))
        ->toThrow(ValidationException::class, 'La TVA de l\'organisme changerait le montant donné par l\'OPCO : vérifiez le régime de TVA de la société.');
    expect(Invoice::query()->count())->toBe(0);
});

it('creates the draft once by the synchronisation, never again after a deletion', function () {
    $i = ibLinked();
    $billing = app(OpcoInstalmentBilling::class);

    $billing->autoDraft($i);
    $billing->autoDraft($i->fresh());
    expect(Invoice::query()->count())->toBe(1)->and($i->fresh()->auto_drafted_at)->not->toBeNull();

    Invoice::query()->delete();
    $billing->autoDraft($i->fresh());
    expect(Invoice::query()->count())->toBe(0);

    $next = OpcoInstalment::query()->where('numero', 2)->sole();
    $billing->autoDraft($next);
    expect(Invoice::query()->count())->toBe(0)->and($next->fresh()->auto_drafted_at)->toBeNull();
});

it('refuses at validation an instalment whose amount changed at the OPCO', function () {
    $i = ibLinked();
    $r = app(OpcoInstalmentBilling::class)->draft(fiManager(), $i);
    $i->update(['total_cents' => 260000]);

    expect(fn () => app(InvoiceValidator::class)->validate(Invoice::query()->findOrFail($r['id']), fiManager()))
        ->toThrow(UserFacingHttpException::class, 'Le montant de l\'échéance a changé à l\'OPCO : supprimez ce brouillon et recréez-le.');
});

it('lets the user mark an instalment billed on the portal', function () {
    $i = ibLinked();
    $user = l2User([SessionsPermissions::DOSSIERS_VIEW => null, FinancePermissions::VIEW => null, FinancePermissions::MANAGE => null]);

    $this->actingAs($user)->post("/opco/instalments/{$i->id}/portal")->assertRedirect();
    expect(OpcoInstalmentBilling::status($i->fresh()))->toBe(InstalmentStatus::PORTAL);
    $this->delete("/opco/instalments/{$i->id}/portal")->assertRedirect();
    expect(OpcoInstalmentBilling::status($i->fresh()))->toBe(InstalmentStatus::OPEN);

    $this->post("/opco/instalments/{$i->id}/draft")->assertRedirect();
    expect(Invoice::query()->count())->toBe(1);
    $this->post("/opco/instalments/{$i->id}/portal")->assertSessionHasErrors(['instalment' => 'Une facture Octopus existe déjà pour cette échéance.']);

    $this->actingAs(l2User([]))->post("/opco/instalments/{$i->id}/portal")->assertNotFound();
});
