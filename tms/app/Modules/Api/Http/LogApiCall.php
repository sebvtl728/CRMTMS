<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Calls\ApiCall;
use App\Modules\Api\Keys\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journals every call (refused ones too) once the tenant is known: key,
 * function, address pattern, status, duration, number of items, HMAC of
 * the IP. Never the body nor the query. Stamps the key's last use (at most
 * once a minute).
 */
class LogApiCall
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $response = $next($request);

        $key = $request->attributes->get('api.key');
        $key = $key instanceof ApiKey ? $key : null;
        $items = $request->attributes->get('api.items', 0);
        ApiCall::query()->create([
            'api_key_id' => $key?->id,
            'function' => AuthorizeApiFunction::function($request),
            'method' => mb_substr($request->method(), 0, 8),
            'path_pattern' => mb_substr((string) ($request->route()?->uri() ?? 'api/v1'), 0, 120),
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) ((hrtime(true) - $start) / 1_000_000),
            'items' => is_int($items) ? $items : 0,
            'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
        ]);
        if ($key !== null && ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute()))) {
            ApiKey::query()->whereKey($key->id)->update(['last_used_at' => now()]);
        }

        return $response;
    }
}
