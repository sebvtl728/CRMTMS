<?php

namespace App\Modules\Sessions\Planning;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Enrolments\EnrolmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/**
 * A placement period (stage en entreprise) of a session: common dates, and
 * per trainee a host entreprise and own dates (PlacementPeriodHost). With
 * an enrolment_id, the period is one trainee's own (stage individuel): the
 * group readers take common() periods only, a trainee's readers
 * visibleTo() his enrolment.
 * Outside the modules: never counted in hours; the generator creates no
 * séance on its common dates. Written by PlacementPeriods only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $training_session_id
 * @property string|null $enrolment_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string $label ≤ 120
 */
class PlacementPeriod extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'placement_period';

    protected $table = 'placement_periods';

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by'];

    /** @var list<string> */
    protected $fillable = ['training_session_id', 'enrolment_id', 'starts_on', 'ends_on', 'label'];

    protected static function booted(): void
    {
        static::creating(function (PlacementPeriod $period): void {
            $period->created_by ??= Auth::id();
            $period->updated_by ??= Auth::id();
        });
        static::updating(function (PlacementPeriod $period): void {
            if (Auth::id() !== null) {
                $period->updated_by = Auth::id();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    /**
     * @return HasMany<PlacementPeriodHost, $this>
     */
    public function hosts(): HasMany
    {
        return $this->hasMany(PlacementPeriodHost::class);
    }

    public function isIndividual(): bool
    {
        return $this->enrolment_id !== null;
    }

    /**
     * The periods of the whole group.
     *
     * @param  Builder<PlacementPeriod>  $query
     */
    public function scopeCommon(Builder $query): void
    {
        $query->whereNull('enrolment_id');
    }

    /**
     * The common periods and the trainee's own ones.
     *
     * @param  Builder<PlacementPeriod>  $query
     */
    public function scopeVisibleTo(Builder $query, string $enrolmentId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('enrolment_id')->orWhere('enrolment_id', $enrolmentId));
    }

    /**
     * Common periods and the stages of trainees still enrolled (neither
     * cancelled nor waitlisted): the stage of a trainee who left moves no
     * end, card or access, yet stays in the table (booklet pages kept).
     *
     * @param  Builder<PlacementPeriod>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('enrolment_id')->orWhereIn('enrolment_id', Enrolment::query()
            ->whereNotIn('status', EnrolmentStatus::values([EnrolmentStatus::Cancelled, EnrolmentStatus::Waitlisted]))->select('id')));
    }
}
