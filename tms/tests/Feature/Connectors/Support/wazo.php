<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use Illuminate\Support\Facades\Http;

const WAZO_URL = 'https://standard.wazo-test.fr';
const WAZO_PASSWORD = 'mot-de-passe-wazo-test';

/** The Wazo configuration of the current tenant (fictitious account). */
function wazoConfig(array $settings = [], bool $enabled = true): ConnectorConfig
{
    tenant();
    $config = ConnectorConfig::query()->firstOrNew(['connector_key' => 'wazo', 'company_id' => null]);
    $config->fill([
        'enabled' => $enabled,
        'settings' => ['api_url' => WAZO_URL, 'username' => 'octopus', ...$settings],
        'secrets' => ['password' => WAZO_PASSWORD],
    ])->save();

    return $config;
}

/** One user as wazo-confd returns it. */
function wazoUser(string $uuid, string $first, ?string $last = null, ?string $email = null, ?string $extension = null): array
{
    return [
        'id' => 1, 'uuid' => $uuid, 'firstname' => $first, 'lastname' => $last, 'email' => $email,
        'lines' => $extension === null ? [] : [['id' => 4, 'extensions' => [['id' => 9, 'exten' => $extension, 'context' => 'interne']]]],
    ];
}

/**
 * A Wazo server answering everything; $over replaces some answers.
 *
 * @param  list<array<string, mixed>>  $users
 * @param  array<string, mixed>  $over
 */
function fakeWazo(array $users = [], array $over = []): void
{
    Http::fake(array_replace([
        WAZO_URL.'/api/auth/0.1/token' => Http::response(['data' => ['token' => 'jeton-wazo-1']]),
        WAZO_URL.'/api/auth/0.1/token/*' => Http::response('', 204),
        WAZO_URL.'/api/confd/1.1/infos' => Http::response(['uuid' => 'u', 'wazo_version' => '26.05']),
        WAZO_URL.'/api/confd/1.1/users*' => Http::response(['total' => count($users), 'items' => $users]),
        WAZO_URL.'/api/call-logd/1.0/cdr*' => Http::response(['total' => 0, 'filtered' => 0, 'items' => []]),
    ], $over));
}
