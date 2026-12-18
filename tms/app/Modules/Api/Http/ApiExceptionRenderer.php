<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Public\ApiError;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders any error under api/* in the convention
 * {"erreur": {"code", "message", "champs"?}}, in French. An unexpected
 * error gives a plain 500 (details stay in the log).
 */
final class ApiExceptionRenderer
{
    private const CODES = [
        400 => ['requete_invalide', 'La requête est invalide.'],
        401 => ['cle_invalide', "Clé d'accès absente ou invalide."],
        403 => ['interdit', "Cette action n'est pas permise."],
        404 => ['introuvable', 'Adresse ou élément introuvable.'],
        405 => ['methode_non_permise', "Cette méthode n'est pas permise sur cette adresse."],
        409 => ['conflit', 'La demande entre en conflit avec des données existantes.'],
        413 => ['trop_volumineux', 'Le contenu envoyé est trop volumineux.'],
        415 => ['format_non_pris_en_charge', "Ce format n'est pas pris en charge."],
    ];

    public static function render(Throwable $e): Response
    {
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }
        if ($e instanceof ValidationException) {
            $fields = array_map(fn (array $messages): string => (string) ($messages[0] ?? ''), $e->errors());

            return self::json(422, 'donnees_invalides', 'Les données envoyées sont invalides.', $fields);
        }
        if ($e instanceof ThrottleRequestsException) {
            return self::json(429, 'trop_de_requetes', 'Trop de requêtes, réessayez dans quelques instants.', [], $e->getHeaders());
        }
        if ($e instanceof ModelNotFoundException) {
            return self::json(404, ...self::CODES[404]);
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            [$code, $default] = self::CODES[$status] ?? ['erreur', 'La demande n\'a pas pu aboutir.'];
            $message = $e->getMessage() !== '' && $status !== 404 && $status !== 405 ? $e->getMessage() : $default;

            return self::json($status, $code, $message, [], $e->getHeaders());
        }

        report($e);

        return self::json(500, 'erreur_interne', 'Une erreur est survenue. Réessayez plus tard.');
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     */
    private static function json(int $status, string $code, string $message, array $fields = [], array $headers = []): JsonResponse
    {
        return response()->json(ApiError::body($code, $message, $fields), $status, $headers);
    }
}
