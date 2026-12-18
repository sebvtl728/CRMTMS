<?php

namespace App\Modules\Connectors\Opco;

/** The states of a dossier in the OPCO API (CerfaEtat, spelling of origin kept). */
enum OpcoDossierState: string
{
    case Transmitted = 'TRANSMIS';
    case Instructing = 'EN_COURS_INSTRUCTION';
    case Committed = 'ENGAGE';
    case Cancelled = 'ANNULE';
    case Refused = 'REFUSE';
    case Broken = 'RUTPURE';
    case Settled = 'SOLDE';

    public function label(): string
    {
        return match ($this) {
            self::Transmitted => 'Transmis',
            self::Instructing => 'En cours d\'instruction',
            self::Committed => 'Engagé',
            self::Cancelled => 'Annulé',
            self::Refused => 'Refusé',
            self::Broken => 'Rompu',
            self::Settled => 'Soldé',
        };
    }

    /** French label of an API state; an unknown one is shown as it is. */
    public static function labelOf(string $state): string
    {
        return self::tryFrom($state)?->label() ?? $state;
    }
}
