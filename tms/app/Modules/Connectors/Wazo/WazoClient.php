<?php

namespace App\Modules\Connectors\Wazo;

use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\HostPolicy;
use App\Modules\Connectors\Wazo\Data\PhoneUser;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Calls of a Wazo Platform server (wazo-auth, wazo-confd, wazo-call-logd)
 * with the account reserved to Octopus-ERP.
 *
 *  - the token is cached encrypted, under a key holding the tenant and the
 *    credentials, and renewed once on a 401;
 *  - https only, the certificate always checked (against the organisme's own
 *    authority alone when one is saved), checked addresses pinned, no redirect;
 *  - Wazo answers 401 for an expired token as for a missing right: refused
 *    again with a fresh token, the message names the right;
 *  - messages in French, never the text of the server nor a secret.
 */
class WazoClient
{
    public const TIMEOUT_SECONDS = 10;

    public const CONNECT_TIMEOUT_SECONDS = 5;

    public const PAGE_SIZE = 200;

    public const MAX_PAGES = 25;

    private const TOKEN_SECONDS = 3600;

    public static function cacheKey(ConnectorConfig $c): string
    {
        $credentials = hash('sha256', implode("\0", [(string) ($c->settings['api_url'] ?? ''), (string) ($c->settings['username'] ?? ''), (string) $c->secret('password')]));

        return "tenant:{$c->tenant_id}:wazo:{$c->id}:token:".substr($credentials, 0, 16);
    }

    /** @throws WazoFailed|WazoRetryLater */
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

        $username = $c->settings['username'] ?? null;
        $password = $c->secret('password');
        if (! is_string($username) || $username === '' || $password === null) {
            throw new WazoFailed('Configuration Wazo incomplète : identifiant ou mot de passe manquant.', configuration: true);
        }
        $response = $this->send($c, $this->http()->withBasicAuth($username, $password), 'POST', '/api/auth/0.1/token', ['json' => ['expiration' => self::TOKEN_SECONDS]]);
        if (in_array($response->status(), [401, 403], true)) {
            throw new WazoFailed('Identifiant ou mot de passe refusé par Wazo.', configuration: true);
        }
        $token = $response->json('data.token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new WazoFailed('Réponse inattendue : cette adresse n\'est pas celle d\'un serveur Wazo.', configuration: true);
        }
        Cache::put($key, Crypt::encryptString($token), self::TOKEN_SECONDS - 300);

        return $token;
    }

    /** @throws WazoFailed|WazoRetryLater */
    public function version(ConnectorConfig $c): string
    {
        $version = $this->api($c, '/api/confd/1.1/infos', 'confd.infos.read')->json('wazo_version');

        return is_string($version) ? mb_substr($version, 0, 20) : 'de version inconnue';
    }

    /**
     * Every user of the phone system, by name.
     *
     * @return list<PhoneUser>
     *
     * @throws WazoFailed|WazoRetryLater
     */
    public function users(ConnectorConfig $c): array
    {
        $users = [];
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $items = $this->api($c, '/api/confd/1.1/users', 'confd.users.read', [
                'limit' => self::PAGE_SIZE, 'offset' => $page * self::PAGE_SIZE, 'order' => 'firstname',
            ])->json('items');
            if (! is_array($items)) {
                throw new WazoFailed('Réponse inattendue de Wazo : la liste des utilisateurs est illisible.');
            }
            foreach (array_filter($items, is_array(...)) as $row) {
                $user = PhoneUser::fromApi($row);
                if ($user !== null) {
                    $users[$user->id] = $user;
                }
            }
            if (count($items) < self::PAGE_SIZE) {
                break;
            }
        }

        return array_values($users);
    }

    /** @throws WazoFailed|WazoRetryLater when the call log cannot be read */
    public function checkCallLog(ConnectorConfig $c): void
    {
        $this->api($c, '/api/call-logd/1.0/cdr', 'call-logd.cdr.read', ['limit' => 1]);
    }

    /** Whether the account may place calls; none is placed. */
    public function mayCall(ConnectorConfig $c): bool
    {
        $token = $this->token($c);

        return $this->send($c, $this->http(), 'HEAD', '/api/auth/0.1/token/'.rawurlencode($token), ['query' => ['scope' => 'calld.calls.create']])->successful();
    }

    /**
     * A reading of the API; $right is what Wazo asks for it.
     *
     * @param  array<string, int|string>  $query
     */
    private function api(ConnectorConfig $c, string $path, string $right, array $query = []): Response
    {
        $call = fn (string $token): Response => $this->send($c, $this->http()->withHeader('X-Auth-Token', $token), 'GET', $path, $query === [] ? [] : ['query' => $query]);

        $response = $call($this->token($c));
        if ($response->status() === 401) {
            $response = $call($this->token($c, fresh: true));
        }

        return match (true) {
            $response->successful() => $response,
            in_array($response->status(), [401, 403], true) => throw new WazoFailed("Le compte Wazo n'a pas le droit « {$right} » : ajoutez-le sur le standard.", configuration: true),
            default => throw new WazoFailed("Wazo a refusé la demande (HTTP {$response->status()})."),
        };
    }

    /**
     * @param  array<string, mixed>  $options
     *
     * @throws WazoFailed|WazoRetryLater
     */
    private function send(ConnectorConfig $c, PendingRequest $request, string $method, string $path, array $options): Response
    {
        $address = $c->settings['api_url'] ?? null;
        $ips = is_string($address) ? WazoAddress::check($address) : WazoAddress::FORMAT;
        if (! is_string($address) || is_string($ips)) {
            throw new WazoFailed(is_string($ips) ? $ips : WazoAddress::FORMAT, configuration: true);
        }
        $url = rtrim(trim($address), '/').$path;
        $transport = HostPolicy::pinned($url, $ips);
        $authority = $c->settings['ca_certificate'] ?? null;
        if (is_string($authority) && $authority !== '') {
            $transport['curl'][CURLOPT_CAINFO_BLOB] = $authority;
            // The blob alone adds to the authorities of the system: this directory,
            // which holds none, takes their place. The check itself stays on.
            $transport['verify'] = __DIR__;
        }

        try {
            $response = $request->withOptions($transport)->send($method, $url, $options);
        } catch (ConnectionException) {
            throw new WazoRetryLater('Wazo est injoignable : vérifiez l\'adresse, le réseau et le certificat du serveur.');
        }
        if ($response->status() === 429 || $response->serverError()) {
            throw new WazoRetryLater("Wazo est indisponible (HTTP {$response->status()}).");
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)->withoutRedirecting();
    }
}
