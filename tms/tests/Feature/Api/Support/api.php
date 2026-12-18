<?php

use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Testing\TestResponse;

const API_HOST = 'http://of.example.test';

/** A tenant on of.example.test (multi mode), set as context, and its admin in test()->admin. */
function apiSetUp(): void
{
    config(['tms.mode' => 'multi']);
    test()->tenant = tenantOnHost('of.example.test');
    inTenant(test()->tenant);
    test()->admin = app(TenantContext::class)->run(test()->tenant, fn () => admin());
}

/** @param list<string> $functions */
function apiKey(array $functions = ['catalogue.read'], string $name = 'Site web', ?string $prescriber = null): string
{
    return ApiKeys::create($name, $functions, $prescriber, test()->admin)['secret'];
}

/** @param array<string, string> $headers */
function apiGet(string $path, ?string $secret, array $headers = []): TestResponse
{
    return test()->getJson(API_HOST.'/api/v1/'.$path, $secret === null ? $headers : ['Authorization' => "Bearer $secret", ...$headers]);
}

/** @param array<string, mixed> $body */
function apiPost(string $path, ?string $secret, array $body): TestResponse
{
    return test()->postJson(API_HOST.'/api/v1/'.$path, $body, $secret === null ? [] : ['Authorization' => "Bearer $secret"]);
}

/** A reference item of the current tenant (API tests run in a fresh organisme). */
function apiReference(App\Modules\Core\References\ReferenceList $list, string $label): App\Modules\Core\References\ReferenceItem
{
    return App\Modules\Core\References\ReferenceItem::query()->firstOrCreate(
        ['list' => $list, 'label' => $label],
        ['code' => Illuminate\Support\Str::slug($label).'-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(4)), 'position' => 99, 'is_system' => false, 'meta' => []],
    );
}
