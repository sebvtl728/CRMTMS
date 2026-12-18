<?php

use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Opco\Models\OpcoConnection;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Opco\Sync\OpcoSync;
use App\Modules\Opco\Sync\SyncOpcoConnection;
use App\Modules\Sessions\Fundings\FundingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/opco.php';

beforeEach(function () {
    opSetUp();
    Company::factory()->create(['is_default' => true, 'siret' => '12345678900011']);
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Europe/Paris'));
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/**
 * The fake API of a run: states, dossiers, the CFA key.
 *
 * @param  list<array<string, mixed>>  $dossiers
 */
function osFake(array $dossiers): void
{
    $states = array_map(fn (array $d) => ['numeroInterne' => $d['cerfa']['numeroInterne'], 'numeroExterne' => $d['cerfa']['numeroExterne'] ?? null,
        'numeroDeca' => $d['cerfa']['numeroDeca'] ?? null, 'etat' => $d['cerfa']['etat']], $dossiers);
    Http::swap((new Factory)->preventStrayRequests());
    opFakeApi($dossiers, [
        OPCO_API.'/v2/dossiers/etats?*' => fn (Request $r) => Http::response(['total' => count($states), 'count' => count($states), 'page' => 1, 'EtatDossierResult' => $states]),
        OPCO_API.'/v2/cfakeyinfo?*' => Http::response(['dateFinValidite' => '2028-01-02T00:00:00+01:00']),
        OPCO_API.'/v2/factures/etats?*' => Http::response(['total' => 0, 'count' => 0, 'page' => 1, 'factures' => []]),
    ]);
}

it('reads the dossiers modified since the last run and keeps them up to date', function () {
    $x = opContract();
    $c = opConfig();
    OpcoConfigs::connection($c)->update(['dossiers_synced_on' => '2027-01-05']);
    osFake([opApiDossier()]);

    $summary = app(OpcoSync::class)->run($c);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v2/dossiers/etats') && str_contains($r->url(), 'dateModification=2027-01-04'));
    $d = OpcoDossier::query()->sole();
    expect($summary)->toBe('1 dossier lu, 1 relié, 0 à relier')
        ->and($d->funding_id)->toBe($x['funding']->id)->and($d->etat)->toBe('ENGAGE')->and($d->instalments()->count())->toBe(2)
        ->and($x['funding']->fresh()->status)->toBe(FundingStatus::Agreed)
        ->and(OpcoConfigs::connection($c)->fresh()->dossiers_synced_on->toDateString())->toBe('2027-01-10');

    osFake([opApiDossier(['engagement' => 7000])]);
    app(OpcoSync::class)->run($c);
    expect($d->fresh()->engagement_cents)->toBe(700000)->and((string) $x['funding']->fresh()->amount)->toBe('7000.00');
});

it('keeps an unknown dossier to link, numbers and state only', function () {
    $c = opConfig();
    osFake([opApiDossier(), opApiDossier(['cerfa.numeroInterne' => '778', 'cerfa.etat' => 'ANNULE'])]);

    expect(app(OpcoSync::class)->run($c))->toBe('2 dossiers lus, 0 relié, 1 à relier');
    $d = OpcoDossier::query()->sole();
    expect($d->funding_id)->toBeNull()->and($d->numero_externe)->toBe('2027-APP-1')
        ->and(json_encode($d->getAttributes()))->not->toContain('MARTIN')->not->toContain('2005-04-02');
});

it('rewrites the instalments from the OPCO but keeps what the user marked', function () {
    opContract();
    $c = opConfig();
    osFake([opApiDossier()]);
    app(OpcoSync::class)->run($c);
    $first = OpcoInstalment::query()->where('numero', 1)->sole();
    $first->update(['portal_billed_at' => now()]);
    $second = OpcoInstalment::query()->where('numero', 2)->sole();

    $api = opApiDossier();
    $api['echeances'] = [[...$api['echeances'][0], 'montantTotal' => 2600]];
    osFake([$api]);
    app(OpcoSync::class)->run($c);

    expect($first->fresh()->portal_billed_at)->not->toBeNull()->and($first->fresh()->total_cents)->toBe(260000)
        ->and($second->fresh())->toBeNull();
});

it('journals each run without personal data', function () {
    opContract();
    $c = opConfig();
    osFake([opApiDossier()]);

    SyncOpcoConnection::dispatchSync($c->id);

    $run = ConnectorRun::query()->latest('started_at')->first();
    expect($run->status)->toBe('success')->and($run->direction)->toBe('in')
        ->and((string) $run->summary)->not->toContain('Martin')->not->toContain('MARTIN');
});

it('stops retrying on a configuration error and records it', function () {
    $c = opConfig();
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/*' => Http::response('', 403)]);

    $job = (new SyncOpcoConnection($c->id))->withFakeQueueInteractions();
    $job->handle(app(OpcoSync::class));

    $job->assertFailed();
    $connection = OpcoConnection::query()->sole();
    expect($connection->last_error)->toContain('Clé CFA')->and($connection->last_error_at)->not->toBeNull()
        ->and($connection->dossiers_synced_on)->toBeNull();
});

it('releases the job on 429 or 5xx', function () {
    $c = opConfig();
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/*' => Http::response('', 429, ['Retry-After' => '120'])]);
    $job = (new SyncOpcoConnection($c->id))->withFakeQueueInteractions();
    $job->handle(app(OpcoSync::class));
    $job->assertReleased(120);

    Http::swap(new Factory);
    Http::fake([OPCO_TOKEN_URL => Http::response(opcoTokenResponse()), OPCO_API.'/*' => Http::response('', 502)]);
    $job = (new SyncOpcoConnection($c->id))->withFakeQueueInteractions();
    $job->handle(app(OpcoSync::class));
    $job->assertReleased(60);
});

it('runs for every tenant with an enabled OPCO configuration', function () {
    Queue::fake();
    $a = opConfig();
    $b = opcoConfig(key: 'opco_akto');
    opcoConfig(key: 'opco_2i', enabled: false);

    $this->artisan('tms:opco:sync')->assertSuccessful();

    Queue::assertPushed(SyncOpcoConnection::class, 2);
    Queue::assertPushed(SyncOpcoConnection::class, fn (SyncOpcoConnection $j) => in_array($j->connectorConfigId, [$a->id, $b->id], true));
});

it('records the expiry date of the CFA key', function () {
    $c = opcoConfig(['switch_on' => '2027-01-01'], 'opco_akto');
    osFake([]);

    app(OpcoSync::class)->run($c);

    expect(OpcoConfigs::connection($c)->fresh()->cfa_key_expires_on->toDateString())->toBe('2028-01-02');
});

it('never asks OPCO EP for the expiry of the CFA key, which it does not offer', function () {
    $c = opConfig();
    osFake([]);

    app(OpcoSync::class)->run($c);

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'cfakeyinfo'));
    expect(OpcoConfigs::connection($c)->fresh()->last_error)->toBeNull();
});

it('keeps syncing the other dossiers when the link of one is refused', function () {
    $refused = opContract();
    $refused['dossier']->forceFill(['status' => 'cancelled', 'cancelled_on' => '2027-01-08',
        'cancelled_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason)->firstOrFail()->id])->save();
    $ok = opContract('Paul', 'Durand', '2004-01-01');
    $c = opConfig();
    osFake([opApiDossier(), opApiDossier(['cerfa.numeroInterne' => '778', 'cerfa.numeroExterne' => '2027-APP-2', 'cerfa.apprenti.nom' => 'DURAND',
        'cerfa.apprenti.prenom' => 'Paul', 'cerfa.apprenti.dateNaissance' => '2004-01-01T00:00:00+00:00'])]);

    app(OpcoSync::class)->run($c);

    $blocked = OpcoDossier::query()->where('numero_interne', '777')->sole();
    expect($blocked->funding_id)->toBeNull()->and($blocked->last_error)->toBeString()
        ->and(OpcoDossier::query()->where('numero_interne', '778')->sole()->funding_id)->toBe($ok['funding']->id)
        ->and(OpcoConfigs::connection($c)->fresh()->dossiers_synced_on->toDateString())->toBe('2027-01-10');
});
