<?php

use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\RoleSeeder;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Guide\GuideSection;
use App\Modules\Core\Guide\UserGuide;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantDomain;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Import\FieldMap;
use App\Modules\Crm\Import\ImportBatch;
use App\Modules\Crm\Import\ImportTarget;
use App\Modules\Crm\Import\ImportUploads;
use App\Modules\Crm\Import\RunImport;
use App\Modules\Crm\Import\SimulationReport;
use App\Modules\Crm\Import\Simulator;
use App\Modules\Crm\Import\ValueMapper;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteWriter;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\PermissionRegistrar;
use Tests\RefreshDatabaseAsOwner;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabaseAsOwner::class)
    // TMS_TEST_NOW=2026-12-02 runs the suite « as if » on that day (a test that travels itself wins): finds the tests
    // that would break when the real date moves.
    ->beforeEach(function () {
        if (is_string($now = getenv('TMS_TEST_NOW')) && $now !== '') {
            $this->travelTo(CarbonImmutable::parse($now.' 10:00', 'Europe/Paris'));
        }
    })
    ->in('Feature', 'Unit', 'Arch');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Sets the tenant context for the test body (default tenant when null) and
 * returns the tenant. Requests restore it afterwards (Tests\TestCase::call).
 */
function inTenant(?Tenant $tenant = null): Tenant
{
    $tenant ??= Tenant::query()->where('slug', config('tms.default_tenant'))->sole();
    app(TenantContext::class)->set($tenant);

    return $tenant;
}

/**
 * A tenant reachable on $host (multi mode).
 */
function tenantOnHost(string $host): Tenant
{
    $tenant = Tenant::factory()->create();
    TenantDomain::factory()->for($tenant)->create(['host' => $host]);

    return $tenant;
}

/**
 * Creates a user inside $tenant without changing the current context.
 *
 * @param  array<string, mixed>  $attributes
 */
function userIn(Tenant $tenant, array $attributes = []): User
{
    return app(TenantContext::class)
        ->run($tenant, fn () => User::factory()->create($attributes));
}

/**
 * The tenant the test body acts for: the current context, or the default
 * tenant (which then becomes the context).
 */
function tenant(): Tenant
{
    return app(TenantContext::class)->current() ?? inTenant();
}

/**
 * A user of the current tenant (see tenant()) holding $role. Without
 * two-factor authentication unless $twoFactor (then confirmed, with a secret
 * and 8 recovery codes).
 */
function userWithRole(Role $role, bool $twoFactor = false): User
{
    tenant();
    $factory = User::factory()->withRole($role);

    return ($twoFactor ? $factory->withTwoFactor() : $factory)->create();
}

function admin(bool $twoFactor = false): User
{
    return userWithRole(Role::AdminOrganisme, $twoFactor);
}

function direction(bool $twoFactor = false): User
{
    return userWithRole(Role::Direction, $twoFactor);
}

/**
 * A user working on the CRM and the sessions: the Chargé de relations keeps
 * the rights the former « Commercial » had (now « Admin (bureau) », the
 * direction's rights).
 */
function chargeRelations(bool $twoFactor = false): User
{
    return userWithRole(Role::ChargeRelations, $twoFactor);
}

function assistant(bool $twoFactor = false): User
{
    return userWithRole(Role::Assistant, $twoFactor);
}

/**
 * A user of the current tenant whose only role is a custom one holding
 * exactly $permissions (a role created directly, as an administrator would
 * from « Rôles et droits »).
 *
 * @param  list<string>  $permissions
 */
