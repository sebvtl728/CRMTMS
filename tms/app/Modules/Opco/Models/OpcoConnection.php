<?php

namespace App\Modules\Opco\Models;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The state of one OPCO configuration: last synchronisations, expiry of the
 * CFA key, last error (French, never a secret).
 *
 * @property string $id
 * @property string $connector_config_id
 * @property Carbon|null $dossiers_synced_on
 * @property Carbon|null $invoices_synced_on
 * @property Carbon|null $cfa_key_expires_on
 * @property string|null $last_error
 * @property Carbon|null $last_error_at
 */
class OpcoConnection extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'opco_connections';

    /** @var list<string> */
    protected $fillable = ['connector_config_id', 'dossiers_synced_on', 'invoices_synced_on', 'cfa_key_expires_on', 'last_error', 'last_error_at'];

    protected function casts(): array
    {
        return ['dossiers_synced_on' => 'date', 'invoices_synced_on' => 'date', 'cfa_key_expires_on' => 'date', 'last_error_at' => 'datetime'];
    }
}
