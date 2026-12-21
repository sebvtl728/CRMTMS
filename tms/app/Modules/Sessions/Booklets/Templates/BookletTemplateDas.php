<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The template used by the trainings of a DAS that have none of their own
 * (one at most per DAS and kind).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $template_id
 * @property string $das_id
 * @property BookletKind $kind
 */
class BookletTemplateDas extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_template_das';

    protected $table = 'follow_up_template_das';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['kind' => BookletKind::class];
    }
}
