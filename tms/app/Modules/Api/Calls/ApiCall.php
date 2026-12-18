<?php

namespace App\Modules\Api\Calls;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One call of the external API: key, function, address pattern, status,
 * duration and number of items. Never the body, the query nor the IP
 * (kept as an HMAC). Purged after 12 months.
 *
 * @property string $id
 * @property string|null $api_key_id
 * @property string|null $function
 * @property string $method
 * @property string $path_pattern
 * @property int $status
 * @property int $duration_ms
 * @property int $items
 * @property string $ip_hash
 * @property CarbonImmutable $created_at
 */
class ApiCall extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'status' => 'integer', 'items' => 'integer', 'duration_ms' => 'integer'];
    }
}
