<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInvoiceTransmission;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\Sync\OpcoDossierStore;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/opco.php';

beforeEach(function () {
    opSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    opIssuer();
    $this->withoutVite(); // the build manifest of a worktree does not list new pages
});
afterEach(fn () => HostPolicy::resolveUsing(null));

function otAll(): User
{
    return l2User([SessionsPermissions::DOSSIERS_VIEW => null, SessionsPermissions::DOSSIERS_UPDATE => null, FinancePermissions::VIEW => null, FinancePermissions::MANAGE => null]);
}

function otCount(User $user, string $key): ?int
{
    return collect(TodoSources::for($user))->firstWhere('key', $key)['count'] ?? null;
}

/** An OPCO dossier nobody matched (n° 999, 2027-APP-9), no personal data kept. */
function otUnknown(): OpcoDossier
{
    return OpcoDossierStore::save(OpcoConfigs::for('opco_ep', null), ApiDossier::fromApi(opApiDossier([
        'cerfa.numeroInterne' => '999', 'cerfa.numeroExterne' => '2027-APP-9', 'cerfa.etat' => 'EN_COURS_INSTRUCTION'])));
}

it('counts the OPCO items to handle within the user scope', function () {
    ibLinked();
    opContract('Paul', 'Durand', '2004-01-01');
    otUnknown();
    $d = OpcoDossier::query()->whereNotNull('funding_id')->sole();
    OpcoInvoiceTransmission::query()->create(['invoice_id' => (string) Str::uuid7(), 'opco_dossier_id' => $d->id, 'instalment_numero' => 2, 'status' => 'failed', 'error' => 'Refus']);
    $user = otAll();

    expect(otCount($user, 'opco.to_link'))->toBe(2)
        ->and(otCount($user, 'opco.open_instalments'))->toBe(1)
        ->and(otCount($user, 'opco.invoice_issues'))->toBe(1)
        ->and(otCount($user, 'opco.dossier_issues'))->toBe(0);

    $d->update(['etat' => 'REFUSE']);
    expect(otCount($user, 'opco.dossier_issues'))->toBe(1);

    $own = l2User([SessionsPermissions::DOSSIERS_VIEW => AccessScope::Own, SessionsPermissions::DOSSIERS_UPDATE => AccessScope::Own,
        FinancePermissions::VIEW => AccessScope::Own, FinancePermissions::MANAGE => AccessScope::Own]);
    expect(otCount($own, 'opco.to_link'))->toBe(1)->and(otCount($own, 'opco.open_instalments'))->toBe(0)
        ->and(otCount($own, 'opco.invoice_issues'))->toBe(0)->and(otCount($own, 'opco.dossier_issues'))->toBe(0);
});

it('warns 30 days before the CFA key expires, then when it is refused', function () {
    $c = opConfig();
    $admin = l2User([CorePermissions::CONNECTORS_MANAGE => null]);
    OpcoConfigs::connection($c)->update(['cfa_key_expires_on' => '2027-03-01']);
    expect(otCount($admin, 'opco.configuration'))->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Europe/Paris'));
    expect(otCount($admin, 'opco.configuration'))->toBe(1);

    OpcoConfigs::connection($c)->update(['cfa_key_expires_on' => '2028-03-01', 'last_error' => 'Clé CFA refusée', 'last_error_at' => now()]);
    expect(otCount($admin, 'opco.configuration'))->toBe(1)
        ->and(collect(TodoSources::for($admin))->firstWhere('key', 'opco.configuration')['url'])->toBe('/admin/connectors');
});

it('lists what is left to link without any personal data of the unknown OPCO dossiers', function () {
    $x = opContract();
    opConfig();
    otUnknown();

    $page = $this->actingAs(otAll())->get('/opco/a-relier')->assertOk();
    $props = $page->viewData('page')['props'];

    expect($page->viewData('page')['component'])->toBe('opco/to-link')
        ->and($props['fundings'][0]['apprentice'])->toBe('Léa Martin')->and($props['fundings'][0]['employer'])->toBe('Restaurant Exemple')
        ->and($props['fundings'][0]['dossier_url'])->toBe('/dossiers/'.$x['dossier']->id)
        ->and($props['unknown'][0])->toBe(['id' => $props['unknown'][0]['id'], 'connector' => 'OPCO EP (API Convergence)', 'numero_externe' => '2027-APP-9',
            'numero_deca' => '0102030405', 'etat_label' => 'En cours d\'instruction'])
        ->and($props['instalments'])->toBeNull();

    $this->actingAs(l2User([SessionsPermissions::DOSSIERS_VIEW => null]))->get('/opco/a-relier')->assertForbidden();
});

it('runs a fixed number of queries for the list', function () {
    opContract();
    opConfig();
    $user = otAll();
    $count = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get('/opco/a-relier?echeances=1')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count();
    $few = $count();
    foreach (range(1, 6) as $n) {
        opContract("Prénom{$n}", "Nom{$n}", '2004-01-0'.$n);
        otUnknown()->update(['numero_interne' => "U{$n}"]);
    }

    expect($count())->toBe($few);
});
