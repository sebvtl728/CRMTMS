<?php

namespace App\Modules\Telephonie\Extensions;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The user of the phone system an account of the organisme is.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $phone_user_id identifier given by the phone system
 * @property string $phone_name name read when the link was made
 */
class PhoneExtension extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'phone_extension';

    /** @var list<string> */
    protected array $auditPersonal = ['phone_name'];

    /** @var list<string> */
    protected $fillable = ['user_id', 'phone_user_id', 'phone_name'];
}
