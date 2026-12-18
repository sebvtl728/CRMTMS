<?php

namespace App\Modules\Opco\Billing;

/**
 * Pure: where an instalment of an OPCO dossier stands for the billing.
 * Never proposes to bill an instalment opened before the switch date, nor
 * one the OPCO already pays or instructs (billed outside Octopus).
 */
final class InstalmentStatus
{
    public const UPCOMING = 'upcoming';

    public const BEFORE_SWITCH = 'before_switch';

    public const OUTSIDE = 'outside';

    public const PORTAL = 'portal';

    public const OPEN = 'open';

    public const DRAFTED = 'drafted';

    public const INVOICED = 'invoiced';

    public const TRANSMITTED = 'transmitted';

    public const PAID = 'paid';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::UPCOMING => 'À venir',
            self::BEFORE_SWITCH => 'Facturée hors Octopus (bascule)',
            self::OUTSIDE => 'Facturée hors Octopus',
            self::PORTAL => 'Facturée sur le portail',
            self::OPEN => 'Ouverte',
            self::DRAFTED => 'Brouillon',
            self::INVOICED => 'Facturée',
            self::TRANSMITTED => 'Transmise',
            self::PAID => 'Réglée',
        ];
    }

    /**
     * @param  array{opens_on: ?string, paid_cents: int, pending_cents: int, portal_billed_at: mixed}  $i
     * @param  array{status: string, net_ht_cents: int}|null  $invoice  the latest piece of Finance for the instalment
     * @param  array{status: string, etat: ?string}|null  $transmission
     */
    public static function of(array $i, string $switchOn, string $today, ?array $invoice, ?array $transmission): string
    {
        if ($transmission !== null && $transmission['etat'] === 'REGLE') {
            return self::PAID;
        }
        if ($transmission !== null && $transmission['status'] === 'sent') {
            return self::TRANSMITTED;
        }
        if ($invoice !== null && $invoice['status'] !== 'draft' && $invoice['net_ht_cents'] > 0) {
            return self::INVOICED;
        }
        if ($invoice !== null && $invoice['status'] === 'draft') {
            return self::DRAFTED;
        }
        if ($i['portal_billed_at'] !== null) {
            return self::PORTAL;
        }
        if ($i['opens_on'] !== null && $i['opens_on'] < $switchOn) {
            return self::BEFORE_SWITCH;
        }
        if ($i['paid_cents'] > 0 || $i['pending_cents'] > 0) {
            return self::OUTSIDE;
        }

        return $i['opens_on'] !== null && $i['opens_on'] <= $today ? self::OPEN : self::UPCOMING;
    }
}
