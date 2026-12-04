<?php

use App\Modules\Connectors\Core\ConnectorConfig;

/**
 * @param  array<string, mixed>  $overrides
 */
function smtpConfig(array $overrides = []): ConnectorConfig
{
    tenant();

    return ConnectorConfig::create(array_merge([
        'connector_key' => 'smtp',
        'enabled' => true,
        'settings' => ['host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'no-reply@cap.test', 'from_name' => 'CAP'],
        'secrets' => ['username' => 'cap-user', 'password' => 's3cret'],
    ], $overrides));
}
