<?php

namespace App\Modules\Crm\Public;

use App\Modules\Crm\Quotes\Quote;
use App\Modules\Crm\Quotes\QuoteStatus;

/**
 * The quotes that carry the dates of a training session.
 */
final class SessionQuotes
{
    /** Quotes sent and still standing (sent, reminded, accepted) with a line on the session. */
    public static function sent(string $sessionId): int
    {
        return Quote::query()->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Reminded->value, QuoteStatus::Accepted->value])
            ->whereHas('lines', fn ($q) => $q->where('training_session_id', $sessionId))->count();
    }
}
