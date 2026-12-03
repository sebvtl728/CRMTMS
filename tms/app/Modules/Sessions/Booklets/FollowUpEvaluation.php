<?php

namespace App\Modules\Sessions\Booklets;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An A / ECA / NA mark of a skill of the competence grid for a trainee of a
 * dossier, on the centre, company or placement side (placement: per period).
 * The skill is keyed by the sha256 of its normalised path (the grid of the
 * training has no ids).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $dossier_id
 * @property string $person_id
 * @property string $skill_key
 * @property string $side
 * @property string|null $placement_period_id
 * @property string $level
 * @property string|null $updated_by
 */
class FollowUpEvaluation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_evaluation';

    public const LEVELS = ['A', 'ECA', 'NA'];

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];
}
