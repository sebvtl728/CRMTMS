<?php

namespace App\Modules\Connectors\Opco;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Opco\Data\DossierStateRow;
use App\Modules\Connectors\Opco\Data\InvoicePayload;
use App\Modules\Connectors\Opco\Data\InvoiceStateRow;
use App\Modules\Connectors\Opco\Data\OpcoDossier;
use Generator;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Calls of the « API CFA Opco » (API Convergence, specification 3.0.4) for
 * one OPCO configuration.
 *
 *  - OAuth2 client credentials (token cached encrypted under a key holding
 *    the tenant and the configuration, renewed once on a 401) and the CFA
 *    key in X-Api-Key; EDITEUR, LOGICIEL, VERSION on every call;
 *  - https only, hosts resolved to public addresses and pinned, no redirect;
 *  - 400 / 401 / 403 / 404 → OpcoFailed (for good), 429 / 5xx / no answer
 *    → OpcoRetryLater; messages in French, the OPCO's text kept (500
 *    characters at most), the configuration's secrets masked.
 */
class OpcoClient
{
    public const TIMEOUT_SECONDS = 30;

    public const PREVIEW_TIMEOUT_SECONDS = 10;

    public const CONNECT_TIMEOUT_SECONDS = 10;

    public const MAX_PAGES = 200;

    public const EDITOR = 'Octopus-ERP';

    public const SOFTWARE = 'Octopus-ERP';

    private const TOKEN_MARGIN = 300;

    public static function cacheKey(ConnectorConfig $c): string
    {
        $credentials = hash('sha256', implode("\0", [
            (string) ($c->settings['token_url'] ?? ''),
            (string) $c->secret('client_id'),
            (string) $c->secret('client_secret'),
        ]));

        return "tenant:{$c->tenant_id}:opco:{$c->id}:token:".substr($credentials, 0, 16);
    }

    /** @throws OpcoFailed|OpcoRetryLater */
    public function token(ConnectorConfig $c, bool $fresh = false): string
    {
        $key = self::cacheKey($c);
        $cached = $fresh ? null : Cache::get($key);
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (DecryptException) {
                Cache::forget($key);
            }
        }

        $url = $this->setting($c, 'token_url', 'adresse du jeton');
        $clientId = $c->secret('client_id');
        $secret = $c->secret('client_secret');
        if ($clientId === null || $secret === null) {
            throw new OpcoFailed('Configuration OPCO incomplète : identifiant ou secret du client OAuth manquant.', configuration: true);
        }
        $scope = is_string($c->settings['scope'] ?? null) && trim($c->settings['scope']) !== '' ? trim($c->settings['scope']) : '.default';

        $response = $this->send($c, $this->http()->asForm(), 'POST', $url, ['form_params' => [
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $secret,
            'scope' => $scope,
        ]]);
        $token = $response->json('access_token');
        if ($response->status() !== 200 || ! is_string($token) || $token === '') {
            throw new OpcoFailed('Accès refusé par l\'OPCO : vérifiez l\'identifiant et le secret du client OAuth.', configuration: true);
        }
        $expiresIn = is_numeric($response->json('expires_in')) ? (int) $response->json('expires_in') : 3599;
        $ttl = min(3500, $expiresIn > 2 * self::TOKEN_MARGIN ? $expiresIn - self::TOKEN_MARGIN : intdiv($expiresIn, 2));
        if ($ttl > 0) {
            Cache::put($key, Crypt::encryptString($token), $ttl);
        }

