<?php

namespace App\Modules\Connectors\Opco;

use App\Modules\Connectors\Core\ConnectionTestResult;
use App\Modules\Connectors\Core\Connector;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorKind;
use App\Modules\Connectors\Core\HasFormFields;
use App\Modules\Connectors\Core\HasFormLabels;
use App\Modules\Connectors\Opco\Opcos\AfdasConnector;
use App\Modules\Connectors\Opco\Opcos\AktoConnector;
use App\Modules\Connectors\Opco\Opcos\AtlasConnector;
use App\Modules\Connectors\Opco\Opcos\CohesionSocialeConnector;
use App\Modules\Connectors\Opco\Opcos\ConstructysConnector;
use App\Modules\Connectors\Opco\Opcos\MobilitesConnector;
use App\Modules\Connectors\Opco\Opcos\OcapiatConnector;
use App\Modules\Connectors\Opco\Opcos\Opco2iConnector;
use App\Modules\Connectors\Opco\Opcos\OpcoEpConnector;
use App\Modules\Connectors\Opco\Opcos\OpcommerceConnector;
use App\Modules\Connectors\Opco\Opcos\SanteConnector;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * One OPCO reached through the « API CFA Opco » (API Convergence): the same
 * API for the eleven OPCO, one configuration (keys, addresses) per OPCO and
 * per company. A subclass only names its OPCO. See OpcoClient.
 */
abstract class OpcoConnector implements Connector, HasFormFields, HasFormLabels
{
    /** @var list<class-string<OpcoConnector>> */
    public const ALL = [
        AfdasConnector::class,
        AktoConnector::class,
        AtlasConnector::class,
        ConstructysConnector::class,
        OcapiatConnector::class,
        Opco2iConnector::class,
        CohesionSocialeConnector::class,
        OpcoEpConnector::class,
        MobilitesConnector::class,
        SanteConnector::class,
        OpcommerceConnector::class,
    ];

    public function __construct(protected readonly OpcoClient $client) {}

    /** Key of the OPCO in the CRM's official list (Crm\Public\Funders::officialOpcos()). */
    abstract public static function officialKey(): string;

    /** Whether the OPCO answers GET /v2/cfakeyinfo (CFADock « Accrochage », CFA key Info). */
    public static function readsCfaKeyInfo(): bool
    {
        return true;
    }

    public static function kind(): ConnectorKind
    {
        return ConnectorKind::Sync;
    }

    public function settingsRules(): array
    {
        return [
            'api_url' => ['required', 'string', 'max:255', new OpcoApiUrl],
            'token_url' => ['required', 'string', 'max:255', new OpcoApiUrl],
            'scope' => ['nullable', 'string', 'max:200'],
            'funder_organisation_id' => ['nullable', 'uuid'],
            'payment_method_id' => ['nullable', 'uuid', Rule::exists('reference_items', 'id')->where('list', ReferenceList::PaymentMethod->value)],
            'switch_on' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function secretKeys(): array
    {
        return ['client_id', 'client_secret', 'cfa_key'];
    }

    public function labels(): array
    {
        return [
            'api_url' => 'Adresse de l\'API',
            'token_url' => 'Adresse du jeton OAuth',
            'scope' => 'Portée OAuth (vide = .default)',
            'funder_organisation_id' => 'Fiche financeur de l\'OPCO (vide = trouvée par son nom)',
            'payment_method_id' => 'Mode de règlement des virements',
            'switch_on' => 'Date de bascule (échéances ouvertes avant : jamais facturées par Octopus)',
            'client_id' => 'Identifiant du client OAuth',
            'client_secret' => 'Secret du client OAuth',
            'cfa_key' => 'Clé CFA',
        ];
    }

    public function fields(): array
    {
        return [
            'payment_method_id' => [
                'type' => 'select',
                'options' => ReferenceItem::options(ReferenceList::PaymentMethod)
                    ->map(fn (ReferenceItem $i) => ['value' => (string) $i->id, 'label' => (string) $i->label])->values()->all(),
            ],
            'switch_on' => ['type' => 'text', 'help' => 'AAAA-MM-JJ'],
        ];
    }

    public function test(ConnectorConfig $c): ConnectionTestResult
    {
        try {
            $this->client->token($c, fresh: true);
            $this->client->status($c);
            if (! static::readsCfaKeyInfo()) {
                $this->client->checkCfaKey($c);

                return new ConnectionTestResult(true, 'Connexion à '.static::label().' réussie. Clé CFA acceptée ('.static::shortLabel().' ne donne pas sa date de fin).');
            }
            $siren = self::siren($c);
            if ($siren === null) {
                return new ConnectionTestResult(false, 'Indiquez le SIRET de la société pour vérifier la clé CFA.');
            }
            $expires = $this->client->cfaKeyExpiresOn($c, $siren);
            $until = $expires === null ? '' : ' Clé CFA valable jusqu\'au '.CarbonImmutable::parse($expires)->format('d/m/Y').'.';

            return new ConnectionTestResult(true, 'Connexion à '.static::label().' réussie.'.$until);
        } catch (OpcoFailed|OpcoRetryLater $e) {
            return new ConnectionTestResult(false, $e->getMessage());
        } catch (Throwable) {
            return new ConnectionTestResult(false, 'Test de connexion à l\'OPCO impossible.');
        }
    }

    /** readsCfaKeyInfo() of the connector of this key. */
    public static function readsCfaKeyInfoFor(string $key): bool
    {
        foreach (self::ALL as $class) {
            if ($class::key() === $key) {
                return $class::readsCfaKeyInfo();
            }
        }

        return true;
    }

    /** The OPCO's name without « (API Convergence) ». */
    public static function shortLabel(): string
    {
        return trim(str_replace('(API Convergence)', '', static::label()));
    }

    /** The SIREN of the configuration's company, else of the default company. */
    public static function siren(ConnectorConfig $c): ?string
    {
        $company = $c->company_id !== null ? Company::query()->find($c->company_id) : null;
        $company ??= Company::query()->where('is_default', true)->first();
        $siret = $company?->siret;

        return is_string($siret) && strlen($siret) === 14 ? substr($siret, 0, 9) : null;
    }
}
