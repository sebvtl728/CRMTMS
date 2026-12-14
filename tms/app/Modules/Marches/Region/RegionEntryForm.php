<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The Région form of an enrolment (Marchés M6b): what the trainee import
 * needs and the CRM does not hold. Every free value is personal (masked in
 * the audit); the booleans are null until answered.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $enrolment_id
 * @property string $person_id
 * @property string|null $street_number
 * @property string|null $street_extension_id
 * @property string|null $street_type_id
 * @property string|null $street_label
 * @property string|null $address_complement
 * @property string|null $address_mention
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $cedex
 * @property string|null $insee_code
 * @property string|null $other_info
 * @property string|null $general_objective_id
 * @property string|null $professional_situation_id
 * @property bool|null $france_travail_registered
 * @property Carbon|null $france_travail_registered_on
 * @property string|null $france_travail_regional_id
 * @property string|null $france_travail_national_id
 * @property string|null $ale_code
 * @property bool|null $are_beneficiary
 * @property bool|null $other_allowance_beneficiary
 * @property bool|null $rsa_beneficiary
 * @property bool|null $aah_beneficiary
 * @property string|null $boe_id
 * @property bool|null $recent_school_leaver
 * @property string|null $school_level_id
 * @property string|null $last_class_id
 * @property int|null $last_class_year
 * @property string|null $certification_id
 * @property string|null $certification_level_id
 * @property int|null $certification_year
 * @property string|null $last_job_title
 * @property string|null $socio_category_id
 * @property string|null $contract_type_id
 * @property int|null $contract_end_year
 * @property string|null $contract_duration_id
 * @property string|null $professional_domain_id
 * @property string|null $public_category_id
 * @property bool|null $remunerated
 * @property string|null $remuneration_type_id
 * @property string|null $social_protection_id
 * @property Carbon|null $saved_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $exported_at
 * @property string|null $updated_by
 */
class RegionEntryForm extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'region_entry_form';

    /** Columns of a Région list => the list. */
    public const LISTS = [
        'street_extension_id' => 'region_street_extension',
        'street_type_id' => 'region_street_type',
        'general_objective_id' => 'region_general_objective',
        'professional_situation_id' => 'region_professional_situation',
        'boe_id' => 'region_boe',
        'school_level_id' => 'region_school_level',
        'last_class_id' => 'region_last_class',
        'certification_id' => 'region_certification',
        'certification_level_id' => 'region_school_level',
        'socio_category_id' => 'region_socio_category',
        'contract_type_id' => 'region_contract_type',
        'contract_duration_id' => 'region_contract_duration',
        'professional_domain_id' => 'region_professional_domain',
        'public_category_id' => 'region_public_category',
        'remuneration_type_id' => 'region_remuneration_type',
        'social_protection_id' => 'region_social_protection',
    ];

    public const BOOLEANS = [
        'france_travail_registered', 'are_beneficiary', 'other_allowance_beneficiary', 'rsa_beneficiary',
        'aah_beneficiary', 'recent_school_leaver', 'remunerated',
    ];

    /** Free values, with their maximum length. */
    public const TEXTS = [
        'street_number' => 5, 'street_label' => 255, 'address_complement' => 255, 'address_mention' => 255,
        'postal_code' => 5, 'city' => 100, 'cedex' => 5, 'insee_code' => 5, 'other_info' => 255,
        'france_travail_regional_id' => 15, 'france_travail_national_id' => 15, 'ale_code' => 15, 'last_job_title' => 255,
    ];

    public const YEARS = ['last_class_year', 'certification_year', 'contract_end_year'];

    protected $table = 'region_entry_forms';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = [
        'street_number', 'street_label', 'address_complement', 'address_mention', 'postal_code', 'city', 'cedex', 'insee_code',
        'other_info', 'france_travail_registered_on', 'france_travail_regional_id', 'france_travail_national_id', 'ale_code',
        'last_job_title', 'boe_id', 'last_class_year', 'certification_year', 'contract_end_year',
        // Allowances (AAH above all) say as much as the BOE: masked like it.
        'are_beneficiary', 'other_allowance_beneficiary', 'rsa_beneficiary', 'aah_beneficiary',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...array_fill_keys(self::BOOLEANS, 'boolean'),
            ...array_fill_keys(self::YEARS, 'integer'),
            'france_travail_registered_on' => 'date',
            'saved_at' => 'datetime',
            'completed_at' => 'datetime',
            'exported_at' => 'datetime',
        ];
    }
}
