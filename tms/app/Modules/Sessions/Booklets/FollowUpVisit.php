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
 * in a dossier): date and points discussed, then signed on site on the
 * trainer's screen by the tutor of the contract and the apprentice (a
 * signed visit no longer changes). The points and the names are personal:
 * never journaled in clear.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $dossier_id
 * @property string $person_id
 * @property CarbonImmutable $visited_on
 * @property string|null $points
 * @property string|null $trainer_user_id
 * @property string|null $tutor_person_id
 * @property CarbonImmutable|null $tutor_signed_at
 * @property string|null $tutor_signature_path
 * @property string|null $tutor_signer_name
 * @property CarbonImmutable|null $trainee_signed_at
 * @property string|null $trainee_signature_path
 * @property string|null $trainee_signer_name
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
    protected array $auditPersonal = ['points', 'tutor_signer_name', 'trainee_signer_name'];

    /** @var list<string> */
    protected array $auditIgnore = ['tutor_signature_path', 'trainee_signature_path'];

    protected function casts(): array
    {
        return ['visited_on' => 'immutable_date', 'deleted_at' => 'immutable_datetime', 'tutor_signed_at' => 'immutable_datetime', 'trainee_signed_at' => 'immutable_datetime'];
    }

    public function isSigned(): bool
    {
        return $this->tutor_signed_at !== null || $this->trainee_signed_at !== null;
    }
}
