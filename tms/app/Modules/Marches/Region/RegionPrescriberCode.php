<?php

namespace App\Modules\Marches\Region;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The Région prescriber code of an organisation (Marchés M6b): the type of
 * the Région list (region_prescriber_type), the department and the key the
 * Région gives it. One per organisation.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organisation_id
 * @property string $prescriber_type_id
 * @property string|null $department
 * @property string|null $region_key
 * @property string|null $updated_by
 */
class RegionPrescriberCode extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'region_prescriber_code';

    protected $table = 'region_prescriber_codes';

    /** @var list<string> */
    protected $fillable = ['organisation_id', 'prescriber_type_id', 'department', 'region_key', 'updated_by'];
}
