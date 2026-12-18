<?php

namespace App\Modules\Api\Public;

use App\Modules\Api\Keys\ApiKey;

/**
 * What other modules may read of the access keys (revoked ones included):
 * their name and prescriber organisation. One query.
 */
final class ApiKeyFacts
{
    /**
     * @param  list<string>  $ids
     * @return array<string, array{name: string, prescriber_organisation_id: string|null}>
     */
    public static function of(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return ApiKey::query()->whereKey(array_values(array_unique($ids)))
            ->get(['id', 'name', 'prescriber_organisation_id'])
            ->mapWithKeys(fn (ApiKey $k): array => [$k->id => ['name' => $k->name, 'prescriber_organisation_id' => $k->prescriber_organisation_id]])
            ->all();
    }
}
