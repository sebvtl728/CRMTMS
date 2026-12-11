<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Crm\Public\Opportunities;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The deadline of the open appels d'offres (spec M3 § 6): one e-mail to the
 * responsible 7 days before (Paris days), one 2 days before. Each is marked
 * in deadline_notice_sent as « deadline (ISO, Paris) : threshold », so a
 * second run sends nothing and a moved deadline sends again. A run missed
 * catches up with the closest threshold only.
 */
final class TenderDeadlines
{
    /** @var list<int> thresholds in days, widest first */
    public const THRESHOLDS = [7, 2];

    public function __construct(private readonly Opportunities $opportunities) {}

    /** E-mails queued for the organisme of the context. */
    public function run(CarbonImmutable $now): int
    {
        $today = $now->setTimezone('Europe/Paris')->startOfDay();
        $tenders = Tender::query()->whereNotNull('deadline_at')
            ->where('deadline_at', '>=', $today)->where('deadline_at', '<', $today->addDays(self::THRESHOLDS[0] + 1))
            ->get(['id', 'opportunity_id', 'deadline_at']);
        $open = array_filter($this->opportunities->summaries($tenders->pluck('opportunity_id')->unique()->values()->all()),
            fn (array $o) => $o['open'] && $o['responsible_user_id'] !== null);

        $sent = 0;
        foreach ($tenders as $tender) {
            if (! isset($open[$tender->opportunity_id])) {
                continue;
            }
            $deadline = CarbonImmutable::instance($tender->deadline_at)->setTimezone('Europe/Paris');
            $days = (int) $today->diffInDays($deadline->startOfDay());
            $threshold = self::threshold($days);
            if ($threshold === null) {
                continue;
            }
            $key = $deadline->toIso8601String().':'.$threshold;
            $sent += DB::transaction(function () use ($tender, $key, $days): int {
                $locked = Tender::query()->lockForUpdate()->find($tender->id);
                $marks = $locked === null ? [] : ($locked->deadline_notice_sent ?? []);
                if ($locked === null || in_array($key, $marks, true)) {
                    return 0;
                }
                $locked->forceFill(['deadline_notice_sent' => [...$marks, $key]])->save();
                SendTenderDeadline::dispatch($locked->id, $days)->afterCommit();

                return 1;
            });
        }

        return $sent;
    }

    /** The closest threshold reached $days before the deadline, null when none. */
    private static function threshold(int $days): ?int
    {
        $reached = array_filter(self::THRESHOLDS, fn (int $t) => $days <= $t);

        return $reached === [] ? null : min($reached);
    }
}
