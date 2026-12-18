<?php

namespace App\Modules\Connectors\Opco;

/** The states of an invoice in the OPCO API (FactureEtat). */
enum OpcoInvoiceState: string
{
    case Transmitted = 'TRANSMIS';
    case Paying = 'EN_COURS_REGLEMENT';
    case Paid = 'REGLE';
    case Blocked = 'BLOQUE';
    case Refused = 'REFUSE';
    case Cancelled = 'ANNULE';
    case Reminded = 'RELANCE';

    public function label(): string
    {
        return match ($this) {
            self::Transmitted => 'Transmise',
            self::Paying => 'En cours de règlement',
            self::Paid => 'Réglée',
            self::Blocked => 'Bloquée',
            self::Refused => 'Refusée',
            self::Cancelled => 'Annulée',
            self::Reminded => 'Relancée',
        };
    }

    public static function labelOf(string $state): string
    {
        return self::tryFrom($state)?->label() ?? $state;
    }
}
