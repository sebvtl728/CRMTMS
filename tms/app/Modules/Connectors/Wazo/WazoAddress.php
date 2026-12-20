<?php

namespace App\Modules\Connectors\Wazo;

use App\Modules\Connectors\Core\HostPolicy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The address of the Wazo server: https, a host, an optional port, nothing
 * else. The local network follows the platform's policy (HostPolicy).
 */
final class WazoAddress implements ValidationRule
{
    public const FORMAT = 'Indiquez l\'adresse https du standard, sans chemin, par exemple https://wazo.exemple.fr.';

    /**
     * The checked addresses of the host, or the French reason of the refusal.
     *
     * @return list<string>|string
     */
    public static function check(string $url): array|string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || ! in_array($parts['path'] ?? '', ['', '/'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return self::FORMAT;
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $isName = preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) === 1
            && preg_match('/(^|\.)[0-9]+$/', $host) !== 1;
        if (! $isName && filter_var($host, FILTER_VALIDATE_IP) === false) {
            return self::FORMAT;
        }
        $ips = HostPolicy::resolve($host);
        if ($ips === []) {
            return "Le serveur {$host} est introuvable.";
        }
        $violation = HostPolicy::violation($ips);

        return $violation === null ? $ips : "Le serveur {$host} pointe vers {$violation} : adresse non autorisée.";
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $result = is_string($value) ? self::check($value) : self::FORMAT;
        if (is_string($result)) {
            $fail($result);
        }
    }
}
