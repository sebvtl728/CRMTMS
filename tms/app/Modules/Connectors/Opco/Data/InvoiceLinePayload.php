<?php

namespace App\Modules\Connectors\Opco\Data;

/** One line of an invoice sent by POST /v1/factures (LigneFacture). */
final readonly class InvoiceLinePayload
{
    public function __construct(
        public string $numeroDossier,
        public string $numeroDeca,
        public int $numeroEcheance,
        public string $codificationEcheance,
        public string $nature,
        public int $quantite,
        public int $amountCents,
    ) {}
}
