<?php

use App\Modules\Api\Calls\ApiCall;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

require_once __DIR__.'/Support/api.php';

function apiCallAt(string $keyName, CarbonImmutable $at): ApiCall
{
    $call = ApiCall::query()->create(['api_key_id' => null, 'function' => 'catalogue.read', 'method' => 'GET', 'path_pattern' => 'api/v1/formations',
        'status' => 200, 'duration_ms' => 12, 'items' => 1, 'ip_hash' => str_repeat('a', 64)]);
    $call->forceFill(['created_at' => $at])->save();

    return $call;
}

it('purges calls older than 12 months', function () {
    apiSetUp();
    $old = apiCallAt('Site', CarbonImmutable::now()->subMonths(13));
    $kept = apiCallAt('Site', CarbonImmutable::now()->subMonths(11));
    $other = Tenant::factory()->create();
    $there = app(TenantContext::class)->run($other, fn () => apiCallAt('Autre', CarbonImmutable::now()->subMonths(13)));
    $recentThere = app(TenantContext::class)->run($other, fn () => apiCallAt('Autre', CarbonImmutable::now()->subMonths(2)));
    inTenant($this->tenant);

    $this->artisan('tms:api:purge-calls')->expectsOutput("Appels de l'API effacés : 2.")->assertSuccessful();

    expect(ApiCall::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(ApiCall::query()->whereKey($kept->id)->exists())->toBeTrue();
    app(TenantContext::class)->run($other, fn () => expect(ApiCall::query()->whereKey($there->id)->exists())->toBeFalse()
        ->and(ApiCall::query()->whereKey($recentThere->id)->exists())->toBeTrue());
});

it('runs every day at 04:20 Paris time', function () {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, 'tms:api:purge-calls'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('20 4 * * *')->and($event->timezone)->toBe('Europe/Paris');
});
