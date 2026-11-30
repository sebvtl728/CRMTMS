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
 * by BookletGrid::skillKey (the grid of the training has no ids).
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
     * The centre part lives in the follow-up booklet of Sessions (spec
     * 2026-11-30 § 6): a centre row is never written here any more (the
     * older ones stay, read only; the anonymisation updates them in bulk).
     */
    protected static function booted(): void
    {
        static::saving(function (self $m): void {
            if ($m->side === 'centre') {
                throw new LogicException('Centre booklet rows are written in the follow-up booklet.');
            }
        });
    }

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];
}
