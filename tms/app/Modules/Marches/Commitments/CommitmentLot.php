<?php

namespace App\Modules\Marches\Commitments;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Marches\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A lot of a public commitment: the trainings it covers (none: any), the
 * places and hours bought, its unit price. Written by CommitmentWriter.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $commitment_id
 * @property string $number
 * @property string $title
 * @property int|null $places
 * @property string|null $unit_price
 * @property string|null $pricing_unit_id
 * @property string|null $hours
 * @property int|null $sessions sessions planned (« session » lots)
 * @property string|null $cancellation_rate percent of the price billed for a session cancelled by the buyer (« 10.00 »)
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class CommitmentLot extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const MORPH_ALIAS = 'commitment_lot';

    protected $table = 'commitment_lots';

    /** @var list<string> */
    protected $fillable = ['commitment_id', 'number', 'title', 'places', 'unit_price', 'pricing_unit_id', 'hours', 'sessions', 'cancellation_rate', 'position',
        'region_agora', 'region_contract_number', 'region_general_objective_id', 'region_remuneration_open'];

    /** @var array<string, mixed> */
    protected $attributes = ['region_agora' => true, 'region_remuneration_open' => false];

    protected function casts(): array
    {
        return ['places' => 'integer', 'sessions' => 'integer', 'position' => 'integer', 'region_agora' => 'boolean', 'region_remuneration_open' => 'boolean'];
    }

    /** @return BelongsTo<PublicCommitment, $this> */
    public function commitment(): BelongsTo
    {
        return $this->belongsTo(PublicCommitment::class, 'commitment_id');
    }

    /** @return list<string> */
    public function trainingIds(): array
    {
        return CommitmentLotTraining::query()->where('lot_id', $this->id)->orderBy('created_at')->orderBy('id')->pluck('training_id')->map(fn ($id) => (string) $id)->all();
    }

    /** The pricing unit of the lot (meta.unit: hour, place, flat, session), null when none is chosen. */
    public function unit(): ?string
    {
        return self::unitOf($this->pricing_unit_id);
    }

    public static function unitOf(?string $pricingUnitId): ?string
    {
        $meta = $pricingUnitId === null ? null : ReferenceItem::withTrashed()->whereKey($pricingUnitId)->value('meta');

        return is_array($meta) && is_string($meta['unit'] ?? null) ? $meta['unit'] : null;
    }

    public function cancellationRate(): ?BigDecimal
    {
        return $this->cancellation_rate === null ? null : BigDecimal::of((string) $this->cancellation_rate);
    }

    public function unitPriceCents(): ?int
    {
        return $this->unit_price === null ? null : Money::cents((string) $this->unit_price);
    }
}
