<?php

namespace App\Modules\Marches\Orders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A session covered by a multi-session order of a « session » lot (spec
 * 2026-12-15 § 4.2). Written by OrderWriter; read by OrderSessions.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $training_session_id
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
class CommitmentOrderSession extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_order_session';

    protected $table = 'commitment_order_sessions';

    /** @var list<string> */
    protected $fillable = ['order_id', 'training_session_id', 'created_by'];
}
