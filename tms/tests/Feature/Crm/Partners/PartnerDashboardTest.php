<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Dashboard\DashboardFilters;
use App\Modules\Crm\Dashboard\Indicators;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Partners\PartnerSummary;
use App\Modules\Crm\Permissions;
use App\Modules\Crm\Public\FicheBlocks;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

function pdToday(): string
{
    return CarbonImmutable::now('Europe/Paris')->toDateString();
}

it('shows the partner margin of the month on the dashboard', function () {
    $a = partnerOffer();
    $b = partnerOffer(['direction' => 'resale', 'invoiced_by' => 'partner', 'organisation_id' => partnerOrganisation('Réseau Formation', 'reseller')->id]);
    partnerSale($a, ['performed_on' => pdToday()]);
    partnerSale($b, ['performed_on' => pdToday()]);
    partnerSale($a, ['performed_on' => CarbonImmutable::now('Europe/Paris')->subMonths(3)->toDateString()]);

    $indicator = Indicators::get('crm.partner_margin');
    expect($indicator)->not->toBeNull()->and($indicator->tab())->toBe('month')->and($indicator->permission())->toBe(Permissions::PARTNERS_VIEW);
    $value = $indicator->value(DashboardFilters::from(['preset' => 'this_month'], CarbonImmutable::now(), 'month'), direction());
    expect($value->value)->toBe(270000)->and($value->unit)->toBe('cents')
        ->and(collect($value->breakdown)->pluck('label')->all())->toContain('Réseau Formation')
        ->and($value->note)->toContain("facturés par l'organisme")->and($value->note)->toContain("1\u{202f}350");
});

it('summarises the month of partners for the home page', function () {
    partnerSale(partnerOffer(), ['performed_on' => pdToday()]);
    $summary = PartnerSummary::forMonth(direction(), CarbonImmutable::now('Europe/Paris'));
    expect($summary)->toMatchArray(['count' => 1, 'margin_cents' => 135000]);
    expect(PartnerSummary::forMonth(userWithPermissions([Permissions::FICHES_VIEW]), CarbonImmutable::now('Europe/Paris')))->toBeNull();

    $this->actingAs(direction(twoFactor: true))->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('partners.count', 1));
});

it('adds a partner block to the fiche of a partner only', function () {
    $offer = partnerOffer();
    partnerSale($offer, ['performed_on' => pdToday()]);
    $blocks = collect(FicheBlocks::for('organisation', $offer->organisation_id, direction()));
    $block = $blocks->firstWhere('key', 'crm.partner');
    expect($block)->not->toBeNull()->and($block['rows'][0]['title'])->toBe($offer->label);

    $other = Organisation::create(['name' => 'Client lambda']);
    expect(collect(FicheBlocks::for('organisation', $other->id, direction()))->firstWhere('key', 'crm.partner'))->toBeNull();
});
