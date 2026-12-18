<?php

namespace App\Modules\Connectors\Opco\Data;

use App\Modules\Connectors\Opco\OpcoAmount;

/**
 * A dossier read by GET /v2/dossiers. The apprentice's identity lives in
 * memory only (matching, preview): the adapter never serialises it.
 */
final readonly class OpcoDossier
{
    /**
     * @param  array{last_name: ?string, usage_name: ?string, first_name: ?string, birth_date: ?string}  $apprentice
     * @param  list<OpcoInstalment>  $instalments
     * @param  list<array{nature: string, total_cents: int}>  $annexFees
     */
    public function __construct(
        public string $numeroInterne,
        public ?string $numeroExterne,
        public ?string $numeroDeca,
        public string $etat,
        public ?int $engagementCents,
        public array $apprentice,
        public ?string $employerSiret,
        public ?string $employerName,
        public ?string $contractStartsOn,
        public ?string $contractEndsOn,
        public array $instalments,
        public array $annexFees,
    ) {}

    /** @param  array<string, mixed>  $json */
    public static function fromApi(array $json): self
    {
        $cerfa = ApiValues::map($json['cerfa'] ?? null);
        $apprentice = ApiValues::map($cerfa['apprenti'] ?? null);
        $employer = ApiValues::map($cerfa['employeur'] ?? null);
        $contract = ApiValues::map($cerfa['contrat'] ?? null);
        $engagement = $json['engagement'] ?? null;

        return new self(
            (string) ApiValues::string($cerfa['numeroInterne'] ?? $json['numeroInterne'] ?? null),
            ApiValues::string($cerfa['numeroExterne'] ?? null),
            ApiValues::string($cerfa['numeroDeca'] ?? null),
            (string) (ApiValues::string($cerfa['etat'] ?? null) ?? ApiValues::string($json['etat'] ?? null)),
            is_int($engagement) || is_float($engagement) || is_string($engagement) ? OpcoAmount::cents($engagement) : null,
            [
                'last_name' => ApiValues::string($apprentice['nom'] ?? null),
                'usage_name' => ApiValues::string($apprentice['nomUsage'] ?? null),
                'first_name' => ApiValues::string($apprentice['prenom'] ?? null),
                'birth_date' => ApiValues::day($apprentice['dateNaissance'] ?? null),
            ],
            ApiValues::string($employer['siret'] ?? null),
            ApiValues::string($employer['denomination'] ?? null),
            ApiValues::day($contract['dateDebutContrat'] ?? null),
            ApiValues::day($contract['dateFinContrat'] ?? null),
            array_map(fn (array $e) => OpcoInstalment::fromApi($e), ApiValues::list($json['echeances'] ?? null)),
            array_map(fn (array $f) => [
                'nature' => (string) ApiValues::string($f['natureFrais'] ?? null),
                'total_cents' => OpcoAmount::cents(is_int($f['montantTotal'] ?? null) || is_float($f['montantTotal'] ?? null) || is_string($f['montantTotal'] ?? null) ? $f['montantTotal'] : 0),
            ], ApiValues::list($json['engagementsFraisAnnexe'] ?? null)),
        );
    }
}
