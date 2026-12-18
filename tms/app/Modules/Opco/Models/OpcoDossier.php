<?php

namespace App\Modules\Opco\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dossier of an OPCO (an apprenticeship contract it funds), linked or not
 * to a funding of a dossier of Octopus. No personal data: the apprentice's
 * identity read from the API is never stored.
 *
 * @property string $id
 * @property string $connector_key
 * @property string $connector_config_id
 * @property string|null $funding_id
 * @property string|null $dossier_id
 * @property string $numero_interne
 * @property string|null $numero_externe
 * @property string|null $numero_deca
 * @property string $etat
 * @property int|null $engagement_cents
 * @property list<array{nature: string, total_cents: int}>|null $annex_fees
 * @property string|null $linked_by auto|manual
 * @property Carbon|null $synced_at
 * @property string|null $last_error
 */
class OpcoDossier extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    public const MORPH_ALIAS = 'opco_dossier';

    protected $table = 'opco_dossiers';

    /** @var list<string> */
    protected $fillable = ['connector_key', 'connector_config_id', 'funding_id', 'dossier_id', 'numero_interne', 'numero_externe', 'numero_deca',
        'etat', 'engagement_cents', 'annex_fees', 'linked_by', 'synced_at', 'last_error'];

    /** @var list<string> */
    protected array $auditIgnore = ['synced_at', 'last_error'];

    protected function casts(): array
    {
        return ['engagement_cents' => 'integer', 'annex_fees' => 'array', 'synced_at' => 'datetime'];
    }

    /** @return HasMany<OpcoInstalment, $this> */
    public function instalments(): HasMany
    {
        return $this->hasMany(OpcoInstalment::class)->orderBy('numero');
    }
}