function userWithPermissions(array $permissions): User
{
    tenant();
    $role = RoleModel::create(['name' => 'custom_'.Str::uuid7(), 'guard_name' => RoleSeeder::GUARD]);
    $role->givePermissionTo($permissions);
    $user = User::factory()->create();
    $user->syncRoles([$role]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

/**
 * Current TOTP code of a user with a two-factor secret.
 */
function totp(User $user, ?int $timestamp = null): string
{
    $google2fa = new Google2FA;

    return $timestamp === null
        ? $google2fa->getCurrentOtp((string) $user->two_factor_secret)
        : $google2fa->oathTotp((string) $user->two_factor_secret, intdiv($timestamp, 30));
}

/*
|--------------------------------------------------------------------------
| CRM helpers (people and affiliations tests)
|--------------------------------------------------------------------------
*/

function crmItem(ReferenceList $list, string $label): ReferenceItem
{
    return ReferenceItem::query()->where('list', $list)->where('label', $label)->firstOrFail();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makePerson(string $lastName, array $attributes = []): Person
{
    return Person::query()->create(['last_name' => $lastName, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function affiliate(Person $person, Organisation $organisation, array $attributes = []): Affiliation
{
    return Affiliation::query()->create(['person_id' => $person->id, 'organisation_id' => $organisation->id, ...$attributes]);
}

function followDas(User $user, ReferenceItem $das): void
{
    DB::table('user_das')->insert(['tenant_id' => tenant()->id, 'user_id' => $user->id, 'das_id' => $das->id]);
}

/*
|--------------------------------------------------------------------------
| CRM import helpers
|--------------------------------------------------------------------------
*/

/**
 * Path of a fixture file, or of a temporary file holding $content.
 */
function importSource(string $fixtureOrContent, string $extension = 'csv'): string
{
    $fixture = base_path('tests/Fixtures/imports/'.$fixtureOrContent);
    if (! str_contains($fixtureOrContent, "\n") && is_file($fixture)) {
        return $fixture;
    }
    $path = tempnam(sys_get_temp_dir(), 'imp').'.'.$extension;
    file_put_contents($path, $fixtureOrContent);

    return $path;
}

/**
 * An uploaded batch for the authenticated user.
 *
 * @param  array<string, mixed>  $options
 */
function uploadImport(string $fixtureOrContent, ImportTarget $target, array $options = [], ?string $name = null): ImportBatch
{
    $path = importSource($fixtureOrContent);
    $name ??= is_file(base_path('tests/Fixtures/imports/'.$fixtureOrContent)) ? $fixtureOrContent : 'fichier.csv';
    $user = auth()->user();
    assert($user instanceof User);

    return app(ImportUploads::class)->store($user, $path, $name, $target, $options);
}

/**
 * Simulates with the proposed mapping (overridden by $map entries).
 *
 * @param  array<string, string|null>  $map  column => field
 * @param  array<string, array<string, string>>  $values
 */
function simulateImport(ImportBatch $batch, array $map = [], array $values = []): SimulationReport
{
    $guess = FieldMap::guess($batch->target, $batch->reader()->headers())->toArray();
    $fieldMap = FieldMap::fromArray($batch->target, array_merge($guess, $map));

    return app(Simulator::class)->run($batch, $fieldMap, new ValueMapper($values));
}

/**
 * Uploads, simulates and runs (sync queue); returns the refreshed batch.
 *
 * @param  array<string, mixed>  $options
 * @param  array<string, string|null>  $map
 * @param  array<string, array<string, string>>  $values
 */
function runImport(string $fixtureOrContent, ImportTarget $target, array $options = [], array $map = [], array $values = []): ImportBatch
{
    $batch = uploadImport($fixtureOrContent, $target, $options);
    simulateImport($batch, $map, $values);
    RunImport::dispatch($batch->id);

    return $batch->refresh();
}

/**
 * @return list<string> messages of the import row at $line
 */
function rowMessages(ImportBatch $batch, int $line): array
{
    $row = $batch->rows()->where('line', $line)->firstOrFail();

    return array_map(fn (array $m) => $m['text'], $row->messages);
}

/**
 * A private disk « local » in the container's own temporary directory: the
 * default fake lives on the host-mounted storage/, where a file just written
 * is now and then not yet readable (Colima file sharing), which made the
 * import tests flaky.
 */
function fakeImportDisk(): void
{
    $root = sys_get_temp_dir().'/tms-test-disk-'.getmypid();
    (new Filesystem)->deleteDirectory($root);
    Storage::set('local', Storage::createLocalDriver(['root' => $root, 'throw' => false]));
}

/*
|--------------------------------------------------------------------------
| CRM pipeline helpers (opportunities tests)
|--------------------------------------------------------------------------
*/

function pipelineStage(string $label): ReferenceItem
{
    return crmItem(ReferenceList::PipelineStage, $label);
}

/**
 * An opportunity created through the model (stage « Nouveau », DAS
 * « Hôtellerie-restauration » by default), with its first history row.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeOpportunity(Organisation|Person $account, array $attributes = []): Opportunity
{
    return app(OpportunityStage::class)->create([
        $account instanceof Organisation ? 'organisation_id' : 'person_id' => $account->id,
        'title' => 'Formation HACCP',
        'das_id' => crmItem(ReferenceList::Das, 'Hôtellerie-restauration')->id,
        'stage_id' => pipelineStage('Nouveau')->id,
        ...$attributes,
    ]);
}

/*
|--------------------------------------------------------------------------
| CRM quote helpers
|--------------------------------------------------------------------------
*/

/**
 * A line of a quote as the form posts it (French typing).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quoteLine(array $overrides = []): array
{
    return [
        'training_id' => null,
        'label' => 'Formation HACCP',
        'description' => null,
        'quantity' => '1',
        'unit' => 'stagiaire',
        'unit_price' => '1 000,00',
        'discount_percent' => '0',
        'vat_rate' => '20',
        ...$overrides,
    ];
}

/**
 * @param  list<array<string, mixed>>|null  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quotePayload(Opportunity $opportunity, Company $company, ?array $lines = null, array $overrides = []): array
{
    return [
        'opportunity_id' => $opportunity->id,
        'company_id' => $company->id,
        'contact_person_id' => null,
        'issued_on' => now('Europe/Paris')->toDateString(),
        'valid_until' => now('Europe/Paris')->addDays(30)->toDateString(),
        'notes' => null,
        'lines' => $lines ?? [quoteLine()],
        ...$overrides,
    ];
}

/**
 * A draft quote written through QuoteWriter (number, totals), one line of
 * 1 000,00 € HT by default.
 *
 * @param  list<array<string, mixed>>|null  $lines  normalised lines (« 1000.00 »)
 */
function makeQuote(Opportunity $opportunity, ?Company $company = null, ?array $lines = null): Quote
{
    $company ??= Company::query()->where('is_default', true)->first() ?? Company::factory()->default()->create();

    return app(QuoteWriter::class)->create($opportunity, $company, [
        'contact_person_id' => null,
        'issued_on' => now('Europe/Paris')->toDateString(),
        'valid_until' => now('Europe/Paris')->addDays(30)->toDateString(),
        'notes' => null,
        'lines' => $lines ?? [[
            'training_id' => null, 'label' => 'Formation HACCP', 'description' => null, 'quantity' => '1.00',
            'unit' => 'stagiaire', 'unit_price' => '1000.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
        ]],
    ]);
}

/**
 * Gotenberg answers a recognisable PDF (« %PDF-1.7 devis N », N = call).
 */
function fakeQuoteGotenberg(): void
{
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $calls = 0;
    Http::fake(['gotenberg:3000/*' => function () use (&$calls) {
        $calls++;

        return Http::response("%PDF-1.7 devis {$calls}", 200, ['Content-Type' => 'application/pdf']);
    }]);
}

/**
 * A draft quote ready to send: company « CAP FORMATION » (prefix CF), the
 * entreprise « Le Bistrot » and its interlocutrice Léa Durand (e-mail) as
 * recipient, the opportunity at $stage.
 */
function sendableQuote(string $stage = 'Nouveau', ?string $email = 'lea.durand@example.test'): Quote
{
    $company = Company::query()->where('is_default', true)->first()
        ?? Company::factory()->default()->create(['name' => 'CAP FORMATION', 'quote_prefix' => 'CF']);
    $organisation = Organisation::query()->create(['name' => 'Le Bistrot', 'city' => 'Annecy']);
    $contact = makePerson('Durand', ['first_name' => 'Léa', 'email' => $email]);
    affiliate($contact, $organisation);
    $opportunity = makeOpportunity($organisation, ['stage_id' => pipelineStage($stage)->id]);

    $quote = makeQuote($opportunity, $company);
    $quote->forceFill(['contact_person_id' => $contact->id])->save();

    return $quote->refresh();
}

/**
 * The fields of the « Envoyer le devis » window.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quoteMessage(array $overrides = []): array
{
    return [
        'to' => 'lea.durand@example.test',
        'cc' => [],
        'subject' => 'Votre devis',
        'body' => "Bonjour,\n\nVoici notre devis.",
        ...$overrides,
    ];
}

/*
|--------------------------------------------------------------------------
| Online signature helpers
|--------------------------------------------------------------------------
*/

/** A drawn signature as the signature page sends it: a PNG data URI (a line on a transparent canvas, or blank). */
function sigDrawing(bool $blank = false, int $width = 600, int $height = 200): string
{
    $image = imagecreatetruecolor($width, $height);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    if (! $blank) {
        imagesetthickness($image, 3);
        imageline($image, 20, 150, 280, 40, imagecolorallocate($image, 20, 30, 60));
        imageline($image, 280, 40, 560, 160, imagecolorallocate($image, 20, 30, 60));
    }
    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/*
|--------------------------------------------------------------------------
| User guide helpers
|--------------------------------------------------------------------------
*/

/**
 * Takes the real guide sections out of the registry, for a test that reads
 * its own fake sections only; give the result back to restoreGuideSections().
 *
 * @return list<GuideSection>
 */
function withoutGuideSections(): array
{
    $sections = UserGuide::sections();
    foreach ($sections as $section) {
        UserGuide::forget($section->key);
    }

    return $sections;
}

/** @param  list<GuideSection>  $sections  the real sections, in their order */
function restoreGuideSections(array $sections): void
{
    foreach ($sections as $section) {
        UserGuide::register($section);
    }
}

/**
 * A JSON example of the OPCO API (tests/Fixtures/opco/<name>.json, built from
 * the examples of the specification 3.0.4, fictitious names only).
 *
 * @return array<string, mixed>
 */
function opcoFixture(string $name): array
{
    return json_decode((string) file_get_contents(__DIR__.'/Fixtures/opco/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
}

/*
|--------------------------------------------------------------------------
| Partners helpers (CRM › Partenaires)
|--------------------------------------------------------------------------
*/

/** An entreprise holding the partner role of $kind (subcontractor | reseller); the references must be seeded. */
function partnerOrganisation(string $name = 'Partenaire', string $kind = 'subcontractor'): App\Modules\Crm\Organisations\Organisation
{
    $org = App\Modules\Crm\Organisations\Organisation::create(['name' => $name]);
    $type = App\Modules\Core\References\ReferenceItem::query()->where('list', App\Modules\Core\References\ReferenceList::OrganisationType)
        ->where('meta->partner', $kind)->firstOrFail();
    $org->types()->attach($type->id, ['tenant_id' => tenant()->id]);

    return $org;
}

/**
 * A partner offer (1 800 € per day, 25 % by default).
 *
 * @param  array<string, mixed>  $attributes
 */
function partnerOffer(array $attributes = []): App\Modules\Crm\Partners\PartnerOffer
{
    $unit = App\Modules\Core\References\ReferenceItem::query()->where('list', App\Modules\Core\References\ReferenceList::PartnerUnit)->orderBy('position')->firstOrFail();

    return App\Modules\Crm\Partners\PartnerOffer::create([
        'organisation_id' => $attributes['organisation_id'] ?? partnerOrganisation()->id,
        'direction' => 'subcontracting', 'invoiced_by' => 'us', 'label' => 'Formation partenaire',
        'unit_id' => $unit->id, 'unit_price_cents' => 180000, 'share_mode' => 'percent', 'share_rate_bp' => 2500,
        ...$attributes,
    ]);
}

/**
 * A sale of $offer (copied values), on 2026-12-10 by default.
 *
 * @param  array<string, mixed>  $attributes
 */
function partnerSale(App\Modules\Crm\Partners\PartnerOffer $offer, array $attributes = []): App\Modules\Crm\Partners\PartnerSale
{
    return App\Modules\Crm\Partners\PartnerSale::create([
        'partner_offer_id' => $offer->id, 'direction' => $offer->direction, 'invoiced_by' => $offer->invoiced_by,
        'das_id' => $offer->das_id, 'performed_on' => '2026-12-10', 'quantity' => '1',
        'unit_price_cents' => $offer->unit_price_cents, 'share_mode' => $offer->share_mode,
        'share_amount_cents' => $offer->share_amount_cents, 'share_rate_bp' => $offer->share_rate_bp, 'fees_cents' => 0,
        ...$attributes,
    ]);
}
