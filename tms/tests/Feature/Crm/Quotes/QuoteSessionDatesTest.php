<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteLine;
use App\Modules\Crm\Quotes\QuotePdf;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

it('stores session dates on a quote line and prints them in french on the pdf', function () {
    $user = chargeRelations();
    $user->forceFill(['name' => 'Camille Martin', 'email' => 'camille.martin@example.test'])->save();
    $this->actingAs($user);
    $company = Company::factory()->default()->create(['quote_prefix' => 'CF']);
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['label' => 'HACCP', 'session_start_on' => '2027-01-12', 'session_end_on' => '2027-01-14']),
        quoteLine(['label' => 'Une journée', 'session_start_on' => '2027-02-03', 'session_end_on' => null]),
        quoteLine(['label' => 'Sans date']),
    ]))->assertSessionHasNoErrors();

    $quote = Quote::query()->sole();
    expect($quote->lines()->get()->map(fn (QuoteLine $l) => [$l->session_start_on?->toDateString(), $l->session_end_on?->toDateString()])->all())
        ->toBe([['2027-01-12', '2027-01-14'], ['2027-02-03', null], [null, null]]);

    $html = app(QuotePdf::class)->html($quote);
    expect($html)
        ->toContain('Session du 12/01/2027 au 14/01/2027')
        ->toContain('Session le 03/02/2027')
        ->toContain('Devis établi par')
        ->toContain('Camille Martin')
        ->toContain('camille.martin@example.test');

    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.session_start_on', '2027-01-12')
        ->where('quote.lines.0.session_end_on', '2027-01-14')
        ->where('quote.lines.2.session_start_on', null));

    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.lines.0.session_start_on', '2027-01-12')
        ->where('quote.lines.0.session_end_on', '2027-01-14')
        ->where('quote.issuer', ['name' => 'Camille Martin', 'email' => 'camille.martin@example.test']));
});

it('refuses an end before the start, or an end without a start, in french', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));

    $this->post('/crm/quotes', quotePayload($opportunity, $company, [
        quoteLine(['session_start_on' => '2027-01-14', 'session_end_on' => '2027-01-12']),
        quoteLine(['session_start_on' => null, 'session_end_on' => '2027-01-12']),
        quoteLine(['session_start_on' => '14/01/2027']),
    ]))->assertSessionHasErrors([
        'lines.0.session_end_on' => 'La date de fin de session doit suivre la date de début.',
        'lines.1.session_start_on' => 'Indiquez la date de début de session.',
        'lines.2.session_start_on' => 'La date doit être au format AAAA-MM-JJ.',
    ]);
    expect(Quote::query()->count())->toBe(0);
});

it('carries the session dates over to a new version', function () {
    $this->actingAs(chargeRelations());
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $quote = makeQuote($opportunity, null, [[
        'training_id' => null, 'label' => 'HACCP', 'description' => null, 'quantity' => '1.00', 'unit' => 'stagiaire',
        'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
        'session_start_on' => '2027-01-12', 'session_end_on' => '2027-01-14',
    ]]);

    $this->post("/crm/quotes/{$quote->id}/duplicate")->assertRedirect();

    $line = Quote::query()->whereKeyNot($quote->id)->sole()->lines()->sole();
    expect($line->session_start_on?->toDateString())->toBe('2027-01-12')
        ->and($line->session_end_on?->toDateString())->toBe('2027-01-14');
});

it('prints no issuer block when the creator is unknown', function () {
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $quote = makeQuote($opportunity);

    expect($quote->created_by)->toBeNull()
        ->and(app(QuotePdf::class)->html($quote))->not->toContain('Devis établi par')->not->toContain('Session du')->not->toContain('Session le');
});
