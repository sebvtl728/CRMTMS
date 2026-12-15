<?php

namespace App\Modules\Marches\Orders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A purchase order of a lot (spec M2 § 4): what the buyer orders for one
 * session (places, hours, amount), or for several sessions of a « session »
 * lot (OrderSessions), invoiced to bill_to_organisation_id when set. Written by OrderWriter.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commitment_id
 * @property string $lot_id
 * @property string $number
 * @property Carbon $ordered_on
 * @property string|null $training_session_id
 * @property int|null $places
 * @property string|null $hours
 * @property string|null $amount
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $notes
 * @property int|null $sessions
 * @property string|null $bill_to_organisation_id
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $deleted_at
 */
class CommitmentOrder extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'commitment_order';

    protected $table = 'commitment_orders';

    /** @var list<string> */
    protected $fillable = ['commitment_id', 'lot_id', 'number', 'ordered_on', 'training_session_id', 'places', 'hours', 'amount', 'starts_on', 'ends_on', 'notes', 'sessions', 'bill_to_organisation_id', 'created_by', 'updated_by'];

    /** @var list<string> */
    protected array $auditPersonal = ['notes'];

    protected function casts(): array
    {
        return ['ordered_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date', 'places' => 'integer', 'sessions' => 'integer'];
    }

    /** @return BelongsTo<CommitmentLot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(CommitmentLot::class, 'lot_id');
    }

    /** Ordered minutes, null when no hours are ordered. */
    public function orderedMinutes(): ?int
    {
        return $this->hours === null ? null : intdiv(Money::cents($this->hours) * 60, 100);
    }
}
