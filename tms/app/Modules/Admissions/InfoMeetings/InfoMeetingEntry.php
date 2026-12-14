<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record received at an information meeting: typed by the attendee on the
 * public form (public) or by a manager (staff). The typed data stay
 * encrypted while « à vérifier » and are erased once validated (they then
 * live in the CRM person and the candidatures). Not journaled: personal.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $info_meeting_id
 * @property string $status pending | validated | discarded
 * @property string $source public | staff
 * @property array<string, mixed>|null $data
 * @property CarbonImmutable $consent_at
 * @property CarbonImmutable $submitted_at
 * @property string|null $entered_by
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $discard_reason
 * @property string|null $candidature_id the candidature of a personal link (« Faire remplir sa fiche »)
 * @property string|null $person_id
 * @property list<string> $candidature_ids
 * @property-read InfoMeeting|null $meeting
 */
class InfoMeetingEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const VALIDATED = 'validated';

    public const DISCARDED = 'discarded';

    public const PUBLIC = 'public';

    public const STAFF = 'staff';

    /** @var list<string> */
    protected $fillable = ['status', 'source', 'data', 'consent_at', 'submitted_at', 'entered_by', 'candidature_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::PENDING, 'candidature_ids' => '[]'];

    protected function casts(): array
    {
        return [
            'data' => 'encrypted:array',
            'candidature_ids' => 'array',
            'consent_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<InfoMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(InfoMeeting::class, 'info_meeting_id');
    }
}
