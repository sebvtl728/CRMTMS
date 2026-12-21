<?php

use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Gdpr\Anonymiser;
use App\Modules\Crm\Gdpr\PersonDataExport;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuotePdf;
use App\Modules\Crm\Quotes\QuoteRows;
use App\Modules\Crm\Quotes\QuoteWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../Support/gdpr.php';

beforeEach(function () {
    CrmServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    fakeImportDisk();
    fakeQuoteGotenberg();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', 'Europe/Paris'));
});

/** @param  list<Person>  $people */
function qbSet(Quote $quote, array $people): Quote
{
    app(QuoteWriter::class)->setBeneficiaries($quote, array_map(fn (Person $p) => $p->id, $people));

    return $quote->refresh();
}

function qbTrainee(string $lastName, string $firstName): Person
{
    return makePerson($lastName, ['first_name' => $firstName, 'email' => strtolower($lastName).'@example.test']);
}

it('stores the beneficiaries in the order chosen and prints them under the subject', function () {
    $this->actingAs(chargeRelations());
    $company = Company::factory()->default()->create();
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']), ['title' => 'Formation cuisine']);
    [$zoe, $adam] = [qbTrainee('Zeller', 'Zoé'), qbTrainee('Arnaud', 'Adam')];

    $this->post('/crm/quotes', quotePayload($opportunity, $company, null, ['beneficiary_ids' => [$zoe->id, $adam->id]]))->assertSessionHasNoErrors();

    $quote = Quote::query()->sole();
    expect(app(QuotePdf::class)->html($quote))
        ->toMatch('/Objet :<\/strong> Formation cuisine.*Bénéficiaires :<\/strong> Zoé Zeller, Adam Arnaud.*<table class="lines">/s');
    $this->get("/crm/quotes/{$quote->id}")->assertInertia(fn (Assert $page) => $page
        ->where('quote.beneficiaries', [['id' => $zoe->id, 'name' => 'Zoé Zeller'], ['id' => $adam->id, 'name' => 'Adam Arnaud']]));
    $this->get("/crm/quotes/{$quote->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('quote.beneficiaries', [['value' => $zoe->id, 'label' => 'Zoé Zeller'], ['value' => $adam->id, 'label' => 'Adam Arnaud']]));

    $this->put("/crm/quotes/{$quote->id}/edit", quotePayload($opportunity, $company, null, ['beneficiary_ids' => [$adam->id]]))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(app(QuotePdf::class)->html($quote->refresh()))->toContain('Bénéficiaire :</strong> Adam Arnaud')->not->toContain('Zeller');

    // A request without the field changes nothing; an empty list clears them.
    $this->put("/crm/quotes/{$quote->id}/edit", quotePayload($opportunity, $company))->assertRedirect();
    expect($quote->beneficiaries()->count())->toBe(1);
    $this->put("/crm/quotes/{$quote->id}/edit", quotePayload($opportunity, $company, null, ['beneficiary_ids' => []]))->assertRedirect();
    expect(app(QuotePdf::class)->html($quote->refresh()))->not->toContain('Bénéficiaire');
});

it('proposes the particulier as beneficiary, and nobody for an entreprise', function () {
    $this->actingAs(chargeRelations());
    Company::factory()->default()->create();
    $person = makePerson('Durand', ['first_name' => 'Léa', 'is_individual' => true]);
    $own = makeOpportunity($person);
    $b2b = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));

    $this->get("/crm/opportunities/{$own->id}/quotes/create")->assertInertia(fn (Assert $page) => $page
        ->where('quote.beneficiaries', [['value' => $person->id, 'label' => 'Léa Durand']]));
    $this->get("/crm/opportunities/{$b2b->id}/quotes/create")->assertInertia(fn (Assert $page) => $page->where('quote.beneficiaries', []));
});

