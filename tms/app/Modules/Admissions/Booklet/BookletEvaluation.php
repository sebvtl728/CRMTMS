<?php

namespace App\Modules\Admissions\Booklet;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * An A / ECA / NA mark of a skill of the competence grid, on the centre side
 * (a user) or the company side (the tutor, by his link). The skill is keyed
 * as Sessions FollowUpGrid::skillKey (the grid of the training has no ids).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidature_id
 * @property string $skill_key
 * @property string $side
 * @property string $level
 * @property string|null $updated_by
 */
class BookletEvaluation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'booklet_evaluation';

    public const LEVELS = ['A', 'ECA', 'NA'];

    public const SIDES = ['centre', 'company'];

    /**
     * Read only since the switch to the follow-up booklet of Sessions (spec
     * 2026-11-30 § 6): a row is never saved nor deleted through the model.
     * Only the take-over stamp (`taken_over_at`), the RGPD wipe and the
     * person merge write the table, in bulk, without the model; the table
     * goes in a later version.
     */
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('The apprenticeship booklet rows are read only: the follow-up booklet holds the booklet.');
        static::saving($refuse);
        static::deleting($refuse);
    }

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];
}
