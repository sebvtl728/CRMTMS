<?php

namespace App\Modules\Admissions\Candidatures;

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Admissions\InfoMeetings\InfoMeetingRegistrations;
use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A candidature (table candidatures): a CRM person (read through
 * Crm\Public only) applying to a training. Written by CandidatureWriter, its
 * stage changed by CandidatureTransitions only. The NIR is never stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number C-<AAAA>-<NNNN>
 * @property string $person_id
 * @property CandidatureStatus $status
 * @property Pathway|null $pathway null: undecided
 * @property string|null $training_id
 * @property string|null $rncp_code
 * @property string|null $target_session_id
 * @property string $das_id
 * @property string|null $responsible_user_id
 * @property string|null $created_by
 * @property string|null $origin_id référentiel contact_origin
 * @property string|null $prescriber_organisation_id
 * @property string|null $prescription_number
 * @property CarbonImmutable|null $prescribed_on
 * @property string|null $france_travail_id
 * @property string|null $last_diploma
 * @property array<string, string|null>|null $legal_representative
 * @property bool $rqth
 * @property string|null $adaptation_needs
 * @property CarbonImmutable|null $positioning_sent_on
 * @property CarbonImmutable|null $positioning_received_on
 * @property string|null $positioning_result
 * @property bool|null $positioning_required test asked: null follows the training (PositioningRequirement)
 * @property Carbon|null $interview_at
 * @property string|null $interviewer_user_id
 * @property string|null $interview_report
 * @property string|null $decision_reason_id référentiel candidature_refusal_reason
 * @property string|null $dossier_id
 * @property list<string>|null $dispensed_module_ids training modules the candidate is exempted from (booklet)
 * @property array<string, mixed> $custom_values
 * @property bool|null $france_travail_registered situation at entry (EntrySituation): null until answered
 * @property CarbonImmutable|null $france_travail_registered_on
 * @property bool|null $are_beneficiary
 * @property bool|null $rsa_beneficiary
 * @property bool|null $aah_beneficiary
 * @property bool|null $other_allowance_beneficiary
 * @property bool|null $recent_school_leaver
 * @property string|null $last_class_id référentiel region_last_class
 * @property int|null $last_class_year
 * @property string|null $certification_id référentiel region_certification
 * @property string|null $certification_level_id référentiel region_school_level
 * @property int|null $certification_year
 * @property string|null $last_job_title
 * @property string|null $socio_category_id référentiel region_socio_category
 * @property string|null $contract_type_id référentiel region_contract_type
 * @property string|null $contract_duration_id référentiel region_contract_duration
 * @property int|null $contract_end_year
 * @property string|null $professional_domain_id référentiel region_professional_domain
 * @property Carbon|null $anonymised_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Candidature extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'candidature';

    /** The sensitive data: only with admissions.sensitive.view. */
    /** Each sensitive field and the right that shows and writes it. */
    public const SENSITIVE_RIGHTS = ['rqth' => 'admissions.rqth.view', 'adaptation_needs' => 'admissions.adaptation.view', 'interview_report' => 'admissions.interview_report.view'];

    /**
     * Personal values: journaled without value.
     *
     * @var list<string>
     */
    protected array $auditPersonal = [
        'legal_representative', 'rqth', 'adaptation_needs', 'interview_report', 'positioning_result',
        'france_travail_id', 'last_diploma', 'custom_values', 'prescription_number',
        ...EntrySituation::PERSONAL,
    ];

    /** @var list<string> */
    protected array $auditIgnore = ['created_by'];

    /** @var list<string> */
    protected $fillable = [
        'person_id', 'number', 'info_meeting_id', 'info_meeting_attendance', 'training_id', 'rncp_code', 'target_session_id', 'das_id', 'responsible_user_id',
        'origin_id', 'prescriber_organisation_id', 'prescription_number', 'prescribed_on', 'france_travail_id', 'last_diploma', 'legal_representative', 'rqth',
        'adaptation_needs', 'positioning_sent_on', 'positioning_received_on', 'positioning_result', 'positioning_required', 'interview_at',
        'interviewer_user_id', 'interview_report', 'decision_reason_id', 'custom_values', 'pathway',
        ...EntrySituation::FIELDS,
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'identified',
        'rqth' => false,
        'custom_values' => '{}',
    ];

    protected static function booted(): void
    {
        static::creating(function (Candidature $candidature): void {
            $candidature->created_by ??= Auth::id();
        });
        // The history of its info meetings follows the current one (InfoMeetingRegistration).
        static::saved(fn (Candidature $candidature) => InfoMeetingRegistrations::sync($candidature));
    }

    protected function casts(): array
    {
        return [
            'status' => CandidatureStatus::class,
            'pathway' => Pathway::class,
            'legal_representative' => 'array',
            'rqth' => 'boolean',
            'prescribed_on' => 'immutable_date',
            'positioning_sent_on' => 'immutable_date',
            'positioning_received_on' => 'immutable_date',
            'positioning_required' => 'boolean',
            'interview_at' => 'datetime',
            'custom_values' => 'array',
            'dispensed_module_ids' => 'array',
            'anonymised_at' => 'datetime',
            ...array_fill_keys(EntrySituation::BOOLEANS, 'boolean'),
            ...array_fill_keys(EntrySituation::YEARS, 'integer'),
            'france_travail_registered_on' => 'immutable_date',
        ];
    }

    /** @return HasOne<AlternanceContract, $this> */
    public function contract(): HasOne
    {
        return $this->hasOne(AlternanceContract::class);
    }

    /** @return HasMany<CandidatureFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(CandidatureFile::class);
    }
}
