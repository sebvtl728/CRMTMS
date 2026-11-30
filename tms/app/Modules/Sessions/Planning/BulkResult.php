<?php

namespace App\Modules\Sessions\Planning;

/**
 * What a change of a day or a week of his planning did: the séances
 * changed and those left as they were, by reason (« Dispenser toute la
 * semaine » never fails on one locked séance).
 */
final class BulkResult
{
    public const REASONS = [
        'attendance' => 'présence déjà saisie',
        'closed' => 'mois clôturé',
        'module' => 'module déjà dispensé',
        'added' => 'rattrapage',
        'cancelled' => 'séance annulée',
    ];

    /** @var array<string, int> */
    public array $skipped = [];

    public int $done = 0;

    public function skip(string $reason): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
    }

    /**
     * « 4 séances dispensées, 1 ignorée (présence déjà saisie). »
     *
     * @param  array{0: string, 1: string}  $done  singular and plural, « séance dispensée » / « séances dispensées »
     */
    public function message(array $done, string $nothing): string
    {
        $ignored = array_sum($this->skipped);
        if ($this->done === 0 && $ignored === 0) {
            return $nothing;
        }
        $text = $this->done.' '.($this->done > 1 ? $done[1] : $done[0]);
        if ($ignored > 0) {
            $reasons = array_map(fn (string $key) => self::REASONS[$key], array_keys(array_intersect_key(self::REASONS, $this->skipped)));
            $text .= ', '.$ignored.' '.($ignored > 1 ? 'ignorées' : 'ignorée').' ('.implode(', ', $reasons).')';
        }

        return $text.'.';
    }
}
