<?php

use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Finance\Permissions as FinancePermissions;
use App\Modules\Opco\Blocks\OpcoDossierBlock;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\Sync\SyncOpcoDossier;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/opco.php';

beforeEach(function () {
    opSetUp();
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
    opIssuer();
});
afterEach(fn () => HostPolicy::resolveUsing(null));

function dbUser(bool $bill = true): \App\Modules\Core\Users\User
{
    return l2User([SessionsPermissions::DOSSIERS_VIEW => null, SessionsPermissions::DOSSIERS_UPDATE => null, FinancePermissions::VIEW => null]
        + ($bill ? [FinancePermissions::MANAGE => null] : []));
}

function dbBlock(string $dossierId, ?\App\Modules\Core\Users\User $user = null): ?array
{
    $page = test()->actingAs($user ?? dbUser())->get('/dossiers/'.$dossierId)->assertOk();

    return collect($page->viewData('page')['props']['blocks'])->firstWhere('key', 'opco.dossier');
}

it('shows the OPCO block with states, instalments, transmissions and alerts', function () {
    $i = ibLinked();
    $d = OpcoDossier::query()->sole();

    $block = dbBlock((string) $d->dossier_id);

    $f = $block['props']['fundings'][0];
    expect($block['title'])->toBe('OPCO')->and($block['component'])->toBe('opco.dossier')
        ->and($f['linked']['etat_label'])->toBe('Engagé')->and($f['linked']['numero_externe'])->toBe('2027-APP-1')
        ->and($f['instalments'][0]['status_label'])->toBe('Ouverte')->and($f['instalments'][0]['id'])->toBe($i->id)
        ->and($f['instalments'][1]['status_label'])->toBe('À venir')
        ->and($f['transmissions'])->toBe([])
        ->and($block['props']['can_update'])->toBeTrue()->and($block['props']['can_bill'])->toBeTrue();
});

it('shows an OPCO funding not linked yet, to link by hand', function () {
    $x = opContract();
    opConfig();

    $f = dbBlock($x['dossier']->id)['props']['fundings'][0];

    expect($f['funding_id'])->toBe($x['funding']->id)->and($f['funder'])->toBe('OPCO EP')->and($f['linked'])->toBeNull();
});

it('hides the block from a user who cannot see the dossier fundings, and without an OPCO funding', function () {
    $x = opContract();
    opConfig();

    expect(OpcoDossierBlock::for($x['dossier']->id, l2User([])))->toBeNull();

    $other = l2Dossier();
    expect(OpcoDossierBlock::for($other->id, dbUser()))->toBeNull();
});

it('alerts when the dossier price differs from the OPCO commitment', function () {
    ibLinked();
    $d = OpcoDossier::query()->sole();

    $alerts = dbBlock((string) $d->dossier_id)['props']['fundings'][0]['alerts'];

    expect($alerts)->toContain('Prix du dossier ≠ prise en charge OPCO (1 000,00 € / 6 500,00 €)');
});

it('runs a fixed number of queries whatever the instalments', function () {
    ibLinked();
    $d = OpcoDossier::query()->sole();
    $user = dbUser();
    $count = function () use ($d, $user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        OpcoDossierBlock::for((string) $d->dossier_id, $user);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $count(); // warm the caches of the first read
    $few = $count();
    foreach (range(3, 14) as $n) {
        OpcoInstalment::query()->create(['opco_dossier_id' => $d->id, 'numero' => $n, 'codification' => '', 'opens_on' => '2027-09-01',
            'total_cents' => 1000, 'pedagogy_cents' => 1000, 'rqth_cents' => 0, 'paid_cents' => 0, 'pending_cents' => 0]);
    }

    expect($count())->toBe($few);
});

it('queues a refresh, never calls the API during the request', function () {
    ibLinked();
    $d = OpcoDossier::query()->sole();
    Queue::fake();
    Http::swap((new \Illuminate\Http\Client\Factory)->preventStrayRequests());

    $this->actingAs(dbUser())->post("/opco/dossiers/{$d->id}/refresh")->assertRedirect()->assertSessionHas('status', 'Actualisation demandée.');

    Queue::assertPushed(SyncOpcoDossier::class, fn (SyncOpcoDossier $j) => $j->opcoDossierId === $d->id);
    Http::assertNothingSent();
    $this->actingAs(l2User([]))->post("/opco/dossiers/{$d->id}/refresh")->assertNotFound();
});
