<?php

namespace App\Modules\Marches\Billing;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Marches\Commitments\PublicCommitment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An instalment of the schedule of a commitment (spec M4 § 5.6): an amount
 * (cents) or a percent of the maximum amount, due on a day; invoiced
 * through Finance with the draft key « installment:<id> ».
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commitment_id
 * @property string $label
 * @property CarbonImmutable $due_on
 * @property int|null $amount
 * @property string|null $percent
 * @property int $position
 */
class Installment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'commitment_installment';

    protected $table = 'commitment_installments';

    /** @var list<string> */
    protected $fillable = ['commitment_id', 'label', 'due_on', 'amount', 'percent', 'position'];

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'amount' => 'integer', 'position' => 'integer'];
    }

    public function draftKey(): string
    {
        return 'installment:'.$this->id;
    }

    /** The amount HT in cents: its own, or its percent of the maximum amount (half up); null without maximum. */
    public function amountCents(PublicCommitment $commitment): ?int
    {
        if ($this->amount !== null) {
            return $this->amount;
        }
        $max = $commitment->maxAmountCents();

        return $max === null ? null : BigDecimal::of($max)->multipliedBy((string) $this->percent)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }
}
