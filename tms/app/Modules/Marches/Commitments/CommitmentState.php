<?php

namespace App\Modules\Marches\Commitments;

/** Where a commitment stands on a Paris day: never stored, read from its dates. */
enum CommitmentState: string
{
    case Upcoming = 'upcoming';
    case Current = 'current';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Upcoming => 'À venir',
            self::Current => 'En cours',
            self::Ended => 'Terminé',
        };
    }
}
