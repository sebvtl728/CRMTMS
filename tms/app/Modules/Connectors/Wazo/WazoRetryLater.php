<?php

namespace App\Modules\Connectors\Wazo;

use RuntimeException;

/** Wazo does not answer for now (429, 5xx, no connection). French message. */
final class WazoRetryLater extends RuntimeException {}
