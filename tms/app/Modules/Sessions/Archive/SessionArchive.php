<?php

namespace App\Modules\Sessions\Archive;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An archive of a session asked for by a user: a ZIP built in the
 * background, kept KEPT_DAYS days for them alone. The requests and the
 * downloads are in the audit log.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $training_session_id
 * @property string $requested_by
 * @property string $status pending|ready|failed
 * @property bool $with_proofs the proofs of absence joined
 * @property string|null $path
 * @property string|null $sha256
 * @property int|null $size
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SessionArchive extends Model
{
    use BelongsToTenant, HasUuids;

    public const PENDING = 'pending';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const KEPT_DAYS = 7;

    protected $table = 'session_archives';

    /** @var list<string> */
    protected $fillable = ['training_session_id', 'requested_by', 'status', 'with_proofs', 'path', 'sha256', 'size', 'expires_at'];

    protected function casts(): array
    {
        return ['with_proofs' => 'boolean', 'size' => 'integer', 'expires_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
