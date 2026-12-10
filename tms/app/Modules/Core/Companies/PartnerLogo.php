<?php

namespace App\Modules\Core\Companies;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A partner logo of a company (Région, FSE, OPCO…), offered on the contracts
 * and conventions it issues. Written by PartnerLogos only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $company_id
 * @property string $name
 * @property string $path private disk, tenants/<tenant>/companies/<company>/partners/<id>.<png|jpg>
 * @property bool $is_default checked by default when a document is issued
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PartnerLogo extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'company_partner_logos';

    /** @var list<string> */
    protected $fillable = ['company_id', 'name', 'path', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
