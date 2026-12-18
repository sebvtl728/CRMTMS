<?php

namespace App\Modules\Api\Public;

use Illuminate\Http\Exceptions\HttpResponseException;

/** An API error in the convention {"erreur": {"code", "message", "champs"?}}. */
final class ApiError
{
    /**
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     */
    public static function of(int $status, string $code, string $message, array $fields = [], array $headers = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(self::body($code, $message, $fields), $status, $headers));
    }

    /**
     * @param  array<string, string>  $fields
     * @return array{erreur: array<string, mixed>}
     */
    public static function body(string $code, string $message, array $fields = []): array
    {
        return ['erreur' => ['code' => $code, 'message' => $message, ...($fields === [] ? [] : ['champs' => $fields])]];
    }
}
