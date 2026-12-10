<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A training a lot covers (none: the lot covers any training).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $lot_id
 * @property string $training_id
 */
class CommitmentLotTraining extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_lot_training';

    protected $table = 'commitment_lot_trainings';

    /** @var list<string> */
    protected $fillable = ['lot_id', 'training_id'];
}
