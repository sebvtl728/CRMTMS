<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A session filed under a lot (one lot per session). It counts no place;
 * it proposes the lot to the fundings of its trainees.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $lot_id
 * @property string $training_session_id
 * @property string|null $created_by
 */
class CommitmentSessionLink extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_session_link';

    protected $table = 'commitment_session_links';

    /** @var list<string> */
    protected $fillable = ['lot_id', 'training_session_id', 'created_by', 'region_action_number'];
}
