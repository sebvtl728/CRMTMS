<?php

namespace App\Modules\Marches;

use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;

/**
 * Settings of the organisme for public commitments (spec M2 § 7), in
 * tenants.settings['marches']: the notice before the end of a commitment
 * or of an order (days, 1 to 365, default 30), and before the deadline of an
 * appel d'offres (days, 1 to 60, default 7, spec M3). Read again on each call (the
 * tenant of the context is kept in memory for a whole request or job).
 */
final class MarchesSettings
{
    public const DEFAULT_NOTICE = 30;

    public const MAX_NOTICE = 365;

    public const DEFAULT_TENDER_NOTICE = 7;

    public const MAX_TENDER_NOTICE = 60;

    public static function tenderNoticeDays(): int
    {
        $value = data_get(self::tenant()->settings ?? [], 'marches.tender_notice_days');

        return is_int($value) && $value >= 1 && $value <= self::MAX_TENDER_NOTICE ? $value : self::DEFAULT_TENDER_NOTICE;
    }

    public static function setTenderNoticeDays(int $days): void
    {
        $tenant = self::tenant();
        $settings = $tenant->settings ?? [];
        $settings['marches'] = [...($settings['marches'] ?? []), 'tender_notice_days' => $days];
        $tenant->forceFill(['settings' => $settings])->save();
    }

    public static function endingNoticeDays(): int
    {
        $value = data_get(self::tenant()->settings ?? [], 'marches.ending_notice_days');

        return is_int($value) && $value >= 1 && $value <= self::MAX_NOTICE ? $value : self::DEFAULT_NOTICE;
    }

    public static function setEndingNoticeDays(int $days): void
    {
        $tenant = self::tenant();
        $settings = $tenant->settings ?? [];
        $settings['marches'] = [...($settings['marches'] ?? []), 'ending_notice_days' => $days];
        $tenant->forceFill(['settings' => $settings])->save();
    }

    private static function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(app(TenantContext::class)->id());
    }
}
