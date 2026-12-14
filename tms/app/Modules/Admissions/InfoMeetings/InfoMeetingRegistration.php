<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A candidature registered to an information meeting, kept after a move
 * (history of the figures). candidatures.info_meeting_id is the current one.
 *
 * @property string $id
 * @property string $info_meeting_id
 * @property string $candidature_id
 * @property string|null $attendance present|absent
 * @property CarbonImmutable|null $reminded_at
 * @property string|null $reminder_status pending|sent|failed
 * @property string|null $moved_to_meeting_id
 * @property CarbonImmutable|null $moved_at
 */
class InfoMeetingRegistration extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['info_meeting_id', 'candidature_id', 'attendance', 'reminded_at', 'reminder_status', 'moved_to_meeting_id', 'moved_at'];

    protected function casts(): array
    {
        return ['reminded_at' => 'immutable_datetime', 'moved_at' => 'immutable_datetime'];
    }
}
