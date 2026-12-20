<?php

namespace App\Modules\Connectors\Wazo;

use RuntimeException;

/**
 * A refusal of Wazo, for good (no retry). $configuration: the settings, the
 * account or its rights must change. The message is French and never holds
 * a secret, a number nor the text of the server.
 */
final class WazoFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $configuration = false)
    {
        parent::__construct($message);
    }
}
