<?php

namespace App\Modules\Marches\Todo;

use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\MarchesSettings;
use App\Modules\Marches\Tenders\Tender;
use Carbon\CarbonImmutable;

/**
 * « À traiter » (spec M3 § 6): the open appels d'offres a user is responsible
 * for whose deadline is within the notice, or within 7 days with a document
 * still missing.
 */
final class TendersTodo
{
    public const MISSING_DAYS = 7;

    public static function register(): void
    {
        TodoSources::register('marches.tenders', 'Marchés', 'Appels d\'offres dont vous êtes responsable à déposer bientôt', 'crm.opportunities.view',
            fn (User $u): int => self::count($u),
            fn (User $u): string => '/crm/opportunities/kanban?kind=tender&mine=1');
    }

    public static function count(User $user): int
    {
        $now = CarbonImmutable::now('Europe/Paris');
        $notice = MarchesSettings::tenderNoticeDays();
        $until = $now->startOfDay()->addDays(max($notice, self::MISSING_DAYS) + 1);
        $tenders = Tender::query()->withCount(['documents as missing_count' => fn ($q) => $q->where('provided', false)])
            ->whereNotNull('deadline_at')->where('deadline_at', '>=', $now)->where('deadline_at', '<', $until)->get();
        $mine = array_filter(app(Opportunities::class)->summaries($tenders->pluck('opportunity_id')->unique()->values()->all()),
            fn (array $o) => $o['open'] && $o['responsible_user_id'] === $user->getKey());

        return $tenders->filter(function (Tender $t) use ($mine, $now, $notice): bool {
            if (! isset($mine[$t->opportunity_id])) {
                return false;
            }
            $days = (int) $now->startOfDay()->diffInDays(CarbonImmutable::instance($t->deadline_at)->setTimezone('Europe/Paris')->startOfDay());

            return $days <= $notice || ($days <= self::MISSING_DAYS && (int) $t->getAttribute('missing_count') > 0);
        })->count();
    }
}
