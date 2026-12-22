<?php

namespace App\Modules\Sessions\Archive;

use Carbon\CarbonImmutable;

/** « Excel (S-2026-0012), du 02/11/2026 au 04/11/2026 »: a session named outside its page. */
final class SessionTitle
{
    /** @param  array{label: string, starts_on: string, ends_on: string}  $session  a SessionLookup row */
    public static function of(array $session): string
    {
        $day = fn (string $d): string => CarbonImmutable::parse($d)->format('d/m/Y');

        return "{$session['label']}, ".($session['starts_on'] === $session['ends_on']
            ? 'le '.$day($session['starts_on']) : 'du '.$day($session['starts_on']).' au '.$day($session['ends_on']));
    }
}
