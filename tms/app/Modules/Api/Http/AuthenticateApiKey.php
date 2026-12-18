<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiError;
use App\Modules\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the key from « Authorization: Bearer » only (never the query).
 * Missing, wrong and revoked keys answer the same 401. Failed attempts are
 * counted per address: after 30 in a minute, the address gets 429 even
 * with a good key.
 */
class AuthenticateApiKey
{
    public const MAX_FAILURES = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $limiter = 'tenant:'.app(TenantContext::class)->id().':api-auth:'.$request->ip();
        if (RateLimiter::tooManyAttempts($limiter, self::MAX_FAILURES)) {
            $retry = RateLimiter::availableIn($limiter);
            throw ApiError::of(429, 'trop_de_requetes', 'Trop de requêtes, réessayez dans quelques instants.', headers: ['Retry-After' => (string) $retry]);
        }

        $key = ApiKeys::authenticate((string) $request->bearerToken());
        if ($key === null) {
            RateLimiter::hit($limiter, 60);
            throw ApiError::of(401, 'cle_invalide', "Clé d'accès absente ou invalide.");
        }

        $request->attributes->set('api.key', $key);
        $request->attributes->set('api.caller', new ApiCaller($key->id, $key->name, $key->prescriber_organisation_id));

        return $next($request);
    }
}
