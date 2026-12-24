<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Crm\Organisations\Organisation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A training sold with a partner (« formation partenaire »): its price per
 * unit and the partner's share (amount per unit or rate of the price). A sale
 * copies these values: changing an offer never changes past sales.
 *
 * @property string $id
 * @property string $organisation_id the partner
 * @property string $direction subcontracting|resale
 * @property string $invoiced_by us|partner
 * @property string $label
 * @property string|null $training_id
 * @property string|null $das_id
 * @property string $unit_id
 * @property int $unit_price_cents
 * @property string $share_mode amount|percent
 * @property int|null $share_amount_cents
 * @property int|null $share_rate_bp
 * @property string|null $notes
 * @property Carbon|null $archived_at
 */
class PartnerOffer extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    public const SUBCONTRACTING = 'subcontracting';

    public const RESALE = 'resale';

    public const AMOUNT = 'amount';

    public const PERCENT = 'percent';

    public const US = 'us';

    public const PARTNER = 'partner';

    protected $table = 'partner_offers';

    /** @var list<string> */
    protected $fillable = [
        'organisation_id', 'direction', 'invoiced_by', 'label', 'training_id', 'das_id', 'unit_id',
        'unit_price_cents', 'share_mode', 'share_amount_cents', 'share_rate_bp', 'notes', 'archived_at', 'deletion_reason',
    ];

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by'];

    /** @var list<string> */
    protected array $auditPersonal = ['deletion_reason'];

    protected function casts(): array
    {
        return [
            'unit_price_cents' => 'integer', 'share_amount_cents' => 'integer', 'share_rate_bp' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PartnerOffer $offer): void {
            $offer->created_by ??= Auth::id();
        });
        static::saving(function (PartnerOffer $offer): void {
            $offer->updated_by = Auth::id() ?? $offer->updated_by;
        });
    }

    /** @return BelongsTo<Organisation, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id')->withTrashed();
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function das(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'das_id')->withTrashed();
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'unit_id')->withTrashed();
    }

    /** @return HasMany<PartnerSale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(PartnerSale::class, 'partner_offer_id');
    }
}
