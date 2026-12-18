<?php

namespace App\Modules\Connectors\Opco;

use RuntimeException;

/**
 * A refusal of the OPCO API, for good (no retry). $configuration: the
 * settings or the keys must change (401, 403, incomplete configuration).
 * The message is French, never holds a secret.
 */
final class OpcoFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $configuration = false)
    {
        parent::__construct($message);
    }
}
