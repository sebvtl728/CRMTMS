<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A company visit of the trainer to an apprentice (the parcours of a person
 * in a dossier): date and points discussed (the signatures of the visit
 * stay by hand on the PDF). The points are personal: never journaled in
 * clear.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $dossier_id
 * @property string $person_id
 * @property CarbonImmutable $visited_on
 * @property string|null $points
 * @property string|null $trainer_user_id
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $deleted_at
 */
class FollowUpVisit extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'follow_up_visit';

    public const MAX_POINTS = 3000;

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['points'];

    protected function casts(): array
    {
        return ['visited_on' => 'immutable_date', 'deleted_at' => 'immutable_datetime'];
    }
}
