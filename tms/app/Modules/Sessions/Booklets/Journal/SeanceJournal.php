<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What was done at a séance, once for the whole group: the work and the
 * competences seen (keys of FollowUpGrid::competenceKey). The revision
 * grows at each save: a second person saving an old one is warned.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $seance_id
 * @property string|null $work ≤ 2000
 * @property list<string> $competences
 * @property int $revision
 * @property string|null $updated_by
 * @property Carbon|null $updated_at
 */
class SeanceJournal extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'seance_journal';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['competences' => '[]', 'revision' => 0];

    /** @var list<string> */
    protected array $auditPersonal = ['work'];

    /** @var list<string> */
    protected array $auditIgnore = ['revision', 'updated_by'];

    protected function casts(): array
    {
        return ['competences' => 'array', 'revision' => 'integer'];
    }
}
