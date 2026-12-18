<?php

namespace App\Modules\Core\Companies;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An establishment of a company (its own SIRET), written by
 * CompanyEstablishments only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $company_id
 * @property string $label
 * @property string $siret
 * @property string|null $address_line1
 * @property string|null $address_postal_code
 * @property string|null $address_city
 * @property string|null $uai
 */
class CompanyEstablishment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'company_establishments';

    /** @var list<string> */
    protected $fillable = ['company_id', 'label', 'siret', 'address_line1', 'address_postal_code', 'address_city', 'uai'];
}
