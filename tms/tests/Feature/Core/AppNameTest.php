<?php

/*
 * The installer writes « APP_NAME= » (empty) in the server's .env: env()
 * then returns '' instead of its default, and the product name must not
 * vanish from titles, e-mails and the two-factor issuer.
 */

function anConfigName(?string $value): mixed
{
    $saved = [getenv('APP_NAME'), $_ENV['APP_NAME'] ?? null, $_SERVER['APP_NAME'] ?? null];
    try {
        if ($value === null) {
            putenv('APP_NAME');
            unset($_ENV['APP_NAME'], $_SERVER['APP_NAME']);
        } else {
            putenv("APP_NAME={$value}");
            $_ENV['APP_NAME'] = $_SERVER['APP_NAME'] = $value;
        }

        return (require base_path('config/app.php'))['name'];
    } finally {
        $saved[0] === false ? putenv('APP_NAME') : putenv("APP_NAME={$saved[0]}");
        if ($saved[1] === null) {
            unset($_ENV['APP_NAME']);
        } else {
            $_ENV['APP_NAME'] = $saved[1];
        }
        if ($saved[2] === null) {
            unset($_SERVER['APP_NAME']);
        } else {
            $_SERVER['APP_NAME'] = $saved[2];
        }
    }
}

it('names the product Octopus-ERP when APP_NAME is empty or absent', function () {
    expect(anConfigName(''))->toBe('Octopus-ERP')
        ->and(anConfigName(null))->toBe('Octopus-ERP');
});

it('keeps the name a server sets in APP_NAME', function () {
    expect(anConfigName('CAP FORMATION'))->toBe('CAP FORMATION');
});
