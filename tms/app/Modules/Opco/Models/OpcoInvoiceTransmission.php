<?php

namespace App\Modules\Opco\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The transmission of an instalment invoice to the OPCO (POST /v1/factures)
 * and what the OPCO later says of it (state, transfer, payment recorded).
 *
 * @property string $id
 * @property string $invoice_id
 * @property string $opco_dossier_id
 * @property int $instalment_numero
 * @property string $status pending|sent|failed
 * @property string|null $numero_interne_facture
 * @property string|null $etat
 * @property string|null $reference_virement
 * @property Carbon|null $paid_on
 * @property int|null $paid_cents
 * @property string|null $payment_id
 * @property string|null $opco_comment
 * @property string|null $error
 * @property string|null $connector_run_id
 * @property Carbon|null $updated_at
 */
class OpcoInvoiceTransmission extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'opco_invoice_transmission';

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** A transmission still « in progress » after this long is stuck (its job lost): it may be retried. */
    public const STALE_AFTER_MINUTES = 120;

    public function isStuck(): bool
    {
        return $this->status === self::PENDING && $this->updated_at !== null && $this->updated_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    protected $table = 'opco_invoice_transmissions';

    /** @var list<string> */
    protected $fillable = ['invoice_id', 'opco_dossier_id', 'instalment_numero', 'status', 'numero_interne_facture', 'etat', 'reference_virement',
        'paid_on', 'paid_cents', 'payment_id', 'opco_comment', 'error', 'connector_run_id'];

    /** @var list<string> */
    protected array $auditPersonal = ['opco_comment'];

    protected function casts(): array
    {
        return ['instalment_numero' => 'integer', 'paid_on' => 'date', 'paid_cents' => 'integer'];
    }
}
