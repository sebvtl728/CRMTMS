<?php

namespace App\Modules\Api\Public;

/**
 * The functions of the external API. Each module declares its handler in
 * its boot() (Api never imports Catalogue, Sessions nor Admissions).
 */
final class ApiFunctions
{
    /** @var list<string> */
    public const KEYS = ['catalogue.read', 'sessions.read', 'candidatures.receive', 'trainee_lists.receive', 'figures.read'];
}
