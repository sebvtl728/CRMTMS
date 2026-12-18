<?php

namespace App\Modules\Api\Public;

use Closure;
use Illuminate\Http\Request;

/**
 * The functions of the external API (the public contract: key, label,
 * description, address). Each module declares the handler of its function
 * in its boot(): Api never imports Catalogue, Sessions nor Admissions.
 */
final class ApiFunctions
{
    /** @var list<string> */
    public const KEYS = ['catalogue.read', 'sessions.read', 'candidatures.receive', 'trainee_lists.receive', 'figures.read'];

    /** @var array<string, array{label: string, description: string, method: string, path: string}> */
    public const DEFINITIONS = [
        'catalogue.read' => ['label' => 'Lire le catalogue des formations', 'description' => 'Les formations actives et leurs informations publiques (durée, public, prix, codes RNCP et RS).', 'method' => 'GET', 'path' => 'formations'],
        'sessions.read' => ['label' => 'Lire les sessions à venir', 'description' => 'Les sessions interentreprises à venir, leurs dates, leur lieu et leurs places libres.', 'method' => 'GET', 'path' => 'sessions'],
        'candidatures.receive' => ['label' => 'Recevoir des candidatures', 'description' => 'Les candidatures envoyées par votre site web, à vérifier dans Candidats › Reçues par l\'API.', 'method' => 'POST', 'path' => 'candidatures'],
        'trainee_lists.receive' => ['label' => 'Recevoir des listes de stagiaires', 'description' => 'Les listes de stagiaires envoyées par un commanditaire (JSON ou CSV), à vérifier avant création des candidatures.', 'method' => 'POST', 'path' => 'listes-stagiaires'],
        'figures.read' => ['label' => 'Lire les chiffres', 'description' => 'Des chiffres sans donnée personnelle ni montant pour un tableau de bord externe : sessions, remplissage, candidatures.', 'method' => 'GET', 'path' => 'chiffres'],
    ];

    /** @var array<string, Closure(Request, ApiCaller): ApiResult> */
    private static array $handlers = [];

    /** @param  Closure(Request, ApiCaller): ApiResult  $handler */
    public static function register(string $key, Closure $handler): void
    {
        self::$handlers[$key] = $handler;
    }

    /** @return (Closure(Request, ApiCaller): ApiResult)|null */
    public static function handler(string $key): ?Closure
    {
        return self::$handlers[$key] ?? null;
    }

    /** @return array<string, string> key => label */
    public static function labels(): array
    {
        return array_map(fn (array $d): string => $d['label'], self::DEFINITIONS);
    }
}
