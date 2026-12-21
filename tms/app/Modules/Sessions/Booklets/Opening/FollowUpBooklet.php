<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Sessions\Booklets\Templates\BookletKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The opening of the apprenticeship booklet of a parcours (one per dossier
 * and person): the copy of the template frozen at the first sending
 * (BookletTemplates::content), the centre's visa and the archived PDFs (a
 * new one when someone signs after the visa; none is ever replaced).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $dossier_id
 * @property string $person_id
 * @property string|null $template_id
 * @property BookletKind $kind that of the template, frozen with the content
 * @property array<string, mixed> $content
 * @property CarbonImmutable $opened_on
 * @property CarbonImmutable|null $visa_at
 * @property string|null $visa_by
 * @property list<array{id: string, path: string, sha256: string, at: string}> $archives
 * @property string|null $created_by
 */
class FollowUpBooklet extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_booklet';

    protected $table = 'follow_up_booklets';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /**
     * The names and phones of the team are in the copy.
     *
     * @var list<string>
     */
    protected array $auditExclude = ['content'];

    /** @var array<string, mixed> */
    protected $attributes = ['archives' => '[]'];

    protected function casts(): array
    {
        return ['kind' => BookletKind::class, 'content' => 'array', 'archives' => 'array', 'opened_on' => 'immutable_date', 'visa_at' => 'immutable_datetime'];
    }
}
