<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use Illuminate\Support\Str;

const OPCO_API = 'https://api.opco-test.fr/ApiEchangeCFA';
const OPCO_TOKEN_URL = 'https://login.opco-test.fr/oauth2/v2.0/token';
const OPCO_CFA_KEY = 'cle-cfa-test';
const OPCO_CLIENT_SECRET = 'secret-client-opco-test';

/**
 * An OPCO connector configuration of the current tenant (fictitious
 * credentials), connector key opco_akto unless said otherwise.
 *
 * @param  array<string, mixed>  $settings
 */
function opcoConfig(array $settings = [], string $key = 'opco_akto', ?string $companyId = null, bool $enabled = true): ConnectorConfig
{
    tenant();
    $config = ConnectorConfig::query()->firstOrNew(['connector_key' => $key, 'company_id' => $companyId]);
    $config->fill([
        'enabled' => $enabled,
        'settings' => ['api_url' => OPCO_API, 'token_url' => OPCO_TOKEN_URL, 'scope' => 'api://opco/.default', ...$settings],
        'secrets' => ['client_id' => 'client-'.Str::lower(Str::random(8)), 'client_secret' => OPCO_CLIENT_SECRET, 'cfa_key' => OPCO_CFA_KEY],
    ])->save();

    return $config;
}

/**
 * The token response of the OAuth server.
 *
 * @return array<string, mixed>
 */
function opcoTokenResponse(string $token = 'jeton-1'): array
{
    return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => 3599];
}
