<?php

namespace App\Modules\Connectors\Opco;

use App\Modules\Connectors\Core\HostPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An URL of the OPCO API or of its OAuth server: https, a public host, a
 * path allowed (https://apiopco.example/ApiEchangeCFA), no query, no
 * credentials, no fragment.
 */
final class OpcoApiUrl implements ValidationRule
{
    /** French reason why $url cannot be called, or null. */
    public static function problem(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'Indiquez une adresse https, sans paramètre.';
        }
        $path = rtrim($parts['path'] ?? '', '/');
        if (! preg_match('#^(/[A-Za-z0-9._~-]+)*$#', $path) || str_contains($path, '/..') || str_contains($path, '/./')) {
            return 'Le chemin de l\'adresse est invalide.';
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $isName = (bool) preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $host)
            && ! preg_match('/(^|\.)[0-9]+$/', $host);
        if (! $isName && filter_var($host, FILTER_VALIDATE_IP) === false) {
            return 'Le nom du serveur est invalide.';
        }
        $ips = HostPolicy::resolve($host);
        if ($ips === []) {
            return "Le serveur {$host} est introuvable.";
        }
        $violation = HostPolicy::violation($ips, strict: true);

        return $violation === null ? null : "Le serveur {$host} pointe vers {$violation}.";
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = is_string($value) ? self::problem($value) : 'Indiquez une adresse https, sans paramètre.';
        if ($problem !== null) {
            $fail($problem);
        }
    }
}
