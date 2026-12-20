<?php

namespace App\Modules\Connectors\Core;

/**
 * Optional capability: other administration pages of the connector, linked
 * from its configuration once it is saved.
 */
interface HasRelatedPages
{
    /** @return list<array{label: string, href: string}> */
    public function relatedPages(): array;
}
