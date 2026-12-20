<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Automation\AutomationSends;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\CompanyAutomation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reminders of the opening at J+7 and J+14 of a signer's first link while it
 * is still open and his (setting « Livret d'apprentissage », run by
 * CompanyAutomation): a new link, the former one dies; each reminder is
 * claimed once (`booklet_reminder`, commitment, `opening:<n>`), given back
 * when nothing could leave.
 */
final class OpeningReminders
{
    public function __construct(
        private readonly BookletOpening $opening,
        private readonly OpeningAnswering $answering,
        private readonly Fiches $fiches,
    ) {}

    public function run(CarbonImmutable $today): int
    {
        $sent = 0;
        $rows = Commitment::query()->whereNull('signed_at')->whereNotNull('token_hash')->where('expires_at', '>', now())->get();
        $booklets = FollowUpBooklet::query()->whereKey($rows->pluck('booklet_id')->unique()->values()->all())->get()->keyBy('id');
        $people = $this->fiches->personLabels(array_values(array_unique([...$rows->pluck('person_id')->filter()->all(), ...$booklets->pluck('person_id')->all()])));
        $gone = fn (?string $id): bool => $id !== null && ($people[$id]['trashed'] ?? true);
        foreach ($rows as $row) {
            $booklet = $booklets->get($row->booklet_id);
            $days = (int) ($row->first_sent_at ?? CarbonImmutable::now())->setTimezone('Europe/Paris')->startOfDay()->diffInDays($today, false);
            $due = array_keys(array_filter(CompanyAutomation::REMINDER_DAYS, fn (int $after) => $days >= $after));
            if ($booklet === null || $due === [] || $gone($booklet->person_id) || $gone($row->person_id)) {
                continue;
            }
            $signer = $this->answering->signer($row, $booklet);
            if ($signer === null) {
                continue;
            }
            $claimed = array_values(array_filter($due, fn (int $n) => AutomationSends::claim(AutomationSends::BOOKLET_REMINDER, $row->id, 'opening:'.$n)));
            if ($claimed === []) {
                continue;
            }
            try {
                $this->opening->send($booklet->dossier_id, $booklet->person_id, $signer['key'], null);
                $sent++;
            } catch (Throwable $e) {
                foreach ($claimed as $n) {
                    AutomationSends::release(AutomationSends::BOOKLET_REMINDER, $row->id, 'opening:'.$n);
                }
                if (! $e instanceof UserFacingHttpException) {
                    Log::warning('Automatic booklet opening reminder skipped.', ['commitment' => $row->id, 'error' => $e::class]);
                }
            }
        }

        return $sent;
    }
}
