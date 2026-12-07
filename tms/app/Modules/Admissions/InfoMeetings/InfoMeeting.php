<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * An information meeting (« info collective ») of a DAS: the trainings it
 * presents (info_meeting_trainings, in the order chosen), the public link of
 * the day (sha256 of the token; the token encrypted to show the QR again)
 * and the records received (InfoMeetingEntry). No personal data.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $title
 * @property string $das_id
 * @property string|null $origin_id origin given to the candidatures (contact_origin)
 * @property string|null $responsible_user_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $location
 * @property string|null $token_hash
 * @property string|null $token_encrypted
 * @property CarbonImmutable|null $link_closed_at
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $deleted_at
 */
class InfoMeeting extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'info_meeting';

    public const TRAININGS_TABLE = 'info_meeting_trainings';

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by', 'token_hash', 'token_encrypted'];

    /** @var list<string> */
    protected $fillable = ['title', 'das_id', 'origin_id', 'responsible_user_id', 'starts_at', 'ends_at', 'location'];

    /** @var list<string> */
    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'link_closed_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'token_encrypted' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (InfoMeeting $meeting): void {
            $meeting->created_by ??= Auth::id();
            $meeting->updated_by ??= Auth::id();
        });
        static::updating(function (InfoMeeting $meeting): void {
            if (Auth::id() !== null) {
                $meeting->updated_by = Auth::id();
            }
        });
    }

    /** @return HasMany<InfoMeetingEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(InfoMeetingEntry::class);
    }

    /**
     * The trainings presented, in the order chosen.
     *
     * @return list<string>
     */
    public function trainingIds(): array
    {
        /** @var list<string> */
        return DB::table(self::TRAININGS_TABLE)->where('info_meeting_id', $this->id)->orderBy('position')->pluck('training_id')->all();
    }

    /** The Paris day of the meeting, Y-m-d. */
    public function day(): string
    {
        return $this->starts_at->setTimezone('Europe/Paris')->format('Y-m-d');
    }
}
