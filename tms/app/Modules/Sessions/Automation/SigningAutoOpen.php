<?php

namespace App\Modules\Sessions\Automation;

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Sessions\Attendance\Signing\AttendanceSigning;
use App\Modules\Sessions\Attendance\Signing\Halves;
use App\Modules\Sessions\Attendance\Signing\SignSlot;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The online signing opened every morning (2026-11-30): each half-day of
 * today (Paris) holding a planned séance of a live session gets its slot
 * opened, without author, so that the trainer only shows the QR code and a
 * forgotten opening never leaves a day without signatures. A half-day
 * already opened, closed or validated is left as it is (its QR code keeps
 * working). A refusal (closed month, cancelled session) skips that one.
 */
final class SigningAutoOpen
{
    public function __construct(private readonly AttendanceSigning $signing) {}

    /** The half-days opened. */
    public function run(CarbonImmutable $today): int
    {
        if (! AutomationSettings::signingOpen()) {
            return 0;
        }
        $date = $today->setTimezone('Europe/Paris')->toDateString();
        $seances = Seance::query()->where('date', $date)->where('status', Seance::PLANNED)
            ->whereIn('training_session_id', TrainingSession::query()->where('status', '!=', 'cancelled')->select('id'))
            ->get(['training_session_id', 'starts_at', 'ends_at', 'date']);
        $halves = [];
        foreach ($seances as $seance) {
            foreach (Halves::of($seance->start(), $seance->end()) as $half) {
                $halves[$seance->training_session_id.'|'.$half] = [$seance->training_session_id, $half];
            }
        }
        if ($halves === []) {
            return 0;
        }
        $existing = SignSlot::query()->where('date', $date)->whereIn('training_session_id', array_unique(array_column($halves, 0)))
            ->get(['training_session_id', 'half'])->mapWithKeys(fn (SignSlot $s) => [$s->training_session_id.'|'.$s->half => true]);
        $sessions = TrainingSession::query()->whereKey(array_unique(array_column($halves, 0)))->get()->keyBy('id');
        $opened = 0;
        foreach ($halves as $key => [$sessionId, $half]) {
            if (isset($existing[$key]) || ! $sessions->has($sessionId)) {
                continue;
            }
            try {
                $this->signing->open($sessions[$sessionId], $date, $half, null);
                $opened++;
            } catch (UserFacingHttpException $e) {
                Log::info('Signing not opened automatically.', ['session' => $sessionId, 'half' => $half, 'reason' => $e->getStatusCode()]);
            }
        }

        return $opened;
    }
}
