<?php

namespace App\Modules\Connectors\Opco;

use RuntimeException;

/**
 * The OPCO API is unavailable for now (429, 5xx, no answer): retry later.
 * $uncertain: no answer at all, the OPCO may have received the request
 * (never send a POST again without checking).
 */
final class OpcoRetryLater extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null, public readonly bool $uncertain = false)
    {
        parent::__construct($message);
    }
}
