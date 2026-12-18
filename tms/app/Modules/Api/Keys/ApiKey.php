<?php

namespace App\Modules\Api\Keys;

use App\Modules\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An access key of the external API: one per connected tool. Only the
 * sha256 of the secret is stored; the prefix (8 characters after « oct_ »)
 * finds the key before the hash is compared. Journaled by ApiKeys with named
 * events (api.key.created|updated|revoked), never with the secret.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $prefix
 * @property string $secret_hash
 * @property list<string> $functions
 * @property string|null $prescriber_organisation_id
 * @property CarbonImmutable|null $last_used_at
 * @property string|null $created_by
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $revoked_by
 * @property CarbonImmutable $created_at
 */
class ApiKey extends Model
{
    use BelongsToTenant, HasUuids;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return [
            'functions' => 'array',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
