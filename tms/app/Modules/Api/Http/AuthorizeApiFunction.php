<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Public\ApiError;
use App\Modules\Api\Switches\ApiSwitches;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A function opens only when it is ticked for the key AND switched on for
 * the organisme (read again on every call). /moi needs no function.
 */
class AuthorizeApiFunction
{
    public function handle(Request $request, Closure $next): Response
    {
        $function = self::function($request);
        $request->attributes->set('api.function', $function);
        if ($function !== null) {
            /** @var ApiKey $key */
            $key = $request->attributes->get('api.key');
            if (! in_array($function, $key->functions, true) || ! ApiSwitches::enabled($function)) {
                throw ApiError::of(403, 'fonction_fermee', "Cette fonction n'est pas ouverte pour cette clé.");
            }
        }

        return $next($request);
    }

    public static function function(Request $request): ?string
    {
        $function = $request->route()?->defaults['function'] ?? null;

        return is_string($function) ? $function : null;
    }
}
