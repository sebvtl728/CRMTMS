<?php

use App\Modules\Catalogue\Brochures;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Platform\Demo\DemoData;
use App\Modules\Core\Platform\TenantProvisioner;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Activities\Activity;
use App\Modules\Crm\Affiliations\Affiliation;
use App\Modules\Crm\Opportunities\Opportunity;
use App\Modules\Crm\Opportunities\OpportunityStage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['tms.sandbox' => true, 'tms.demo_password' => null, 'tms.demo_totp_secret' => null]);
    fakeImportDisk();
    fakeQuoteGotenberg();
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Europe/Paris'));
    tenant();
});

const DEMO_KEYS = ['admin', 'direction', 'commercial', 'charge', 'assistant', 'responsable_das', 'formateur', 'custom'];

/** Runs the seeder and returns [exit code, output]. */
function demoSeed(array $options = []): array
{
    $code = Artisan::call('tms:demo:seed', $options);

    return [$code, Artisan::output()];
}

/** The password printed once by the seeder (no TMS_DEMO_PASSWORD). */
function printedDemoPassword(string $output): string
{
    expect(preg_match('/Mot de passe des comptes de démonstration[^:]*: (\S+)/u', $output, $m))->toBe(1);

    return $m[1];
}

it('refuses outside a sandbox', function () {
    config(['tms.sandbox' => false]);

    [$code, $output] = demoSeed();

    expect($code)->toBe(1)
        ->and($output)->toContain('Refusé : cette instance n\'est pas un bac à sable.')
        ->and(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(0)
        ->and(Organisation::query()->count())->toBe(0);
});

it('creates one account per system role and a custom role', function () {
    config(['tms.demo_password' => 'mot-de-passe-de-demo', 'tms.demo_totp_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP']);

    [$code, $output] = demoSeed();

    expect($code)->toBe(0)->and($output)->not->toContain('mot-de-passe-de-demo');
    $roles = [
        'admin' => Role::AdminOrganisme, 'direction' => Role::Direction, 'commercial' => Role::Commercial,
        'charge' => Role::ChargeRelations, 'assistant' => Role::Assistant, 'responsable_das' => Role::ResponsableDas,
        'formateur' => Role::Formateur,
    ];
    foreach (DEMO_KEYS as $key) {
        $user = User::query()->where('email', "{$key}@demo.test")->sole();
        expect($user->isActive())->toBeTrue()
            ->and(Hash::check('mot-de-passe-de-demo', (string) $user->password))->toBeTrue();
        if (isset($roles[$key])) {
            expect($user->role()?->name)->toBe($roles[$key]->value);
        }
        expect($user->hasTwoFactorEnabled())->toBe(in_array($key, ['admin', 'direction'], true));
    }
    $admin = User::query()->where('email', 'admin@demo.test')->sole();
    expect($admin->two_factor_secret)->toBe('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

    $custom = User::query()->where('email', 'custom@demo.test')->sole()->role();
    expect($custom)->toBeInstanceOf(RoleModel::class)
        ->and($custom->system)->toBeFalse()
        ->and($custom->label())->toBe('Chargé d\'accueil')
        ->and($custom->hasPermissionTo('crm.fiches.view'))->toBeTrue();
    expect(Company::query()->count())->toBeGreaterThanOrEqual(2)
        ->and(Company::query()->where('is_default', true)->count())->toBe(1);
});

it('warns when no TOTP secret is given and leaves the 2FA accounts without it', function () {
    [, $output] = demoSeed();

    expect($output)->toContain('Comptes admin et direction sans 2FA : définissez TMS_DEMO_TOTP_SECRET.')
        ->and(User::query()->where('email', 'admin@demo.test')->sole()->hasTwoFactorEnabled())->toBeFalse();
});

it('fills the CRM and the catalogue through their services', function () {
    [$code, $output] = demoSeed();
    expect($code)->toBe(0, $output);

    // Catalogue: 5 trainings, 1 brochure with its PDF.
    expect(app(Trainings::class)->options())->toHaveCount(5)
        ->and(app(Brochures::class)->options())->toHaveCount(1);

    // CRM: fiches, interlocuteurs, opportunities spread over the pipeline, quotes, actions.
    expect(Organisation::query()->count())->toBe(8)
        // 12 interlocuteurs (the formateur account's trainer record is a person too, made by Sessions).
        ->and(Affiliation::query()->count())->toBe(12)
        ->and(Person::query()->whereIn('id', Affiliation::query()->select('person_id'))->count())->toBe(12);
    $first = Organisation::query()->orderBy('name')->firstOrFail();
    expect(app(Fiches::class)->organisation($first->id))->not->toBeNull();

    expect(Opportunity::query()->count())->toBe(6);
    $outcomes = Opportunity::query()->get()->map(fn (Opportunity $o) => OpportunityStage::outcome(ReferenceItem::query()->findOrFail($o->stage_id)))->countBy()->all();
    expect($outcomes['won'] ?? 0)->toBe(1)->and($outcomes['lost'] ?? 0)->toBe(1)
        ->and(Opportunity::query()->distinct()->count('stage_id'))->toBeGreaterThanOrEqual(5);

    expect(Quote::query()->get()->map(fn (Quote $q) => $q->status)->sortBy(fn (QuoteStatus $s) => $s->value)->values()->all())
        ->toBe([QuoteStatus::Accepted, QuoteStatus::Draft, QuoteStatus::Sent])
        ->and(Quote::query()->whereHas('lines', fn ($q) => $q->whereNotNull('training_id'))->count())->toBe(3);

    expect(Activity::query()->count())->toBe(8);
    $weekStart = CarbonImmutable::now('Europe/Paris')->startOfWeek();
    $meetings = Activity::query()->whereBetween('due_at', [$weekStart, $weekStart->endOfWeek()])->get()
        ->filter(fn (Activity $a) => (ReferenceItem::query()->findOrFail($a->type_id)->meta['planning'] ?? null) === 'meeting');
    expect($meetings)->toHaveCount(2);
});

it('says when the PDF engine is missing and keeps the quotes as drafts', function () {
    config(['documents.gotenberg_url' => 'http://absent:3000']);
    Http::fake(['absent:3000/*' => Http::response('indisponible', 503)]);

    [$code, $output] = demoSeed();

    expect($code)->toBe(0, $output)
        ->and($output)->toContain('moteur PDF indisponible')
        ->and(Quote::query()->count())->toBe(3)
        ->and(Quote::query()->where('status', QuoteStatus::Draft)->count())->toBe(3);
});

it('is idempotent', function () {
    demoSeed();
    $organisations = Organisation::query()->count();

    [$code, $output] = demoSeed();

    expect($code)->toBe(0)
        ->and($output)->toContain('Jeu de démonstration déjà présent.')
        ->and(Organisation::query()->count())->toBe($organisations)
        ->and(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(8);
});

it('never stores a fixed password', function () {
    $default = tenant();
    [$other] = app(TenantProvisioner::class)->create('Autre organisme', 'autre-demo');

    [$codeA, $outputA] = demoSeed(['--tenant' => $default->slug]);
    [$codeB, $outputB] = demoSeed(['--tenant' => 'autre-demo']);
    expect($codeA)->toBe(0, $outputA)->and($codeB)->toBe(0, $outputB);
    $passwordA = printedDemoPassword($outputA);
    $passwordB = printedDemoPassword($outputB);
    expect(mb_strlen($passwordA))->toBeGreaterThanOrEqual(12)
        ->and($passwordA)->not->toBe($passwordB)
        ->and(substr_count($outputA, $passwordA))->toBe(1);

    $hashIn = fn (Tenant $t): string => (string) app(TenantContext::class)->run($t, fn () => User::query()->where('email', 'commercial@demo.test')->sole()->password);
    expect(Hash::check($passwordA, $hashIn($default)))->toBeTrue()
        ->and(Hash::check($passwordB, $hashIn($default)))->toBeFalse()
        ->and(Hash::check($passwordB, $hashIn($other)))->toBeTrue()
        ->and($hashIn($default))->not->toBe($hashIn($other));
});

it('asks which organisme when there are several and none is given', function () {
    app(TenantProvisioner::class)->create('Autre organisme', 'autre-demo');

    [$code, $output] = demoSeed();

    expect($code)->toBe(1)->and($output)->toContain('--tenant');
});

it('runs Core first and each contributor after those it waits for', function () {
    $order = DemoData::order();

    expect($order[0])->toBe('core')
        ->and(array_search('catalogue', $order, true))->toBeLessThan(array_search('crm', $order, true));
});

it('respects module boundaries: the Core registry names no module', function () {
    foreach (glob(app_path('Modules/Core/Platform/Demo/*.php')) ?: [] as $file) {
        expect(file_get_contents($file))->not->toMatch('/App\\\\Modules\\\\(?!Core\\\\)\w+/');
    }
    expect(glob(app_path('Modules/Core/Platform/Demo/*.php')))->not->toBeEmpty();
});
