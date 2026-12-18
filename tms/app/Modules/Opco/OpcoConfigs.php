<?php

namespace App\Modules\Opco;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Opco\OpcoConnector;
use App\Modules\Crm\Public\Funders;
use App\Modules\Opco\Models\OpcoConnection;
use Illuminate\Support\Str;

/**
 * The OPCO configurations of the organisme (one per OPCO and per company,
 * or for the whole organisme) and the funder fiche each one stands for.
 */
final class OpcoConfigs
{
    /** @return list<string> */
    public static function keys(): array
    {
        return array_map(fn (string $class) => $class::key(), OpcoConnector::ALL);
    }

    /** @return list<ConnectorConfig> */
    public static function active(): array
    {
        return ConnectorConfig::query()->whereIn('connector_key', self::keys())->where('enabled', true)
            ->orderBy('connector_key')->orderBy('created_at')->get()->all();
    }

    /** The configuration of the company, else the one of the whole organisme (enabled only). */
    public static function for(string $connectorKey, ?string $companyId): ?ConnectorConfig
    {
        $configs = ConnectorConfig::query()->where('connector_key', $connectorKey)->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('company_id')->when($companyId, fn ($q2, string $id) => $q2->orWhere('company_id', $id)))
            ->get();

        return $configs->firstWhere('company_id', $companyId) ?? $configs->firstWhere('company_id', null);
    }

    /** The funder fiche of the configuration: its setting when it names a funder, else the OPCO found by its official name. */
    public static function funderOf(ConnectorConfig $c): ?string
    {
        $funders = app(Funders::class);
        $set = $c->settings['funder_organisation_id'] ?? null;
        if (is_string($set) && Str::isUuid($set) && $funders->find($set) !== null) {
            return $set;
        }
        $class = self::connectorClass($c->connector_key);
        if ($class === null) {
            return null;
        }
        $official = collect($funders->officialOpcos())->firstWhere('key', $class::officialKey());

        return $official === null ? null : $funders->existing((string) $official['label'], $class::officialKey());
    }

    /** The configuration that stands for this funder fiche, for the company (else the organisme). */
    public static function byFunder(string $organisationId, ?string $companyId): ?ConnectorConfig
    {
        foreach (self::keys() as $key) {
            $config = self::for($key, $companyId);
            if ($config !== null && self::funderOf($config) === $organisationId) {
                return $config;
            }
        }

        return null;
    }

    public static function connection(ConnectorConfig $c): OpcoConnection
    {
        return OpcoConnection::query()->firstOrCreate(['connector_config_id' => $c->id]);
    }

    /** @return class-string<OpcoConnector>|null */
    public static function connectorClass(string $key): ?string
    {
        foreach (OpcoConnector::ALL as $class) {
            if ($class::key() === $key) {
                return $class;
            }
        }

        return null;
    }
}
