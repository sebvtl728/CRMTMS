<?php

namespace App\Modules\Sessions\Sessions;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\AttendanceClosure;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A session of a training of the catalogue (table training_sessions),
 * written by SessionWriter (number, DAS and hours from the training).
 * training_id, organisation_id: ids of the Catalogue and the Crm, read
 * through their public services only (Trainings, Crm\Public\Fiches).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number S-<AAAA>-<NNNN>, unique in the organisme
 * @property string|null $title « Commis de cuisine – entrée du 30 novembre 2026 » (optional, ≤ 150)
 * @property string $training_id
 * @property string $das_id the training's DAS (« Ses DAS » visibility)
 * @property string $kind intra|inter|individual (SessionKind)
 * @property string $modality_id « Modalités de formation » (reference item)
 * @property string|null $organisation_id the entreprise of an intra session (optional on an individual one)
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property bool $ends_on_auto the end is worked out from the hours and the séances (Planning\SessionEnd), not typed
 * @property string|null $planned_hours numeric(6,2) as a string
 * @property string $location_kind address|company|client|remote (SessionLocation)
 * @property string|null $location_company_id the company whose premises host it (company)
 * @property string|null $location_text the free place (none when a room is chosen)
 * @property string|null $room_id one of our rooms (company only)
 * @property string|null $color the planning colour (SessionColors)
 * @property int|null $capacity places of an inter session
 * @property string|null $responsible_user_id
 * @property SessionStatus $status stored state (see effectiveStatus())
 * @property string|null $cancel_reason_id
 * @property CarbonImmutable|null $cancelled_on
 * @property string|null $notes
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $deleted_at
 */
class TrainingSession extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'training_session';

    protected $table = 'training_sessions';

    /**
     * Free text that may describe a person: journaled without value.
     *
     * @var list<string>
     */
    protected array $auditPersonal = ['notes'];

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by'];

    /** @var list<string> */
    protected $fillable = [
        'title', 'training_id', 'das_id', 'kind', 'modality_id', 'organisation_id', 'starts_on', 'ends_on', 'ends_on_auto', 'planned_hours',
        'location_kind', 'location_text', 'location_company_id', 'room_id', 'capacity', 'responsible_user_id', 'status', 'notes',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'planned',
        'ends_on_auto' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (TrainingSession $session): void {
            $session->created_by ??= Auth::id();
            $session->updated_by ??= Auth::id();
        });
        static::updating(function (TrainingSession $session): void {
            if (Auth::id() !== null) {
                $session->updated_by = Auth::id();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'ends_on_auto' => 'boolean',
            'cancelled_on' => 'immutable_date',
            'planned_hours' => 'decimal:2',
            'capacity' => 'integer',
        ];
    }

    /**
     * The state on $today (a Paris day): « En cours » / « Terminée » from the
     * dates while planned or confirmed; « Terminée » on its last day once its
     * last month is closed (read only on that day).
     */
    public function effectiveStatus(CarbonImmutable $today): SessionStatus
    {
        $lastDay = $today->toDateString() === $this->ends_on->toDateString() && in_array($this->status, SessionStatus::SETTABLE, true);

        return $this->status->effective($this->starts_on, $this->ends_on, $today, $lastDay && $this->lastMonthClosed());
    }

    /** The Paris month of its last day is closed (Suivi › Clôture des mois). */
    public function lastMonthClosed(): bool
    {
        return AttendanceClosure::query()->where('training_session_id', $this->id)
            ->where('month', $this->ends_on->startOfMonth()->toDateString())->whereNotNull('closed_at')->exists();
    }

    /** SQL: the last month of the session row « training_sessions » is closed. */
    public const LAST_MONTH_CLOSED_SQL = "exists (select 1 from attendance_closures c where c.training_session_id = training_sessions.id and c.month = date_trunc('month', training_sessions.ends_on)::date and c.closed_at is not null)";

    public function isCancelled(): bool
    {
        return $this->status === SessionStatus::Cancelled;
    }

    /**
     * How the session reads wherever it appears: « <intitulé> (S-…) », or
     * « <formation> (S-…) » without a title ($trainingTitle: the title of its
     * training, read by the caller through Catalogue\Trainings).
     */
    public function label(?string $trainingTitle): string
    {
        return self::labelOf($this->title, $trainingTitle, $this->number);
    }

    public static function labelOf(?string $title, ?string $trainingTitle, string $number): string
    {
        $name = $title ?? $trainingTitle;

        return $name === null || $name === '' ? $number : "{$name} ({$number})";
    }

    /**
     * Today in Paris, as a date (the sessions' days are Paris days).
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Europe/Paris')->startOfDay();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
