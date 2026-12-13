<?php

namespace App\Modules\Sessions\Public;

use App\Modules\Core\Users\User;
use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Fundings another module proposes for a new trainee of a session
 * (Marches: « financé par le marché », the buyer of the lot the session is
 * filed under), without Sessions knowing it. A module declares in its
 * boot():
 *
 *  - propose(sessionId, plannedMinutes, viewer): what it proposes for one
 *    trainee planned $plannedMinutes on the session (funder, its label,
 *    its funding type or null, the amount in cents or null when typed),
 *    or null;
 *  - attach(sessionId, fundingIds, by): binds the fundings created on the
 *    proposal, in the caller's transaction; refuses by a ValidationException.
 *
 * Used by « Inscrire des particuliers » (IndividualDossiers).
 *
 * @phpstan-type Proposal array{label: string, funder_organisation_id: string, funder_label: string, funding_type_id: ?string, amount_cents: ?int}
 */
final class FundingProposals
{
    /** @var array<string, array{propose: Closure(string, int, User): (Proposal|null), attach: Closure(string, list<string>, User): void}> */
    private static array $modules = [];

    /**
     * @param  Closure(string, int, User): (Proposal|null)  $propose
     * @param  Closure(string, list<string>, User): void  $attach
     */
    public static function register(string $name, Closure $propose, Closure $attach): void
    {
        self::$modules[$name] = ['propose' => $propose, 'attach' => $attach];
    }

    /**
     * The first proposal of a module for a new trainee of the session, with
     * the name of the module.
     *
     * @return array{name: string, label: string, funder_organisation_id: string, funder_label: string, funding_type_id: ?string, amount_cents: ?int}|null
     */
    public static function for(string $sessionId, int $plannedMinutes, User $viewer): ?array
    {
        foreach (self::$modules as $name => $module) {
            $proposal = ($module['propose'])($sessionId, $plannedMinutes, $viewer);
            if ($proposal !== null) {
                return ['name' => $name, ...$proposal];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $fundingIds
     *
     * @throws ValidationException
     */
    public static function attach(string $name, string $sessionId, array $fundingIds, User $by): void
    {
        $module = self::$modules[$name] ?? throw ValidationException::withMessages(['proposal' => 'Cette proposition de financement n\'existe plus.']);
        ($module['attach'])($sessionId, $fundingIds, $by);
    }

    /** Tests only. */
    public static function flush(): void
    {
        self::$modules = [];
    }
}
