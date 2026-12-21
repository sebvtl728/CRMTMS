<?php

namespace App\Modules\Crm\Public;

use RuntimeException;

/**
 * Fiches::createOrganisation() found entreprises resembling the new one: the
 * caller offers them (name and city only) or creates anyway with
 * confirm_duplicate.
 */
final class DuplicateOrganisation extends RuntimeException
{
    public const MESSAGE = 'Des entreprises similaires existent déjà.';

    /**
     * @param  list<array{id: string, label: string, reason_label: string}>  $candidates
     */
    public function __construct(public readonly array $candidates)
    {
        parent::__construct(self::MESSAGE);
    }
}
