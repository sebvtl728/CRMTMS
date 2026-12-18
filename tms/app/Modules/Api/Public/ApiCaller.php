<?php

namespace App\Modules\Api\Public;

/** The access key that made the current API call. */
final readonly class ApiCaller
{
    public function __construct(
        public string $keyId,
        public string $name,
        public ?string $prescriberOrganisationId,
    ) {}
}
