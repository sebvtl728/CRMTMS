<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Marches\Billing\Installment;
use App\Modules\Marches\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A public commitment (market, framework agreement, convention, individual
 * aid) of a buyer of the funders' directory, written by CommitmentWriter
 * only. Always has at least one lot.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $type_id
 * @property string $buyer_organisation_id
 * @property string|null $reference
 * @property string $title
 * @property string|null $das_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $max_amount
 * @property string|null $billing_mode_id
 * @property string|null $own_role_id
 * @property string|null $company_id the company that invoices the commitment (M4)
 * @property string|null $responsible_user_id
 * @property string|null $notes
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class PublicCommitment extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'public_commitment';

    protected $table = 'public_commitments';

    /** @var list<string> */
    protected array $auditPersonal = ['notes'];

    /** @var list<string> */
    protected $fillable = ['type_id', 'buyer_organisation_id', 'reference', 'title', 'das_id', 'starts_on', 'ends_on', 'max_amount',
        'billing_mode_id', 'own_role_id', 'responsible_user_id', 'notes', 'created_by', 'updated_by', 'company_id', 'region_export'];

    /** @var array<string, mixed> */
    protected $attributes = ['region_export' => false];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'region_export' => 'boolean'];
    }

    /** @return HasMany<CommitmentLot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(CommitmentLot::class, 'commitment_id');
    }

    /** @return HasMany<Installment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class, 'commitment_id');
    }

    public function maxAmountCents(): ?int
    {
        return $this->max_amount === null ? null : Money::cents((string) $this->max_amount);
    }

    public function state(CarbonImmutable $today): CommitmentState
    {
        $day = $today->toDateString();

        return match (true) {
            $day < $this->starts_on->toDateString() => CommitmentState::Upcoming,
            $day > $this->ends_on->toDateString() => CommitmentState::Ended,
            default => CommitmentState::Current,
        };
    }
}
