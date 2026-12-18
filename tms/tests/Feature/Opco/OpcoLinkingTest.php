<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Invoices\Due;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Linking\OpcoLinker;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Sessions\Fundings\FundingStatus;
use App\Modules\Sessions\Fundings\FundingWriter;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Public\FundingUpdates;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/Support/opco.php';
require_once __DIR__.'/../Finance/Support/invoices.php';

beforeEach(function () {
    opSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
});
afterEach(fn () => HostPolicy::resolveUsing(null));

function olUser(): User
{
    return l2User([SessionsPermissions::DOSSIERS_VIEW => null, SessionsPermissions::DOSSIERS_UPDATE => null, FinancePermissions::VIEW => null]);
}

it('links automatically a dossier filed by the employer and records the agreement', function () {
    $x = opContract();
    opContract('Paul', 'Durand', '2004-01-01');
    $c = opConfig();

    $linked = app(OpcoLinker::class)->autoLink($c, ApiDossier::fromApi(opApiDossier()));

    $f = $x['funding']->fresh();
    expect($linked?->funding_id)->toBe($x['funding']->id)->and($linked->dossier_id)->toBe($x['dossier']->id)
        ->and($linked->linked_by)->toBe('auto')->and($linked->engagement_cents)->toBe(650000)
        ->and($linked->instalments()->count())->toBe(2)
        ->and($f->status)->toBe(FundingStatus::Agreed)->and((string) $f->amount)->toBe('6500.00')
        ->and($f->agreement_number)->toBe('2027-APP-1')->and($f->pays_directly)->toBeTrue();
});

it('leaves to link a dossier that matches nobody or two contracts', function () {
    opContract();
    opContract();
    expect(app(OpcoLinker::class)->autoLink(opConfig(), ApiDossier::fromApi(opApiDossier())))->toBeNull()
        ->and(OpcoDossier::query()->whereNotNull('funding_id')->count())->toBe(0);
});

it('previews without linking and stores nothing personal', function () {
    $x = opContract();
    opConfig();
    opFakeApi([opApiDossier()]);
    $f = $x['funding']->id;

    $p = $this->actingAs(olUser())->postJson("/opco/fundings/{$f}/preview", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102030405'])->assertOk()->json();

    expect($p['apprentice'])->toBe('Léa MARTIN')->and($p['matches'])->toBeTrue()->and($p['etat_label'])->toBe('Engagé')
        ->and($p['employer'])->toBe('RESTAURANT EXEMPLE')->and(OpcoDossier::query()->count())->toBe(0);

    $this->postJson("/opco/fundings/{$f}/preview", ['numero_externe' => '2027-APP-9', 'numero_deca' => '0102030405'])
        ->assertStatus(422)->assertJsonPath('errors.numero_externe.0', 'Dossier OPCO introuvable : vérifiez le numéro et le numéro DECA.');

    Http::swap(new Factory);
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/*' => Http::response('', 503)]);
    $this->postJson("/opco/fundings/{$f}/preview", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102030405'])
        ->assertStatus(503)->assertJsonPath('message', 'OPCO indisponible (HTTP 503).');
});

it('links by hand and unlinks until an invoice is transmitted', function () {
    $x = opContract();
    opConfig();
    opFakeApi([opApiDossier()]);
    $user = olUser();

    $this->actingAs($user)->post("/opco/fundings/{$x['funding']->id}/link", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102030405'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $d = OpcoDossier::query()->sole();
    expect($d->linked_by)->toBe('manual')->and($d->funding_id)->toBe($x['funding']->id);

    $this->delete("/opco/dossiers/{$d->id}/link")->assertRedirect();
    expect($d->fresh()->funding_id)->toBeNull()->and($x['funding']->fresh()->agreement_number)->toBe('2027-APP-1');

    app(OpcoLinker::class)->linkManual($user, $x['funding']->id, '2027-APP-1', '0102030405');
    OpcoInvoiceTransmission::query()->create(['invoice_id' => (string) Str::uuid7(), 'opco_dossier_id' => $d->id, 'instalment_numero' => 1, 'status' => 'sent']);
    expect(fn () => app(OpcoLinker::class)->unlink($user, $d->fresh()))
        ->toThrow(UserFacingHttpException::class, 'Une facture a déjà été transmise à l\'OPCO pour ce dossier : impossible de le délier.');
});

it('refuses to link a funding already invoiced on the dossier', function () {
    $x = opContract();
    opConfig();
    opFakeApi([opApiDossier()]);
    app(FundingUpdates::class)::apply($x['funding']->id, ['agreement_number' => 'PEC-1', 'agreed' => true, 'pays_directly' => true]);
    $invoice = Invoice::query()->create(['company_id' => $x['dossier']->company_id, 'kind' => 'invoice', 'origin' => 'dossier', 'dossier_id' => $x['dossier']->id,
        'funding_id' => $x['funding']->id, 'recipient_type' => 'organisation', 'recipient_id' => $x['opco'], 'rhythm' => 'end', 'basis' => 'realised', 'total_ht_cents' => 1000, 'total_ttc_cents' => 1000]);
    fiValidate($invoice);

    expect(fn () => app(OpcoLinker::class)->linkManual(olUser(), $x['funding']->id, '2027-APP-1', '0102030405'))
        ->toThrow(ValidationException::class, 'Ce financement a déjà une facture : faites un avoir avant de le relier à l\'OPCO.');
});

it('takes the linked funding out of the ordinary billing and keeps its funder', function () {
    $x = opContract();
    app(OpcoLinker::class)->autoLink(opConfig(), ApiDossier::fromApi(opApiDossier()));

    $due = app(Due::class)->forDossier($x['dossier']->id);
    expect(collect($due['rows'])->pluck('recipient_key')->all())->not->toContain('funding:'.$x['funding']->id);

    expect(fn () => app(FundingWriter::class)->update($x['funding']->fresh(), ['funder_organisation_id' => $x['employer']->id]))
        ->toThrow(ValidationException::class, 'Ce financement est relié au dossier OPCO n° 2027-APP-1 : déliez-le avant de changer son financeur.');
});

it('forbids linking outside the dossier scope', function () {
    $x = opContract();
    opConfig();

    $this->actingAs(l2User([SessionsPermissions::DOSSIERS_VIEW => null]))
        ->post("/opco/fundings/{$x['funding']->id}/link", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102030405'])->assertForbidden();
    $this->actingAs(l2User([]))
        ->post("/opco/fundings/{$x['funding']->id}/link", ['numero_externe' => '2027-APP-1', 'numero_deca' => '0102030405'])->assertNotFound();
});
