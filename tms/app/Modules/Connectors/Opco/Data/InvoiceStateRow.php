<?php

namespace App\Modules\Connectors\Opco\Data;

use App\Modules\Connectors\Opco\OpcoAmount;

/** One invoice of GET /v2/factures/etats. */
final readonly class InvoiceStateRow
{
    public function __construct(
        public string $numeroInterneFacture,
        public string $referenceFactureCfa,
        public int $amountCents,
        public string $etat,
        public ?string $referenceVirement,
        public ?string $paidOn,
        public ?string $comment,
    ) {}

    /** @param  array<string, mixed>  $json */
    public static function fromApi(array $json): self
    {
        $amount = $json['montantFacture'] ?? 0;

        return new self(
            (string) ApiValues::string($json['numeroInterneFacture'] ?? null),
            (string) ApiValues::string($json['referenceFactureCFA'] ?? null),
            OpcoAmount::cents(is_int($amount) || is_float($amount) || is_string($amount) ? $amount : 0),
            (string) ApiValues::string($json['etatFacture'] ?? null),
            ApiValues::string($json['referenceVirement'] ?? null),
            ApiValues::day($json['dateReglement'] ?? null),
            ApiValues::string($json['commentaire'] ?? null),
        );
    }
}
