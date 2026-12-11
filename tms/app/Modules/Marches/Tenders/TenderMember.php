<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Another member of the groupement answering an appel d'offres (spec M3
 * § 4): its fiche, its role (tender_role) and its share (percent).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $tender_id
 * @property string $organisation_id
 * @property string $role_id
 * @property string|null $share
 */
class TenderMember extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'tender_member';

    protected $table = 'tender_members';

    /** @var list<string> */
    protected $fillable = ['tender_id', 'organisation_id', 'role_id', 'share'];
}
