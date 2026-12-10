<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A funding of the buyer linked to a lot (one lot per funding): the
 * trainees it covers hold the places of the lot.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $lot_id
 * @property string $funding_id
 * @property string|null $created_by
 */
class CommitmentFundingLink extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_funding_link';

    protected $table = 'commitment_funding_links';

    /** @var list<string> */
    protected $fillable = ['lot_id', 'funding_id', 'created_by'];
}
