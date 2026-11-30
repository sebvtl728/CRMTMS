<?php

namespace App\Modules\Finance\Funders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The billing rules of a funder (spec 2026-11-30 § 2.2): one row per
 * entreprise fiche of the CRM, created at the first change by
 * FunderProfiles. Without a row the defaults of the organisme apply.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organisation_id the funder's fiche (Crm\Public\Funders)
 * @property bool $pays_directly pays the organisme (true) or refunds the client
 * @property bool $chorus_pro its invoices are deposited on Chorus Pro
 * @property string|null $chorus_siret the recipient structure on Chorus Pro (otherwise the fiche's SIRET)
 * @property string|null $chorus_service_code
 * @property int|null $payment_terms_days null: the issuing company's
 * @property string|null $required_documents what to attach to its invoices (free text)
 * @property string|null $billing_contact_name
 * @property string|null $billing_contact_email
 * @property string|null $billing_contact_phone
 * @property string|null $notes
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FunderProfile extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'funder_profile';

    /**
     * A contact of the funder and free notes: journaled without value.
     *
     * @var list<string>
     */
    protected array $auditPersonal = ['billing_contact_name', 'billing_contact_email', 'billing_contact_phone', 'notes'];

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by'];

    /** @var list<string> */
    protected $fillable = [
        'organisation_id', 'pays_directly', 'chorus_pro', 'chorus_siret', 'chorus_service_code', 'payment_terms_days',
        'required_documents', 'billing_contact_name', 'billing_contact_email', 'billing_contact_phone', 'notes',
        'created_by', 'updated_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'pays_directly' => true,
        'chorus_pro' => false,
    ];

    protected function casts(): array
    {
        return [
            'pays_directly' => 'boolean',
            'chorus_pro' => 'boolean',
            'payment_terms_days' => 'integer',
        ];
    }
}
