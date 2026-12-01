<?php

use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Permissions;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

it('offers an interlocuteur a new opportunity on each of his active entreprises', function () {
    $bistrot = Organisation::query()->create(['name' => 'Le Bistrot']);
    $hotel = Organisation::query()->create(['name' => 'Hôtel du Port']);
    $former = Organisation::query()->create(['name' => 'Ancien employeur']);
    $trashed = Organisation::query()->create(['name' => 'Fermée']);
    $chef = makePerson('Chef');
    affiliate($chef, $bistrot);
    affiliate($chef, $hotel);
    affiliate($chef, $former, ['ended_on' => '2025-01-31']);
    affiliate($chef, $trashed);
    $trashed->delete();

    $this->actingAs(chargeRelations())->get("/crm/people/{$chef->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.createOpportunity', false)
            ->has('opportunity_accounts', 2)
            ->where('opportunity_accounts', fn ($accounts) => collect($accounts)->pluck('name')->sort()->values()->all() === ['Hôtel du Port', 'Le Bistrot']));
});

it('offers nothing to an interlocuteur without entreprise, a particulier or a user who may not create', function () {
    $organisation = Organisation::query()->create(['name' => 'Le Bistrot']);
    $alone = makePerson('Seul');
    $particulier = makePerson('Martin', ['is_individual' => true]);
    $chef = makePerson('Chef');
    affiliate($chef, $organisation);

    $this->actingAs(chargeRelations())->get("/crm/people/{$alone->id}")
        ->assertInertia(fn (Assert $page) => $page->has('opportunity_accounts', 0));
    $this->get("/crm/people/{$particulier->id}")
        ->assertInertia(fn (Assert $page) => $page->has('opportunity_accounts', 0)->where('can.createOpportunity', true));

    $reader = userWithPermissions([Permissions::FICHES_VIEW]);
    $this->actingAs($reader)->get("/crm/people/{$chef->id}")
        ->assertInertia(fn (Assert $page) => $page->has('opportunity_accounts', 0));
});

it('pre-fills the interlocuteur as contact of the new opportunity', function () {
    $organisation = Organisation::query()->create(['name' => 'Le Bistrot']);
    $chef = makePerson('Chef');
    affiliate($chef, $organisation);
    $stranger = makePerson('Ailleurs');

    $this->actingAs(chargeRelations())->get("/crm/opportunities/create?organisation={$organisation->id}&contact={$chef->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.id', $organisation->id)
            ->where('defaults.contact_ids', [$chef->id]));

    // Someone who is not an active contact of the entreprise is ignored.
    $this->get("/crm/opportunities/create?organisation={$organisation->id}&contact={$stranger->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('defaults.contact_ids', []));
    $this->get("/crm/opportunities/create?organisation={$organisation->id}&contact=pas-un-uuid")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('defaults.contact_ids', []));
});
