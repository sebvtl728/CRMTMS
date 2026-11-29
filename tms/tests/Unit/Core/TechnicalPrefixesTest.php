<?php

/**
 * Loads a config file with the given environment (null = unset), then
 * restores the environment.
 *
 * @param  array<string, string|null>  $vars
 * @return array<string, mixed>
 */
function configWithEnv(string $file, array $vars): array
{
    $saved = [];
    foreach ($vars as $name => $value) {
        $saved[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($value === null ? $name : $name.'='.$value);
        if ($value !== null) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    try {
        return require config_path($file.'.php');
    } finally {
        foreach ($saved as $name => [$env, $envArray, $server]) {
            putenv($env === false ? $name : $name.'='.$env);
            unset($_ENV[$name], $_SERVER[$name]);
            if ($envArray !== null) {
                $_ENV[$name] = $envArray;
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
        }
    }
}

it('names the application « Octopus-ERP » by default', function () {
    expect(configWithEnv('app', ['APP_NAME' => null])['name'])->toBe('Octopus-ERP');
});

/**
 * Renaming the product (APP_NAME) must never move the queues, Horizon, the
 * cache or the session cookie of an installed server: without an explicit
 * override, these prefixes stay « tms », whatever the displayed name.
 */
it('keeps the technical prefixes on « tms », independent of APP_NAME', function (string $file, string $key, string $expected) {
    $config = configWithEnv($file, ['APP_NAME' => 'Octopus-ERP', 'REDIS_PREFIX' => null, 'CACHE_PREFIX' => null, 'HORIZON_PREFIX' => null, 'SESSION_COOKIE' => null]);

    expect(data_get($config, $key))->toBe($expected);
})->with([
    'redis' => ['database', 'redis.options.prefix', 'tms_database_'],
    'cache' => ['cache', 'prefix', 'tms_cache_'],
    'horizon' => ['horizon', 'prefix', 'tms_horizon:'],
    'session cookie' => ['session', 'cookie', 'tms_session'],
]);
