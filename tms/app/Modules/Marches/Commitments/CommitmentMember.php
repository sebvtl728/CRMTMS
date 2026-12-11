<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Another member of the groupement holding a commitment (spec M3 § 8.3):
 * its fiche, its role (tender_role) and its share (percent). M4 reads it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commitment_id
 * @property string $organisation_id
 * @property string $role_id
 * @property string|null $share
 */
class CommitmentMember extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_member';

    protected $table = 'commitment_members';

    /** @var list<string> */
    protected $fillable = ['commitment_id', 'organisation_id', 'role_id', 'share'];
}
