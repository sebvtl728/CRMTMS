<?php

use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSource;
use App\Modules\Core\Trash\TrashSources;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->savedSources = TrashSources::all();
    TrashSources::reset();
    $this->travelTo(CarbonImmutable::parse('2028-03-01 04:10', 'Europe/Paris'));
});

afterEach(function () {
    TrashSources::reset();
    foreach ($this->savedSources as $source) {
        TrashSources::register($source);
    }
});

function tpgSource(string $key, ?Closure $purge): TrashSource
{
    return new TrashSource($key, 'Type '.$key, 'room', fn () => [], fn () => null, $purge);
}

it('calls purge with the retention limit for each organisme', function () {
    $other = Tenant::factory()->create();
    $calls = [];
    TrashSources::register(tpgSource('test.leaf', function (CarbonImmutable $cutoff) use (&$calls): int {
        $calls[] = [app(TenantContext::class)->id(), $cutoff->toDateTimeString()];

        return 0;
    }));

    $this->artisan('tms:trash:purge')->assertSuccessful();

    $expected = TrashRetention::notBefore(CarbonImmutable::now())->toDateTimeString();
    expect(array_column($calls, 0))->toContain(tenant()->id, $other->id)
        ->and(array_unique(array_column($calls, 1)))->toBe([$expected])
        ->and($expected)->toBe('2027-03-01 04:10:00');
});

it('skips a source without purge and goes on after a failing one', function () {
    $ran = [];
    TrashSources::register(tpgSource('test.parent', null));
    TrashSources::register(tpgSource('test.broken', fn () => throw new RuntimeException('boom')));
    TrashSources::register(tpgSource('test.leaf', function () use (&$ran): int {
        $ran[] = app(TenantContext::class)->id();

        return 0;
    }));
    Log::spy();

    $this->artisan('tms:trash:purge')->assertSuccessful();

    expect($ran)->toContain(tenant()->id);
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => ($context['source'] ?? null) === 'test.broken' && $context['error'] === RuntimeException::class);
});

it('journals trash.purged with the count only', function () {
    TrashSources::register(tpgSource('test.leaf', fn () => 3));
    TrashSources::register(tpgSource('test.none', fn () => 0));

    $this->artisan('tms:trash:purge')->assertSuccessful();

    inTenant();
    $log = AuditLog::query()->where('event', 'trash.purged')->sole();
    expect($log->new_values)->toEqualCanonicalizing(['type' => 'test.leaf', 'count' => 3])
        ->and($log->user_id)->toBeNull();
});
