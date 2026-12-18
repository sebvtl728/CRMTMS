<?php

namespace App\Modules\Api\Public;

use App\Modules\Api\Switches\ApiSwitches;

/** API settings other modules may read. */
final class ApiSettings
{
    /** The « origine » (contact_origin reference item) of the candidatures received, or null. */
    public static function originId(): ?string
    {
        return ApiSwitches::originId();
    }
}
