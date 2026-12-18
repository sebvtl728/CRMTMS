<?php

namespace App\Modules\Connectors\Opco\Data;

use App\Modules\Connectors\Opco\OpcoAmount;

/** The JSON part `facture` of POST /v1/factures (Facture). */
final readonly class InvoicePayload
{
    /**
     * @param  list<InvoiceLinePayload>  $lines
     */
    public function __construct(
        public string $numero,
        public string $dateEmission,
        public int $totalCents,
        public string $siretEmetteur,
        public string $ibanEmetteur,
        public array $lines,
    ) {}

    /** Amounts as exact JSON numbers with two decimals (never through a float). */
    public function toJson(): string
    {
        $dec = fn (int $cents) => '__dec:'.OpcoAmount::decimal($cents);
        $json = json_encode([
            'numero' => $this->numero,
            'dateEmission' => $this->dateEmission,
            'montantTotal' => $dec($this->totalCents),
            'siretEmetteur' => $this->siretEmetteur,
            'ibanEmetteur' => $this->ibanEmetteur,
            'lignes' => array_map(fn (InvoiceLinePayload $l) => [
                'numeroDossier' => $l->numeroDossier,
                'numeroDeca' => $l->numeroDeca,
                'numeroEcheance' => $l->numeroEcheance,
                'codificationEcheance' => $l->codificationEcheance,
                'natureLigne' => $l->nature,
                'quantite' => $l->quantite,
                'montant' => $dec($l->amountCents),
            ], $this->lines),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return (string) preg_replace('/"__dec:(-?\d+\.\d{2})"/', '$1', $json);
    }
}