        return $token;
    }

    /** healthy | degraded | unhealthy (GET /v1/status). */
    public function status(ConnectorConfig $c): string
    {
        $status = $this->api($c, 'GET', '/v1/status')->json('status');

        return is_string($status) ? $status : 'unhealthy';
    }

    /** The last valid day of the CFA key (GET /v2/cfakeyinfo, the key in the query as the specification wants). */
    public function cfaKeyExpiresOn(ConnectorConfig $c, string $siren): ?string
    {
        $response = $this->api($c, 'GET', '/v2/cfakeyinfo', ['query' => ['siren' => $siren, 'XAPIKEY' => (string) $c->secret('cfa_key')]]);
        if ($response->status() === 300) {
            throw new OpcoFailed("Clé CFA introuvable pour le SIREN {$siren} : vérifiez la clé saisie.", configuration: true);
        }

        return Data\ApiValues::day($response->json('dateFinValidite'));
    }

    /** @return Generator<int, DossierStateRow> */
    public function dossierStates(ConnectorConfig $c, ?string $modifiedSince): Generator
    {
        foreach ($this->pages($c, '/v2/dossiers/etats', 'EtatDossierResult', array_filter(['dateModification' => $modifiedSince])) as $row) {
            yield DossierStateRow::fromApi($row);
        }
    }

    /** GET /v2/dossiers by the OPCO's number, or the external number and the DECA number; null when unknown. */
    public function dossier(ConnectorConfig $c, ?string $numeroInterne, ?string $numeroExterne = null, ?string $numeroDeca = null, int $timeout = self::TIMEOUT_SECONDS): ?OpcoDossier
    {
        $query = $numeroInterne !== null ? ['numeroInterne' => $numeroInterne] : ['numeroExterne' => (string) $numeroExterne, 'numeroDeca' => (string) $numeroDeca];
        $response = $this->api($c, 'GET', '/v2/dossiers', ['query' => $query], allowNotFound: true, timeout: $timeout);
        if ($response->status() === 404) {
            return null;
        }
        $json = $response->json();

        return is_array($json) ? OpcoDossier::fromApi($json) : null;
    }

    /** POST /v1/factures (JSON + PDF); returns the OPCO's number of the invoice. */
    public function sendInvoice(ConnectorConfig $c, InvoicePayload $p, string $pdf, string $fileName): string
    {
        $response = $this->api($c, 'POST', '/v1/factures', [], multipart: [
            ['name' => 'facture', 'contents' => $p->toJson(), 'headers' => ['Content-Type' => 'application/json']],
            ['name' => 'fichier', 'contents' => $pdf, 'filename' => $fileName, 'headers' => ['Content-Type' => 'application/pdf']],
        ]);
        $number = Data\ApiValues::string($response->json('numeroInterneFacture'));
        if ($number === null) {
            throw new OpcoFailed('L\'OPCO n\'a pas rendu de numéro de facture.');
        }

        return $number;
    }

    /** @return Generator<int, InvoiceStateRow> */
    public function invoiceStates(ConnectorConfig $c, ?string $modifiedSince): Generator
    {
        foreach ($this->pages($c, '/v2/factures/etats', 'factures', array_filter(['dateModification' => $modifiedSince])) as $row) {
            yield InvoiceStateRow::fromApi($row);
        }
    }

    /** Reads one page of today's dossier states: the OPCO refuses a wrong or expired CFA key (403). */
    public function checkCfaKey(ConnectorConfig $c): void
    {
        $this->dossierStates($c, now('Europe/Paris')->toDateString())->current();
    }

    /**
     * @param  array<string, string>  $query
     * @return Generator<int, array<string, mixed>>
     */
    private function pages(ConnectorConfig $c, string $path, string $key, array $query): Generator
    {
        $read = 0;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $json = $this->api($c, 'GET', $path, ['query' => [...$query, 'numeroPage' => $page]])->json();
            $rows = Data\ApiValues::list(is_array($json) ? ($json[$key] ?? null) : null);
            foreach ($rows as $row) {
                yield $row;
            }
            $read += count($rows);
            $total = is_array($json) && is_numeric($json['total'] ?? null) ? (int) $json['total'] : 0;
            if ($rows === [] || $read >= $total) {
                return;
            }
        }
    }

    /**
     * One call of the API, a fresh token once on a 401.
     *
     * @param  array<string, mixed>  $options
     * @param  list<array<string, mixed>>|null  $multipart
     */
    private function api(ConnectorConfig $c, string $method, string $path, array $options = [], ?array $multipart = null, bool $allowNotFound = false, int $timeout = self::TIMEOUT_SECONDS): Response
    {
        $base = rtrim($this->setting($c, 'api_url', 'adresse de l\'API'), '/');
        $cfaKey = $c->secret('cfa_key');
        if ($cfaKey === null) {
            throw new OpcoFailed('Configuration OPCO incomplète : clé CFA manquante.', configuration: true);
        }
        $call = function (string $token) use ($c, $method, $base, $path, $options, $multipart, $cfaKey, $timeout): Response {
            $request = $this->http($timeout)->withToken($token)->withHeaders([
                'EDITEUR' => self::EDITOR,
                'LOGICIEL' => self::SOFTWARE,
                'VERSION' => (string) config('app.version'),
                'X-Api-Key' => $cfaKey,
            ]);
            if ($multipart !== null) {
                $request = $request->asMultipart();
                $options = [...$options, 'multipart' => $multipart];
            }

            return $this->send($c, $request, $method, $base.$path, $options);
        };

        $response = $call($this->token($c));
        if ($response->status() === 401) {
            $response = $call($this->token($c, fresh: true));
        }

        return match (true) {
            $response->successful(), $response->status() === 300, $allowNotFound && $response->status() === 404 => $response,
            $response->status() === 401 => throw new OpcoFailed('Accès refusé par l\'OPCO : vérifiez l\'identifiant et le secret du client OAuth.', configuration: true),
            $response->status() === 403 => throw new OpcoFailed('Clé CFA refusée ou expirée : renouvelez-la sur le portail de l\'OPCO.', configuration: true),
            default => throw new OpcoFailed($this->refusal($c, $response)),
        };
    }

    /**
     * @param  array<string, mixed>  $options
     *
     * @throws OpcoFailed|OpcoRetryLater
     */
    private function send(ConnectorConfig $c, PendingRequest $request, string $method, string $url, array $options): Response
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $problem = OpcoApiUrl::problem(preg_replace('/\?.*$/', '', $url) ?? $url);
        if ($problem !== null) {
            throw new OpcoFailed("Adresse de l'OPCO refusée : {$problem}", configuration: true);
        }
        $ips = HostPolicy::resolve($host);

        try {
            $response = $request->withOptions(HostPolicy::pinned($url, $ips))->send($method, $url, $options);
        } catch (ConnectionException) {
            throw new OpcoRetryLater('OPCO injoignable (délai dépassé ou connexion refusée).', uncertain: true);
        }
        if ($response->status() === 429 || $response->serverError()) {
            $after = trim($response->header('Retry-After'));
            throw new OpcoRetryLater("OPCO indisponible (HTTP {$response->status()}).", ctype_digit($after) ? (int) $after : null);
        }

        return $response;
    }

    private function http(int $timeout = self::TIMEOUT_SECONDS): PendingRequest
    {
        return Http::acceptJson()->timeout($timeout)->connectTimeout(min($timeout, self::CONNECT_TIMEOUT_SECONDS))->withoutRedirecting();
    }

    private function setting(ConnectorConfig $c, string $key, string $label): string
    {
        $value = $c->settings[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new OpcoFailed("Configuration OPCO incomplète : {$label} manquante.", configuration: true);
        }

        return trim($value);
    }

    /** « L'OPCO a refusé la demande : … », the OPCO's own descriptions kept, secrets masked. */
    private function refusal(ConnectorConfig $c, Response $response): string
    {
        $json = $response->json();
        $texts = [];
        foreach (Data\ApiValues::list(is_array($json) ? ($json['errors'] ?? null) : null) as $error) {
            $text = Data\ApiValues::string($error['description'] ?? null);
            if ($text !== null) {
                $texts[] = $text;
            }
        }
        $detail = $texts !== [] ? implode(' ; ', $texts) : (Data\ApiValues::string(is_array($json) ? ($json['description'] ?? null) : null) ?? "HTTP {$response->status()}");
        foreach ($c->secrets ?? [] as $secret) {
            if (mb_strlen($secret) >= 4) {
                $detail = str_replace($secret, ConnectorConfig::AUDIT_MASK, $detail);
            }
        }

        return 'L\'OPCO a refusé la demande : '.mb_substr($detail, 0, 500);
    }
}
