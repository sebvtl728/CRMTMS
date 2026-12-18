<?php

namespace App\Modules\Connectors\Opco\Data;

/** One line of GET /v2/dossiers/etats. */
final readonly class DossierStateRow
{
    public function __construct(
        public string $numeroInterne,
        public ?string $numeroExterne,
        public ?string $numeroDeca,
        public string $etat,
    ) {}

    /** @param  array<string, mixed>  $json */
    public static function fromApi(array $json): self
    {
        return new self((string) ApiValues::string($json['numeroInterne'] ?? null), ApiValues::string($json['numeroExterne'] ?? null),
            ApiValues::string($json['numeroDeca'] ?? null), (string) ApiValues::string($json['etat'] ?? null));
    }
}
