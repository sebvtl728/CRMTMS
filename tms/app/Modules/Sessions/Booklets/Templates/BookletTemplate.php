<?php

namespace App\Modules\Sessions\Booklets\Templates;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A template of the booklet of a kind of trainees: cover, team, logos and the
 * ordered parts (TemplateParts). Written by BookletTemplates only. The team
 * holds the names and addresses of the staff: never journaled in clear.
 *
 * @phpstan-import-type Part from TemplateParts
 *
 * @property string $id
 * @property string $tenant_id
 * @property BookletKind $kind
 * @property string $name
 * @property string|null $cover_title
 * @property string|null $director_note
 * @property list<array{role: string, name: string, phone: ?string, email: ?string}> $team
 * @property list<array{file: string, mime: string, size: int}> $logos
 * @property list<Part> $parts
 * @property bool $is_default
 * @property CarbonImmutable|null $archived_at
 * @property string|null $created_by
 * @property string|null $updated_by
 */
class BookletTemplate extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'follow_up_template';

    protected $table = 'follow_up_templates';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['team', 'director_note'];

    /** @var list<string> */
    protected array $auditExclude = ['parts'];

    protected function casts(): array
    {
        return ['kind' => BookletKind::class, 'team' => 'array', 'logos' => 'array', 'parts' => 'array', 'is_default' => 'boolean', 'archived_at' => 'immutable_datetime'];
    }
}
