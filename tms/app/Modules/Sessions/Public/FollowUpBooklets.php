<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Users\User;
use Closure;

/**
 * Where the apprenticeship booklet (company part, module Admissions) of a
 * trainee lives, for the « Livrets » screens of Sessions: Admissions
 * registers a closure telling the URL (or null) for a dossier, a person and
 * the viewer.
 */
final class FollowUpBooklets
{
    /** @var Closure(string, string, User): ?string|null */
    private ?Closure $apprenticeship = null;

    /**
     * @param  Closure(string, string, User): ?string  $url  dossier id, person id, viewer => URL or null
     */
    public static function registerApprenticeshipLink(Closure $url): void
    {
        self::registry()->apprenticeship = $url;
    }

    public static function apprenticeshipLink(string $dossierId, string $personId, User $viewer): ?string
    {
        $url = self::registry()->apprenticeship;

        return $url === null ? null : $url($dossierId, $personId, $viewer);
    }

    private static function registry(): self
    {
        if (! app()->bound(self::class)) {
            app()->singleton(self::class, fn () => new self);
        }

        return app(self::class);
    }
}
