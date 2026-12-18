<?php

namespace App\Modules\Connectors\Opco\Data;

use App\Modules\Connectors\Opco\OpcoAmount;

/** One instalment (échéance) of a dossier, as the OPCO gives it. */
final readonly class OpcoInstalment
{
    public function __construct(
        public int $numero,
        public string $codification,
        public ?string $opensOn,
        public ?string $startsOn,
        public ?string $endsOn,
        public int $totalCents,
        public int $pedagogyCents,
        public int $rqthCents,
        public int $paidCents,
        public int $pendingCents,
        public ?string $siretCfa,
    ) {}

    /** @param  array<string, mixed>  $json */
    public static function fromApi(array $json): self
    {
        $cents = fn (string $key) => OpcoAmount::cents(is_int($json[$key] ?? null) || is_float($json[$key] ?? null) || is_string($json[$key] ?? null) ? $json[$key] : 0);

        return new self(
            (int) ($json['numero'] ?? 0),
            is_string($json['codification'] ?? null) ? $json['codification'] : '',
            ApiValues::day($json['dateOuverture'] ?? null),
            ApiValues::day($json['dateDebut'] ?? null),
            ApiValues::day($json['dateFin'] ?? null),
            $cents('montantTotal'),
            $cents('dontMontantPedagogie'),
            $cents('dontMajorationRqth'),
            $cents('montantRegle'),
            $cents('montantEnCoursInstruction'),
            ApiValues::string($json['siretCfa'] ?? null),
        );
    }
}
