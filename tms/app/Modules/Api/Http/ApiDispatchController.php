<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Public\ApiCaller;
use App\Modules\Api\Public\ApiError;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Api\Switches\ApiSwitches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Runs the handler of the function of the route; /moi answers the key and its open functions. */
class ApiDispatchController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var ApiCaller $caller */
        $caller = $request->attributes->get('api.caller');
        $function = $request->attributes->get('api.function');

        if (! is_string($function)) {
            return response()->json(self::me($request));
        }

        $handler = ApiFunctions::handler($function) ?? throw ApiError::of(404, 'fonction_inconnue', "Cette fonction n'est pas disponible.");
        $result = $handler($request, $caller);
        $request->attributes->set('api.items', $result->items);

        return response()->json($result->body, $result->status);
    }

    /** @return array<string, mixed> */
    private static function me(Request $request): array
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api.key');
        $labels = ApiFunctions::labels();
        $open = array_values(array_filter(ApiFunctions::KEYS, fn (string $f): bool => in_array($f, $key->functions, true) && ApiSwitches::enabled($f)));

        return [
            'cle' => ['nom' => $key->name, 'debut' => 'oct_'.$key->prefix],
            'fonctions' => array_map(fn (string $f): array => ['cle' => $f, 'libelle' => $labels[$f]], $open),
        ];
    }
}
