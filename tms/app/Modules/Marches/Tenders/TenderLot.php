<?php

namespace App\Modules\Marches\Tenders;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lot an appel d'offres answers (spec M3 § 4): number, title, amount
 * offered (decimal euros) and its result (tender_lot_result, meta.outcome).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $tender_id
 * @property string $number
 * @property string $title
 * @property string|null $amount
 * @property string $result_id
 */
class TenderLot extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'tender_lot';

    protected $table = 'tender_lots';

    /** @var list<string> */
    protected $fillable = ['tender_id', 'number', 'title', 'amount', 'result_id'];

    /** @return BelongsTo<Tender, $this> */
    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }
}
