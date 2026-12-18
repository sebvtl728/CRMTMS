<?php

namespace App\Modules\Opco\Models;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instalment (échéance) of an OPCO dossier, as the OPCO last gave it.
 *
 * @property string $id
 * @property string $opco_dossier_id
 * @property int $numero
 * @property string $codification
 * @property Carbon|null $opens_on
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $siret_cfa
 * @property int $total_cents
 * @property int $pedagogy_cents
 * @property int $rqth_cents
 * @property int $paid_cents
 * @property int $pending_cents
 * @property Carbon|null $portal_billed_at
 * @property Carbon|null $auto_drafted_at
 */
class OpcoInstalment extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'opco_instalments';

    /** @var list<string> */
    protected $fillable = ['opco_dossier_id', 'numero', 'codification', 'opens_on', 'starts_on', 'ends_on', 'siret_cfa', 'total_cents',
        'pedagogy_cents', 'rqth_cents', 'paid_cents', 'pending_cents', 'portal_billed_at', 'auto_drafted_at'];

    protected function casts(): array
    {
        return [
            'numero' => 'integer', 'opens_on' => 'date', 'starts_on' => 'date', 'ends_on' => 'date',
            'total_cents' => 'integer', 'pedagogy_cents' => 'integer', 'rqth_cents' => 'integer', 'paid_cents' => 'integer', 'pending_cents' => 'integer',
            'portal_billed_at' => 'datetime', 'auto_drafted_at' => 'datetime',
        ];
    }

    /** The key of the instalment invoice in Finance (invoices.draft_key). */
    public static function draftKey(string $opcoDossierId, int $numero): string
    {
        return "opco:{$opcoDossierId}:{$numero}";
    }

    /** @return BelongsTo<OpcoDossier, $this> */
    public function dossier(): BelongsTo
    {
        return $this->belongsTo(OpcoDossier::class, 'opco_dossier_id');
    }
}