it('refuses an unknown person or one the user does not see, but keeps one already chosen', function () {
    $company = Company::factory()->default()->create();
    $seller = userWithRole(Role::ResponsableDas);
    RoleModel::findByName(Role::ResponsableDas->value)->givePermissionTo('crm.quotes.update');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $das = crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
    followDas($seller, $das);
    $organisation = Organisation::query()->create(['name' => 'Le Bistrot']);
    $organisation->das()->sync([$das->id => ['tenant_id' => tenant()->id]]);
    $opportunity = makeOpportunity($organisation, ['das_id' => $das->id]);
    $other = Organisation::query()->create(['name' => 'Autre domaine']);
    $other->das()->sync([crmItem(ReferenceList::Das, 'Métiers supports')->id => ['tenant_id' => tenant()->id]]);
    $hidden = qbTrainee('Caché', 'Paul');
    affiliate($hidden, $other);
    $this->actingAs($seller);

    foreach ([$hidden->id, '0193b0aa-0000-7000-8000-000000000000', 'x'] as $id) {
        $this->post('/crm/quotes', quotePayload($opportunity, $company, null, ['beneficiary_ids' => [$id]]))
            ->assertSessionHasErrors(['beneficiary_ids.0' => 'Cette personne n\'existe pas ou n\'est plus disponible.']);
    }

    $quote = qbSet(makeQuote($opportunity, $company), [$hidden]);
    $this->put("/crm/quotes/{$quote->id}/edit", quotePayload($opportunity, $company, null, ['beneficiary_ids' => [$hidden->id]]))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($quote->beneficiaries()->count())->toBe(1);
});

it('carries the beneficiaries over to a new version', function () {
    $this->actingAs(chargeRelations());
    $quote = qbSet(makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']))), [qbTrainee('Zeller', 'Zoé'), qbTrainee('Arnaud', 'Adam')]);

    $this->post("/crm/quotes/{$quote->id}/duplicate")->assertRedirect();

    expect(Quote::query()->whereKeyNot($quote->id)->sole()->beneficiaries()->pluck('last_name')->all())->toBe(['Zeller', 'Arnaud']);
});

it('moves the beneficiary to the kept fiche on a merge, once per quote', function () {
    $this->actingAs(chargeRelations());
    [$keep, $drop] = [qbTrainee('Durand', 'Léa'), qbTrainee('Durant', 'Léa')];
    $opportunity = makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']));
    $both = qbSet(makeQuote($opportunity), [$keep, $drop]);
    $one = qbSet(makeQuote($opportunity), [$drop]);

    $this->post('/crm/merge/person', ['keep' => $keep->id, 'drop' => $drop->id, 'fields' => []])->assertRedirect(route('crm.people.show', $keep));

    expect($both->beneficiaries()->pluck('people.id')->all())->toBe([$keep->id])
        ->and($one->beneficiaries()->pluck('people.id')->all())->toBe([$keep->id]);
});

it('forgets an anonymised beneficiary and deletes the document naming her', function () {
    $this->actingAs(chargeRelations());
    $quote = sendableQuote();
    $trainee = qbTrainee('Zébulon', 'Anatole');
    $other = qbTrainee('Arnaud', 'Adam');
    qbSet($quote, [$trainee, $other]);
    $this->post("/crm/quotes/{$quote->id}/send", quoteMessage())->assertSessionHasNoErrors();
    $pdf = $quote->refresh()->pdf_path;
    $contact = $quote->contact_person_id;
    expect(Storage::disk(TenantStorage::DISK)->exists($pdf))->toBeTrue()
        ->and(personalTraces(['Zébulon']))->not->toBe([]);

    app(Anonymiser::class)->anonymise($trainee, 'request');

    $quote->refresh();
    expect($quote->beneficiaries()->pluck('people.id')->all())->toBe([$other->id])
        ->and($quote->pdf_path)->toBeNull()
        ->and($quote->contact_person_id)->toBe($contact)
        ->and($quote->recipient_snapshot['name'])->toBe('Le Bistrot')
        ->and(Storage::disk(TenantStorage::DISK)->exists($pdf))->toBeFalse()
        ->and(personalTraces(['Zébulon', 'Anatole']))->toBe([]);
});

it('lists the quote in her data export, her fiche and the check before a deletion, never her name in the journal', function () {
    $this->actingAs(chargeRelations());
    $trainee = qbTrainee('Zeller', 'Zoé');
    $quote = qbSet(makeQuote(makeOpportunity(Organisation::query()->create(['name' => 'Le Bistrot']))), [$trainee]);

    expect(PersonDataExport::for($trainee)['devis'])->toHaveCount(1)
        ->and(PersonDataExport::for($trainee)['devis'][0]['role'])->toBe('Bénéficiaire')
        ->and(QuoteRows::forFiche($trainee, auth()->user()))->toHaveCount(1)
        ->and(AuditLog::query()->where('auditable_type', 'quote')->where('auditable_id', $quote->id)->get()->toJson(JSON_UNESCAPED_UNICODE))
        ->not->toContain('Zeller');
});
