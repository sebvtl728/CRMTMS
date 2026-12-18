<?php

namespace App\Modules\Opco\Linking;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Opco\Models\OpcoDossier;
use App\Modules\Opco\OpcoConfigs;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\Paperwork;

/**
 * The fundings a dossier of the OPCO may stand for: fundings of the OPCO's
 * funder fiche, not refused, not linked yet, whose dossier has an
 * apprenticeship contract (and belongs to the configuration's company when
 * it has one). The apprentice's identity is read for the comparison only,
 * in memory, never stored.
 */
final class OpcoCandidates
{
    public function __construct(private readonly Fiches $fiches) {}

    /** @return list<array{funding_id: string, dossier_id: string, last_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}> */
    public function unlinked(ConnectorConfig $c): array
    {
        $funder = OpcoConfigs::funderOf($c);
        if ($funder === null) {
            return [];
        }
        $fundings = array_values(array_filter(Billing::fundingsOfFunder($funder), fn (array $f) => $f['status'] !== 'refused'));
        $linked = OpcoDossier::query()->whereIn('funding_id', array_column($fundings, 'id'))->pluck('funding_id')->map(fn ($id) => (string) $id)->all();
        $fundings = array_values(array_filter($fundings, fn (array $f) => ! in_array($f['id'], $linked, true)));

        return $this->describe($fundings, $c->company_id);
    }

    /**
     * The candidate a funding is, null without an apprenticeship contract.
     *
     * @return array{funding_id: string, dossier_id: string, last_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}|null
     */
    public function of(string $fundingId, string $dossierId): ?array
    {
        return $this->describe([['id' => $fundingId, 'dossier_id' => $dossierId]], null)[0] ?? null;
    }

    /**
     * The values of a dossier of the OPCO the matcher compares.
     *
     * @return array{last_name: ?string, usage_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}
     */
    public static function opcoValues(ApiDossier $d): array
    {
        return [...$d->apprentice, 'employer_siret' => $d->employerSiret, 'starts_on' => $d->contractStartsOn];
    }

    /**
     * @param  list<array{id: string, dossier_id: string}>  $fundings
     * @return list<array{funding_id: string, dossier_id: string, last_name: ?string, first_name: ?string, birth_date: ?string, employer_siret: ?string, starts_on: ?string}>
     */
    private function describe(array $fundings, ?string $companyId): array
    {
        $dossierIds = array_values(array_unique(array_column($fundings, 'dossier_id')));
        $contracts = Paperwork::alternanceMany($dossierIds);
        $companies = $companyId === null ? [] : array_map(fn (array $d) => $d['company_id'], Billing::dossiers(array_keys($contracts)));
        $out = [];
        foreach ($fundings as $f) {
            $contract = $contracts[$f['dossier_id']] ?? null;
            if ($contract === null || ($companyId !== null && ($companies[$f['dossier_id']] ?? null) !== $companyId)) {
                continue;
            }
            $person = is_string($contract['apprentice_person_id'] ?? null) ? $this->fiches->contactCard('person', $contract['apprentice_person_id']) : null;
            $employer = is_string($contract['employer_organisation_id'] ?? null) ? $this->fiches->organisationCodes($contract['employer_organisation_id']) : null;
            $out[] = [
                'funding_id' => $f['id'],
                'dossier_id' => $f['dossier_id'],
                'last_name' => $person['last_name'] ?? null,
                'first_name' => $person['first_name'] ?? null,
                'birth_date' => $person['birth_date'] ?? null,
                'employer_siret' => $employer['siret'] ?? null,
                'starts_on' => is_string($contract['starts_on'] ?? null) ? substr($contract['starts_on'], 0, 10) : null,
            ];
        }

        return $out;
    }
}
