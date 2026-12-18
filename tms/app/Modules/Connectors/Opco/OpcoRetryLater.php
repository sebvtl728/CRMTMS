<?php

namespace App\Modules\Connectors\Opco;

use RuntimeException;

/** The OPCO API is unavailable for now (429, 5xx, no answer): retry later. */
final class OpcoRetryLater extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
