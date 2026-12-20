<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The trainer's short observation on one trainee (of a dossier) at a
 * séance, read by the trainee and printed in his booklet.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $seance_id
 * @property string $dossier_id
 * @property string $person_id
 * @property string $text ≤ 500
 * @property string|null $updated_by
 */
class SeanceObservation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'seance_observation';

    /** @var list<string> */
    protected $guarded = ['id', 'tenant_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['text'];

    /** @var list<string> */
    protected array $auditIgnore = ['updated_by'];
}
