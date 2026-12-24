<?php

use App\Modules\Core\Tenancy\MissingTenantContext;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantStorage;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

it('storage path is prefixed by tenant and refuses without context', function () {
    $tenant = inTenant();

    expect(TenantStorage::path('imports'))->toBe("tenants/{$tenant->id}/imports")
        ->and(TenantStorage::path('attachments', 'a/b.pdf'))->toBe("tenants/{$tenant->id}/attachments/a/b.pdf")
        ->and(TenantStorage::path('exports', '/x.csv'))->toBe("tenants/{$tenant->id}/exports/x.csv")
        ->and(TenantStorage::path('gdpr', 'r.zip'))->toBe("tenants/{$tenant->id}/gdpr/r.zip")
        ->and(TenantStorage::path('quotes', 'q/CF-2026-0001.pdf'))->toBe("tenants/{$tenant->id}/quotes/q/CF-2026-0001.pdf")
        ->and(TenantStorage::DISK)->toBe('local');

    app(TenantContext::class)->clear();

    expect(fn () => TenantStorage::path('imports'))->toThrow(MissingTenantContext::class);
});

it('refuses an unknown area', function () {
    inTenant();

    TenantStorage::path('secrets');
})->throws(InvalidArgumentException::class);

it('refuses a relative path escaping the tenant directory', function (string $relative) {
    inTenant();

    TenantStorage::path('imports', $relative);
})->with(['../other', 'a/../../b', '..', "a\0b"])->throws(InvalidArgumentException::class);

it('never serves the tenant disk over HTTP, even through a signed URL', function () {
    inTenant();
    $path = TenantStorage::path('attachments', 'secret.pdf');
    Storage::disk(TenantStorage::DISK)->put($path, '%PDF-1.4 confidentiel');

    try {
        // Laravel's « serve » option adds GET/PUT storage/{path}: one signed URL would read or
        // write the files of every organisme (RLS does not cover the disk). Files are only
        // streamed by controllers that check the rights.
        expect(config('filesystems.disks.local.serve'))->not->toBeTrue()
            ->and(Route::has('storage.local'))->toBeFalse()
            ->and(Route::has('storage.local.upload'))->toBeFalse();

        $this->get('/storage/'.$path)->assertNotFound();
        $this->put('/storage/'.$path, ['x' => 'y'])->assertNotFound();
    } finally {
        Storage::disk(TenantStorage::DISK)->delete($path);
    }
});
