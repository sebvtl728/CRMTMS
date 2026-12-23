<?php

namespace App\Modules\Crm\Partners;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\Tenancy\BelongsToTenant;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Crm\Quotes\Quote;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A sale made with a partner (« mouvement »): price, partner's share and fees
 * on the same line; the actual share (partner's invoice, commission paid)
 * comes later. Amounts are computed by PartnerMargin only.
 *
 * @property string $id
 * @property string $partner_offer_id
 * @property string $direction subcontracting|resale
 * @property string $invoiced_by us|partner
 * @property string|null $organisation_id
 * @property string|null $person_id
 * @property string|null $quote_id
 * @property Carbon $performed_on
 * @property string|null $responsible_user_id
 * @property string|null $das_id
 * @property string $quantity numeric(10,2) as a string
 * @property int $unit_price_cents
 * @property string $share_mode amount|percent
 * @property int|null $share_amount_cents
 * @property int|null $share_rate_bp
 * @property int $fees_cents
 * @property int|null $actual_share_cents
 * @property string|null $actual_reference
 * @property string|null $notes
 * @property-read Organisation|null $organisation
 * @property-read Person|null $person
 */
class PartnerSale extends Model
{
    use Auditable, BelongsToTenant, HasUuids, SoftDeletes;

    protected $table = 'partner_sales';

    /** @var list<string> */
    protected $fillable = [
        'partner_offer_id', 'direction', 'invoiced_by', 'organisation_id', 'person_id', 'quote_id', 'performed_on',
        'responsible_user_id', 'das_id', 'quantity', 'unit_price_cents', 'share_mode', 'share_amount_cents',
        'share_rate_bp', 'fees_cents', 'actual_share_cents', 'actual_reference', 'notes',
    ];

    /** @var list<string> */
    protected array $auditIgnore = ['created_by', 'updated_by'];

    /** @var list<string> */
    protected array $auditPersonal = ['notes'];

    protected function casts(): array
    {
        return [
            'performed_on' => 'date', 'unit_price_cents' => 'integer', 'share_amount_cents' => 'integer',
            'share_rate_bp' => 'integer', 'fees_cents' => 'integer', 'actual_share_cents' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PartnerSale $sale): void {
            $sale->created_by ??= Auth::id();
        });
        static::saving(function (PartnerSale $sale): void {
            $sale->updated_by = Auth::id() ?? $sale->updated_by;
        });
    }

    /** @return BelongsTo<PartnerOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(PartnerOffer::class, 'partner_offer_id')->withTrashed();
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class)->withTrashed();
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function das(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'das_id')->withTrashed();
    }
}
