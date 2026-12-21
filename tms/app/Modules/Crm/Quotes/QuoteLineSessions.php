<?php

namespace App\Modules\Crm\Quotes;

use App\Modules\Crm\Public\QuoteSessions;
use Illuminate\Support\Carbon;

/**
 * The sessions the lines of a quote are for (quote_lines.training_session_id).
 * A draft follows its sessions (dates, planning); sending it freezes the
 * dates on the lines and the planning in the archived PDF.
 *
 * @phpstan-import-type QuoteSession from QuoteSessions
 */
final class QuoteLineSessions
{
    public function __construct(private readonly QuoteSessions $sessions) {}

    /**
     * @return array<string, QuoteSession> by session id
     */
    public function of(Quote $quote): array
    {
        return $this->sessions->many($quote->lines->pluck('training_session_id')->filter()->unique()->values()->all());
    }

    /** Gives the lines of a draft the current dates of their session (not saved). */
    public function follow(Quote $quote): void
    {
        if (! $quote->isDraft()) {
            return;
        }
        $sessions = $this->of($quote);
        foreach ($quote->lines as $line) {
            $session = $sessions[$line->training_session_id] ?? null;
            if ($session !== null) {
                $line->session_start_on = Carbon::parse($session['starts_on']);
                $line->session_end_on = Carbon::parse($session['ends_on']);
            }
        }
    }

    public function freeze(Quote $quote): void
    {
        $quote->loadMissing('lines');
        $this->follow($quote);
        $quote->lines->each(fn (QuoteLine $l) => $l->save());
    }

    /** Number of a session of the quote cancelled or in the trash, null when there is none. */
    public function unavailable(Quote $quote): ?string
    {
        foreach ($this->of($quote) as $session) {
            if (! $session['available']) {
                return $session['number'];
            }
        }

        return null;
    }

    /**
     * The plannings to join, once per session, in the order of the lines. A
     * module is not named when every line of the session hides it.
     *
     * @return list<string>
     */
    public function plannings(Quote $quote): array
    {
        $plannings = [];
        foreach ($quote->lines->whereNotNull('training_session_id')->groupBy('training_session_id') as $sessionId => $lines) {
            $hidden = array_intersect(...$lines->map(fn (QuoteLine $l) => QuoteLineModules::hidden($l->modules))->values()->all());
            $titles = collect($lines->first()->modules ?? [])->whereIn('module_id', $hidden)->pluck('title')->values()->all();
            $planning = $this->sessions->planning((string) $sessionId, $titles);
            if ($planning !== null) {
                $plannings[] = $planning;
            }
        }

        return $plannings;
    }
}
