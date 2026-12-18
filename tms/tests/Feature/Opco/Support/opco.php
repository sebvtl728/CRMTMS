<?php

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\OpcoDossier as ApiDossier;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Companies\CompanyEstablishment;
use App\Modules\Core\Companies\VatRegime;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\Public\Funders;
use App\Modules\Opco\Linking\OpcoLinker;
use App\Modules\Opco\Models\OpcoInstalment;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Fundings\Funding;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Connectors/Support/opco.php';
require_once __DIR__.'/../../Sessions/Support/lot2a.php';
require_once __DIR__.'/../../Sessions/Support/planning.php';

/*
 * Fixtures of the module Opco: an OPCO EP configuration, apprenticeship
 * contracts declared through Paperwork (no Admissions), a fake API.
 */

function opSetUp(): void
{
    plSetUp();
    HostPolicy::resolveUsing(fn (string $host): array => ['203.0.113.10']);
    Http::swap((new Factory)->preventStrayRequests());
    $GLOBALS['opContracts'] = [];
    Paperwork::registerAlternance(fn (string $id): ?array => $GLOBALS['opContracts'][$id] ?? null);
    Paperwork::registerAlternanceMany(fn (array $ids): array => array_intersect_key($GLOBALS['opContracts'], array_flip($ids)));
}

/** The OPCO EP configuration (whole organisme unless $companyId). */
function opConfig(array $settings = [], ?string $companyId = null): ConnectorConfig
{
    return opcoConfig(['switch_on' => '2027-01-01', ...$settings], 'opco_ep', $companyId);
}

/**
 * An apprenticeship contract: Léa Martin (born 2005-04-02) at Restaurant
 * Exemple (SIRET 32077251001525) from 2027-01-04, its dossier and an OPCO EP
 * funding « requested ».
 *
 * @return array{dossier: Dossier, funding: Funding, apprentice: string, employer: Organisation, opco: string}
 */
function opContract(string $first = 'Léa', string $last = 'Martin', string $birth = '2005-04-02', string $starts = '2027-01-04'): array
{
    $employer = Organisation::query()->firstOrCreate(['name' => 'Restaurant Exemple'], ['siret' => '32077251001525']);
    $dossier = l2Dossier($employer);
    $funding = l2Funding($dossier, ['amount' => '100,00', 'status' => 'requested', 'pays_directly' => false]);
    $opco = app(Funders::class)->ensure('OPCO EP', 'opco', 'opco_ep')['id'];
    $apprentice = makePerson($last, ['first_name' => $first, 'birth_date' => $birth]);
    $GLOBALS['opContracts'][$dossier->id] = [
        'contract_type' => 'apprentissage', 'starts_on' => $starts, 'ends_on' => '2028-12-31',
        'apprentice_person_id' => $apprentice->id, 'employer_organisation_id' => $employer->id, 'opco_organisation_id' => $opco,
    ];

    return ['dossier' => $dossier, 'funding' => $funding, 'apprentice' => $apprentice->id, 'employer' => $employer, 'opco' => $opco];
}

/**
 * A dossier of the API (specification's example) for Léa Martin, engaged
 * for 6 500 €, n° 2027-APP-1, DECA 0102030405, OPCO number 777.
 *
 * @return array<string, mixed>
 */
function opApiDossier(array $over = []): array
{
    $json = opcoFixture('dossier-v2');
    $json['engagement'] = 6500;
    $json['cerfa']['etat'] = 'ENGAGE';
    $json['cerfa']['numeroInterne'] = '777';
    $json['cerfa']['numeroExterne'] = '2027-APP-1';
    $json['cerfa']['numeroDeca'] = '0102030405';
    $json['cerfa']['apprenti'] = ['nom' => 'MARTIN', 'nomUsage' => null, 'prenom' => 'Léa', 'dateNaissance' => '2005-04-02T00:00:00+00:00'];
    $json['cerfa']['employeur']['siret'] = '32077251001525';
    $json['cerfa']['employeur']['denomination'] = 'RESTAURANT EXEMPLE';
    $json['cerfa']['contrat']['dateDebutContrat'] = '2027-01-04T00:00:00+01:00';
    $json['cerfa']['contrat']['dateFinContrat'] = '2028-12-31T00:00:00+01:00';
    foreach ($over as $path => $value) {
        data_set($json, $path, $value);
    }

    return $json;
}

/**
 * The fake API: a token, and GET /v2/dossiers answering these dossiers by
 * numeroInterne or numeroExterne + numeroDeca (404 otherwise).
 *
 * @param  list<array<string, mixed>>  $dossiers
 * @param  array<string, mixed>  $more  other routes for Http::fake
 */
function opFakeApi(array $dossiers, array $more = []): void
{
    Http::fake([
        OPCO_TOKEN_URL => Http::response(opcoTokenResponse()),
        OPCO_API.'/v2/dossiers?*' => function (Request $r) use ($dossiers) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            foreach ($dossiers as $d) {
                $c = $d['cerfa'];
                if ((isset($q['numeroInterne']) && $q['numeroInterne'] === $c['numeroInterne'])
                    || (isset($q['numeroExterne']) && $q['numeroExterne'] === $c['numeroExterne'] && ($q['numeroDeca'] ?? null) === ($c['numeroDeca'] ?? null))) {
                    return Http::response($d);
                }
            }

            return Http::response(['status' => 'error'], 404);
        },
        ...$more,
    ]);
}

/** The default company (VAT exempt, IBAN set) and its establishment of Mayenne (SIRET 98765432400019). */
function opIssuer(): Company
{
    $company = Company::factory()->create(['is_default' => true, 'siret' => '12345678900011', 'vat_regime' => VatRegime::Exempt, 'iban' => 'FR7630006000011234567890189']);
    CompanyEstablishment::query()->create(['company_id' => $company->id, 'label' => 'Mayenne', 'siret' => '98765432400019']);

    return $company;
}

/**
 * A linked OPCO dossier with two instalments: n° 1 opened on 2027-01-05
 * (2 500 €, of which $rqth € RQTH), n° 2 opening on 2027-07-01.
 */
function ibLinked(float $total = 2500, float $rqth = 0, float $pedagogy = 0, string $siret = '98765432400019', string $codification = ''): OpcoInstalment
{
    opContract();
    $api = opApiDossier();
    $base = $api['echeances'][0];
    $api['echeances'] = [
        [...$base, 'numero' => 1, 'dateOuverture' => '2027-01-05T00:00:00+01:00', 'dateDebut' => '2027-01-04', 'dateFin' => '2027-06-30',
            'montantTotal' => $total, 'dontMajorationRqth' => $rqth, 'dontMontantPedagogie' => $pedagogy, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => $siret, 'codification' => $codification],
        [...$base, 'numero' => 2, 'dateOuverture' => '2027-07-01T00:00:00+02:00', 'dateDebut' => '2027-07-01', 'dateFin' => '2027-12-31',
            'montantTotal' => 4000, 'dontMajorationRqth' => 0, 'dontMontantPedagogie' => 4000, 'montantRegle' => 0, 'montantEnCoursInstruction' => 0,
            'siretCfa' => $siret, 'codification' => 'E2'],
    ];
    app(OpcoLinker::class)->autoLink(opConfig(), ApiDossier::fromApi($api));

    return OpcoInstalment::query()->where('numero', 1)->sole();
}
