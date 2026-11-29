<?php

/**
 * Renaming the product (APP_NAME, « Octopus-ERP ») must never move the queues,
 * Horizon, the cache or the session cookie of an installed server: without an
 * explicit override, these prefixes stay « tms », whatever the displayed name.
 */
it('keeps the technical prefixes on « tms », independent of APP_NAME', function (string $file, string $expected) {
    $vars = ['APP_NAME' => 'Octopus-ERP', 'REDIS_PREFIX' => null, 'CACHE_PREFIX' => null, 'HORIZON_PREFIX' => null, 'SESSION_COOKIE' => null];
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
        $config = require config_path($file.'.php');
        $value = match ($file) {
            'database' => $config['redis']['options']['prefix'],
            'cache', 'horizon' => $config['prefix'],
            'session' => $config['cookie'],
        };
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

    expect($value)->toBe($expected);
})->with([
    'redis' => ['database', 'tms_database_'],
    'cache' => ['cache', 'tms_cache_'],
    'horizon' => ['horizon', 'tms_horizon:'],
    'session cookie' => ['session', 'tms_session'],
]);
