<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The template a training uses (one at most per training and kind).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $template_id
 * @property string $training_id
 * @property BookletKind $kind
 */
class BookletTemplateTraining extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_template_training';

    protected $table = 'follow_up_template_trainings';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['kind' => BookletKind::class];
    }
}
