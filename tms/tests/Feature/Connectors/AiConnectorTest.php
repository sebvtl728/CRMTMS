<?php

use App\Modules\Connectors\Ai\Ai;
use App\Modules\Connectors\Ai\AiClient;
use App\Modules\Connectors\Ai\AiConnector;
use App\Modules\Connectors\Ai\AiEndpoint;
use App\Modules\Connectors\Ai\AiInvalidResponse;
use App\Modules\Connectors\Ai\AiSchema;
use App\Modules\Connectors\Ai\AiUnavailable;
use App\Modules\Connectors\Ai\AnthropicClient;
use App\Modules\Connectors\Core\ConnectorConfig;
use App\Modules\Connectors\Core\ConnectorRegistry;
use App\Modules\Connectors\Core\ConnectorRun;
use App\Modules\Connectors\Core\HostPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

const AI_PROVIDER_TEXT = 'invalid x-api-key: request id req_011CSecretProviderText';
const AI_PROMPT = 'Programme confidentiel : formation Excel avancé pour Mme Dupont';

beforeEach(function () {
    HostPolicy::resolveUsing(fn (string $host): array => match ($host) {
        'ia.lan' => ['192.168.1.20'],
        'other.lan' => ['192.168.1.30'],
        'metadata.lan' => ['169.254.169.254'],
        'localhost' => ['127.0.0.1'],
        'public.example.com' => ['203.0.113.50'],
        'app', 'caddy', 'worker', 'scheduler', 'vite' => ['172.18.0.2'],
        'postgres' => ['172.18.0.3'],
        'redis' => ['172.18.0.4', 'fd00::4'],
        'mapped.lan' => ['::ffff:172.18.0.5'],
        'app.example.com' => ['192.168.1.40'],
        'gotenberg' => ['172.18.0.5'],
        default => ['203.0.113.40'],
    });
    config(['tms.connectors.allow_local_ai' => true]);
});
afterEach(fn () => HostPolicy::resolveUsing(null));

/** @param  array<string, mixed>  $stubs */
function aiHttp(array $stubs): void
{
    Http::swap((new Factory)->preventStrayRequests());
    Http::fake($stubs);
}

/** @param  array<string, mixed>  $settings */
function aiConfig(array $settings = [], ?string $key = 'sk-test-'.'0123456789abcdef', bool $enabled = true): ConnectorConfig
{
    tenant();
    $config = new ConnectorConfig(['connector_key' => 'ai', 'company_id' => null]);
    $config->fill(['enabled' => $enabled, 'settings' => ['provider' => 'anthropic', ...$settings], 'secrets' => $key === null ? null : ['api_key' => $key]])->save();

    return $config;
}

function aiLocalConfig(bool $local = true, string $baseUrl = 'http://192.168.1.20:11434/v1'): ConnectorConfig
{
    return aiConfig(['provider' => 'openai_compatible', 'base_url' => $baseUrl, 'model' => 'llama3.1:8b', 'local_network' => $local], key: null);
}

/** @return array<string, mixed> */
function aiSchema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string', 'maxLength' => 20],
            'hours' => ['type' => 'number', 'minimum' => 0],
        ],
        'required' => ['title', 'hours'],
        'additionalProperties' => false,
    ];
}

/** @return array<string, mixed> */
function anthropicAnswer(string $text, string $stop = 'end_turn'): array
{
    return ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'stop_reason' => $stop, 'content' => [['type' => 'text', 'text' => $text]]];
}

/** @return array<string, mixed> */
function openAiAnswer(string $content, string $finish = 'stop'): array
{
    return ['id' => 'chatcmpl-1', 'choices' => [['index' => 0, 'finish_reason' => $finish, 'message' => ['role' => 'assistant', 'content' => $content]]]];
}

function aiCall(): array
{
    return app(Ai::class)->structured('Tu extrais une formation.', AI_PROMPT, aiSchema(), 'training.from_pdf');
}

// --- Anthropic ---------------------------------------------------------------

it('asks Anthropic for a structured answer and returns the decoded object', function () {
    aiConfig();
    $pinned = null;
    Http::swap((new Factory)->preventStrayRequests());
    Http::fake(['api.anthropic.com/v1/messages' => function (Request $request, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE] ?? null;

        return Http::response(anthropicAnswer('{"title":"Excel","hours":14}'));
    }]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);

    Http::assertSent(function (Request $r) {
        $body = $r->data();

        return $r->url() === 'https://api.anthropic.com/v1/messages'
            && $r->hasHeader('x-api-key', 'sk-test-0123456789abcdef')
            && $r->hasHeader('anthropic-version', AnthropicClient::API_VERSION)
            && $body['model'] === AnthropicClient::DEFAULT_MODEL
            && $body['system'] === 'Tu extrais une formation.'
            && $body['messages'] === [['role' => 'user', 'content' => AI_PROMPT]]
            && $body['max_tokens'] <= AnthropicClient::MAX_OUTPUT_TOKENS
            && $body['output_config']['format']['type'] === 'json_schema'
            // Constraints the API does not accept are checked here, not sent.
            && ! isset($body['output_config']['format']['schema']['properties']['title']['maxLength'])
            && $body['output_config']['format']['schema']['required'] === ['title', 'hours']
            && ! isset($body['temperature']);
    });
    expect($pinned)->toBe(['api.anthropic.com:443:203.0.113.40']);
});

it('uses the model chosen by the administrator', function () {
    aiConfig(['model' => 'claude-haiku-5-5']);
    aiHttp(['*' => Http::response(anthropicAnswer('{"title":"Excel","hours":7}'))]);

    aiCall();

    Http::assertSent(fn (Request $r) => $r->data()['model'] === 'claude-haiku-5-5');
});

it('turns an unusable Anthropic answer into AiInvalidResponse (broken json, wrong types, too long, refusal, truncated)', function (array $answer) {
    aiConfig();
    aiHttp(['*' => Http::response($answer)]);

    expect(fn () => aiCall())->toThrow(AiInvalidResponse::class, AiInvalidResponse::MESSAGE);
})->with([
    'broken json' => [anthropicAnswer('{"title":"Excel",')],
    'not an object' => [anthropicAnswer('["Excel"]')],
    'wrong type' => [anthropicAnswer('{"title":"Excel","hours":"quatorze"}')],
    'missing field' => [anthropicAnswer('{"title":"Excel"}')],
    'too long' => [anthropicAnswer('{"title":"'.str_repeat('x', 21).'","hours":7}')],
    'below minimum' => [anthropicAnswer('{"title":"Excel","hours":-1}')],
    'refusal' => [anthropicAnswer('{"title":"Excel","hours":7}', 'refusal')],
    'truncated' => [anthropicAnswer('{"title":"Excel","hours":7}', 'max_tokens')],
    'no text block' => [['stop_reason' => 'end_turn', 'content' => []]],
]);

it('drops keys the schema does not declare', function () {
    aiConfig();
    aiHttp(['*' => Http::response(anthropicAnswer('{"title":"Excel","hours":7,"extra":"x"}'))]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 7]);
});

it('answers a fixed French message on refused credentials, never the provider text', function (int $status) {
    aiConfig();
    aiHttp(['*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => AI_PROVIDER_TEXT]], $status)]);

    try {
        aiCall();
        $this->fail('AiUnavailable expected');
    } catch (AiUnavailable $e) {
        expect($e->getMessage())->toBe(AiUnavailable::CREDENTIALS)
            ->and($e->getMessage())->not->toContain('req_')
            ->and($e->retryable)->toBeFalse();
    }
})->with([401, 403]);

it('reports a busy, failing or unreachable provider as AiUnavailable, retryable', function (Closure $stub) {
    aiConfig();
    aiHttp(['*' => $stub]);

    try {
        aiCall();
        $this->fail('AiUnavailable expected');
    } catch (AiUnavailable $e) {
        expect($e->retryable)->toBeTrue()
            ->and($e->getMessage())->toBeIn([AiUnavailable::UNREACHABLE, AiUnavailable::BUSY])
            ->and($e->getStatusCode())->toBe(503);
    }
})->with([
    '429' => [fn () => Http::response(['error' => ['message' => AI_PROVIDER_TEXT]], 429)],
    '500' => [fn () => Http::response('boom', 500)],
    '529 overloaded' => [fn () => Http::response(['error' => ['type' => 'overloaded_error']], 529)],
    'timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out after 120000 milliseconds')],
]);

it('waits 120 seconds at most and bounds the output', function () {
    aiConfig();
    $timeout = null;
    Http::swap((new Factory)->preventStrayRequests());
    Http::fake(['*' => function (Request $r, array $options) use (&$timeout) {
        $timeout = $options['timeout'] ?? null;

        return Http::response(anthropicAnswer('{"title":"Excel","hours":7}'));
    }]);

    aiCall();

    expect($timeout)->toBe(120);
});

// --- Compatible OpenAI -------------------------------------------------------

it('asks an OpenAI-compatible server for a json_schema answer', function () {
    aiConfig(['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1/', 'model' => 'mistral-large'], key: 'sk-openai-key-123');
    aiHttp(['llm.example.com/*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);

    Http::assertSent(function (Request $r) {
        $body = $r->data();

        return $r->url() === 'https://llm.example.com/v1/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer sk-openai-key-123')
            && $body['model'] === 'mistral-large'
            && $body['messages'][0] === ['role' => 'system', 'content' => 'Tu extrais une formation.']
            && $body['messages'][1] === ['role' => 'user', 'content' => AI_PROMPT]
            && $body['response_format']['type'] === 'json_schema'
            && $body['response_format']['json_schema']['strict'] === true
            && $body['response_format']['json_schema']['schema']['required'] === ['title', 'hours'];
    });
});

it('sends no Authorization header without a key', function () {
    aiLocalConfig();
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    aiCall();

    Http::assertSent(fn (Request $r) => ! $r->hasHeader('Authorization'));
});

it('falls back to json_object when the server rejects json_schema', function () {
    aiConfig(['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1', 'model' => 'old-model'], key: null);
    aiHttp(['*' => Http::sequence()
        ->push(['error' => ['message' => 'response_format json_schema not supported']], 400)
        ->push(openAiAnswer("```json\n{\"title\":\"Excel\",\"hours\":14}\n```"))]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);

    $sent = Http::recorded()->map(fn (array $pair) => $pair[0]->data()['response_format']['type'])->all();
    expect($sent)->toBe(['json_schema', 'json_object']);
    Http::assertSent(fn (Request $r) => $r->data()['response_format']['type'] === 'json_object'
        && str_contains($r->data()['messages'][0]['content'], '"required":["title","hours"]'));
});

it('turns an unusable OpenAI-compatible answer into AiInvalidResponse', function (array $answer) {
    aiLocalConfig();
    aiHttp(['*' => Http::response($answer)]);

    expect(fn () => aiCall())->toThrow(AiInvalidResponse::class, AiInvalidResponse::MESSAGE);
})->with([
    'broken json' => [openAiAnswer('{"title":')],
    'prose' => [openAiAnswer('Voici la formation : Excel, 14 h.')],
    'wrong type' => [openAiAnswer('{"title":14,"hours":14}')],
    'truncated' => [openAiAnswer('{"title":"Excel","hours":14}', 'length')],
    'no choice' => [['choices' => []]],
]);

it('answers fixed French messages for OpenAI-compatible errors', function () {
    aiLocalConfig();
    aiHttp(['*' => Http::response(['error' => ['message' => AI_PROVIDER_TEXT]], 401)]);
    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::CREDENTIALS);

    aiHttp(['*' => Http::response(['error' => ['message' => AI_PROVIDER_TEXT]], 404)]);
    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::REJECTED);
});

it('names the model when the server refuses it, never the provider text', function (array $body, int $status) {
    aiLocalConfig();
    aiHttp(['*' => Http::response($body, $status)]);

    try {
        aiCall();
        $this->fail('AiUnavailable expected');
    } catch (AiUnavailable $e) {
        expect($e->getMessage())->toBe(AiUnavailable::modelRefused('llama3.1:8b')->getMessage())
            ->and($e->getMessage())->toContain('« llama3.1:8b »')
            ->and($e->getMessage())->not->toContain(AI_PROVIDER_TEXT)
            ->and($e->retryable)->toBeFalse();
    }
})->with([
    'LiteLLM key not allowed' => [['error' => ['message' => AI_PROVIDER_TEXT, 'type' => 'key_model_access_denied', 'param' => 'model', 'code' => '403']], 403],
    'OpenAI unknown model' => [['error' => ['message' => AI_PROVIDER_TEXT, 'type' => 'invalid_request_error', 'code' => 'model_not_found']], 404],
    'param model' => [['error' => ['message' => AI_PROVIDER_TEXT, 'param' => 'model']], 400],
]);

it('names the model when Anthropic does not know it', function () {
    aiConfig(['model' => 'claude-inconnu']);
    aiHttp(['*' => Http::response(['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'model: claude-inconnu']], 404)]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::modelRefused('claude-inconnu')->getMessage());
});

it('shows the refused model in the connection test', function () {
    $this->actingAs(admin(twoFactor: true));
    aiLocalConfig();
    aiHttp(['*' => Http::response(['error' => ['message' => AI_PROVIDER_TEXT, 'type' => 'key_model_access_denied', 'param' => 'model']], 403)]);

    $message = AiUnavailable::modelRefused('llama3.1:8b')->getMessage();
    $this->postJson('/admin/connectors/ai/test')->assertOk()->assertJson(['ok' => false, 'message' => $message]);
});

// --- Network policy (Review Focus 3) ----------------------------------------

it('refuses a server on the local network when the box is not checked, without any request', function (string $baseUrl) {
    aiLocalConfig(local: false, baseUrl: $baseUrl);
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    Http::assertNothingSent();
})->with([
    'private ip, http' => ['http://192.168.1.20:11434/v1'],
    'private ip, https' => ['https://192.168.1.20/v1'],
    'name resolving to a private ip' => ['https://ia.lan/v1'],
    'loopback' => ['https://127.0.0.1:8000/v1'],
]);

it('reaches the checked local server, pinned to its address, when the box is checked', function () {
    aiLocalConfig(baseUrl: 'http://ia.lan:11434/v1');
    $pinned = null;
    Http::swap((new Factory)->preventStrayRequests());
    Http::fake(['*' => function (Request $r, array $options) use (&$pinned) {
        $pinned = $options['curl'][CURLOPT_RESOLVE] ?? null;

        return Http::response(openAiAnswer('{"title":"Excel","hours":14}'));
    }]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);
    Http::assertSent(fn (Request $r) => $r->url() === 'http://ia.lan:11434/v1/chat/completions');
    expect($pinned)->toBe(['ia.lan:11434:192.168.1.20']);
});

it('opens only the registered host and port: another internal host, port or scheme stays refused', function () {
    $endpoint = AiEndpoint::fromConfig(aiLocalConfig(baseUrl: 'http://192.168.1.20:11434/v1'));

    expect($endpoint->guard('http://192.168.1.20:11434/v1/chat/completions'))->toBe(['192.168.1.20']);
    foreach (['http://192.168.1.30:11434/v1/chat/completions', 'http://192.168.1.20:8080/v1/chat/completions', 'http://other.lan:11434/v1', 'https://192.168.1.20:11434/v1', 'http://169.254.169.254/latest/meta-data'] as $url) {
        expect(fn () => $endpoint->guard($url))->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    }
});

it('never reaches a link-local or reserved address, even with the box checked', function () {
    aiLocalConfig(baseUrl: 'http://metadata.lan/v1');
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    Http::assertNothingSent();
});

it('does not follow a redirect, from the local server or from a public provider', function () {
    aiLocalConfig();
    aiHttp(['*' => Http::response('', 302, ['Location' => 'http://192.168.1.30/admin'])]);
    expect(fn () => aiCall())->toThrow(AiUnavailable::class);
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '192.168.1.30'));

    ConnectorConfig::query()->delete();
    aiConfig();
    aiHttp(['*' => Http::response('', 307, ['Location' => 'http://169.254.169.254/'])]);
    expect(fn () => aiCall())->toThrow(AiUnavailable::class);
    Http::assertSentCount(1);
});

it('refuses the TMS\'s own stack, even with the box checked: the AI must be another machine', function (string $baseUrl) {
    aiLocalConfig(baseUrl: $baseUrl);
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    Http::assertNothingSent();
})->with([
    'loopback' => ['http://127.0.0.1:11434/v1'],
    'localhost' => ['http://localhost:11434/v1'],
    'service name' => ['http://postgres:5432/v1'],
    'service address' => ['http://172.18.0.3:5432/v1'],
    'gotenberg' => ['http://gotenberg:3000/v1'],
    'v4-mapped literal' => ['http://[::ffff:172.18.0.3]:5432/v1'],
    'v4-mapped hex literal' => ['http://[::ffff:ac12:3]:5432/v1'],
    'v4-compatible literal' => ['http://[::172.18.0.3]:5432/v1'],
    'expanded ipv6 literal' => ['http://[fd00:0:0:0:0:0:0:4]:6379/v1'],
    'zero-padded ipv6 literal' => ['http://[fd00:0000:0000:0000:0000:0000:0000:0004]:6379/v1'],
    'name resolving to a v4-mapped stack address' => ['http://mapped.lan:3000/v1'],
    'service.local' => ['http://app.local:8000/v1'],
    'service.internal' => ['http://postgres.internal:5432/v1'],
]);

it('does not refuse a public-looking name whose first label is a service name', function () {
    aiLocalConfig(baseUrl: 'http://app.example.com:11434/v1');
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);
});

it('allows http with the box checked only towards private addresses', function () {
    aiLocalConfig(baseUrl: 'http://public.example.com/v1');
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);
    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    Http::assertNothingSent();

    ConnectorConfig::query()->delete();
    aiLocalConfig(baseUrl: 'https://public.example.com/v1');
    expect(aiCall())->toBe(['title' => 'Excel', 'hours' => 14]);
});

it('refuses a local server at call time when the platform does not allow it (multi mode)', function () {
    aiLocalConfig();
    config(['tms.connectors.allow_local_ai' => false]);
    aiHttp(['*' => Http::response(openAiAnswer('{"title":"Excel","hours":14}'))]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::HOST_REFUSED);
    Http::assertNothingSent();
});

it('refuses a response bigger than 2 MB', function () {
    aiConfig();
    aiHttp(['*' => Http::response(anthropicAnswer('{"title":"'.str_repeat('x', AiClient::MAX_RESPONSE_BYTES).'","hours":7}'))]);
    expect(fn () => aiCall())->toThrow(AiInvalidResponse::class);

    $progress = null;
    aiHttp(['*' => function (Request $r, array $options) use (&$progress) {
        $progress = $options['progress'] ?? null;

        return Http::response(anthropicAnswer('{"title":"Excel","hours":7}'));
    }]);
    aiCall();
    expect($progress)->toBeCallable();
    $progress(0, 1024, 0, 0); // under the limit: goes on
    expect(fn () => $progress(0, AiClient::MAX_RESPONSE_BYTES + 1, 0, 0))->toThrow(RuntimeException::class)
        ->and(fn () => $progress(AiClient::MAX_RESPONSE_BYTES + 1, 0, 0, 0))->toThrow(RuntimeException::class);
});

it('asks Anthropic for a low effort extraction with room for thinking', function () {
    aiConfig();
    aiHttp(['*' => Http::response(anthropicAnswer('{"title":"Excel","hours":7}'))]);

    aiCall();

    Http::assertSent(fn (Request $r) => $r->data()['output_config']['effort'] === 'low' && $r->data()['max_tokens'] === 32000);
});

it('accepts an integral float where the schema asks for an integer', function () {
    aiConfig();
    $schema = ['type' => 'object', 'properties' => ['count' => ['type' => 'integer', 'maximum' => 30]], 'required' => ['count'], 'additionalProperties' => false];
    aiHttp(['*' => Http::sequence()->push(anthropicAnswer('{"count":7.0}'))->push(anthropicAnswer('{"count":7.5}'))]);

    expect(app(Ai::class)->structured('s', 'u', $schema, 'test'))->toBe(['count' => 7]);
    expect(fn () => app(Ai::class)->structured('s', 'u', $schema, 'test'))->toThrow(AiInvalidResponse::class);
});

// --- Service, journal, limiter -----------------------------------------------

it('is configured only when enabled and complete', function () {
    expect(app(Ai::class)->configured())->toBeFalse();

    $config = aiConfig(key: null);
    expect(app(Ai::class)->configured())->toBeFalse();

    $config->update(['secrets' => ['api_key' => 'sk-test-x123']]);
    expect(app(Ai::class)->configured())->toBeTrue();

    $config->update(['enabled' => false]);
    expect(app(Ai::class)->configured())->toBeFalse();

    $config->update(['enabled' => true, 'settings' => ['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1']]);
    expect(app(Ai::class)->configured())->toBeFalse(); // model missing

    $config->update(['settings' => ['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1', 'model' => 'm']]);
    expect(app(Ai::class)->configured())->toBeTrue();
});

it('refuses to call without a configuration, with a French message', function () {
    tenant();
    aiHttp([]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::NOT_CONFIGURED);
});

it('journals each call with purpose, provider and duration, never the content', function () {
    $user = chargeRelations();
    $this->actingAs($user);
    aiConfig();
    aiHttp(['*' => Http::sequence()
        ->push(anthropicAnswer('{"title":"Réponse secrète","hours":7}'))
        ->push(['error' => ['message' => AI_PROVIDER_TEXT]], 500)]);

    aiCall();
    expect(fn () => aiCall())->toThrow(AiUnavailable::class);

    $runs = ConnectorRun::query()->orderBy('started_at')->orderBy('id')->get();
    expect($runs)->toHaveCount(2)
        ->and($runs->pluck('status')->sort()->values()->all())->toBe(['failed', 'success']);

    $ok = $runs->firstWhere('status', 'success');
    expect($ok->summary)->toContain('training.from_pdf')->toContain('Anthropic')->toContain('ms')->toContain($user->id)
        ->and($ok->finished_at)->not->toBeNull();
    $failed = $runs->firstWhere('status', 'failed');
    expect($failed->error)->toBe(AiUnavailable::UNREACHABLE)->and($failed->summary)->toContain('training.from_pdf');

    $all = json_encode(DB::table('connector_runs')->get());
    expect($all)->not->toContain('confidentiel')->not->toContain('Dupont')->not->toContain('secrète')
        ->not->toContain('req_011')->not->toContain('Tu extrais');
});

it('accepts only a short machine purpose (no content in the journal)', function () {
    aiConfig();
    aiHttp([]);

    expect(fn () => app(Ai::class)->structured('s', 'u', aiSchema(), 'Formation de Mme Dupont'))->toThrow(InvalidArgumentException::class);
});

it('registers the ai limiter: 20 requests an hour per user and organisme', function () {
    $user = chargeRelations();
    $request = Illuminate\Http\Request::create('/x');
    $request->setUserResolver(fn () => $user);

    $limits = RateLimiter::limiter('ai')($request);
    $limit = is_array($limits) ? $limits[0] : $limits;

    expect($limit->maxAttempts)->toBe(20)
        ->and($limit->decaySeconds)->toBe(3600)
        ->and($limit->key)->toContain((string) $user->id)->toContain(tenant()->id);
});

// --- Administration screen ---------------------------------------------------

/** @return array<string, mixed> */
function aiPayload(array $settings = [], ?string $key = null): array
{
    return [
        'enabled' => true,
        'settings' => ['provider' => 'anthropic', 'model' => '', 'base_url' => '', 'local_network' => false, ...$settings],
        'secrets' => ['api_key' => $key ?? ''],
    ];
}

it('saves the Anthropic configuration with an encrypted key that never comes back to the screen', function () {
    $this->actingAs(admin(twoFactor: true));
    $key = 'sk-ant-test-'.Str::random(40);

    $this->put('/admin/connectors/ai', aiPayload(key: $key))->assertRedirect()->assertSessionHasNoErrors();

    $config = ConnectorConfig::query()->where('connector_key', 'ai')->sole();
    expect($config->secret('api_key'))->toBe($key)
        ->and(DB::table('connector_configs')->where('id', $config->id)->value('secrets'))->not->toContain($key);

    $props = $this->get('/admin/connectors/ai')->assertOk()->assertDontSee($key)->viewData('page')['props'];
    expect($props['config']['secrets_set'])->toBe(['api_key' => true])
        ->and($props['connector']['organisme_wide'])->toBeTrue()
        ->and($props['connector']['fields']['provider']['type'])->toBe('select')
        ->and($props['connector']['fields']['local_network']['type'])->toBe('checkbox')
        ->and($props['connector']['fields']['local_network']['warning'])->toContain('réseau local')
        ->and($props['connector']['fields']['model']['suggestions'])->toContain(AnthropicClient::DEFAULT_MODEL);
});

it('validates the configuration', function (array $settings, string $field) {
    $this->actingAs(admin(twoFactor: true));

    $this->putJson('/admin/connectors/ai', aiPayload($settings))->assertStatus(422)->assertJsonValidationErrors(["settings.{$field}"]);
})->with([
    'unknown provider' => [['provider' => 'gemini'], 'provider'],
    'openai without model' => [['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1'], 'model'],
    'openai without address' => [['provider' => 'openai_compatible', 'model' => 'm'], 'base_url'],
    'not a url' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'llm.example.com'], 'base_url'],
    'ftp' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'ftp://llm.example.com/v1'], 'base_url'],
    'credentials in url' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'https://u:p@llm.example.com/v1'], 'base_url'],
    'query' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'https://llm.example.com/v1?x=1'], 'base_url'],
    'http on a public server' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://llm.example.com/v1'], 'base_url'],
    'private without the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://192.168.1.20:11434/v1'], 'base_url'],
    'loopback without the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'https://localhost/v1'], 'base_url'],
    'link-local even with the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://169.254.169.254/v1', 'local_network' => true], 'base_url'],
    'own stack v4-mapped even with the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://[::ffff:ac12:4]:6379/v1', 'local_network' => true], 'base_url'],
    'own stack even with the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://redis:6379/v1', 'local_network' => true], 'base_url'],
    'loopback even with the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://127.0.0.1:11434/v1', 'local_network' => true], 'base_url'],
    'http public with the box' => [['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://public.example.com/v1', 'local_network' => true], 'base_url'],
]);

it('neither validates nor stores the address fields for Anthropic', function () {
    $this->actingAs(admin(twoFactor: true));

    $this->putJson('/admin/connectors/ai', aiPayload(['base_url' => 'ftp://junk', 'local_network' => 'peut-être'], key: 'sk-ant-x123'))->assertRedirect();

    expect(ConnectorConfig::query()->where('connector_key', 'ai')->sole()->settings)->toEqual(['provider' => 'anthropic', 'model' => null]);
});

it('refuses and hides the local network box when the platform does not allow it', function () {
    config(['tms.connectors.allow_local_ai' => false]);
    $this->actingAs(admin(twoFactor: true));

    $this->putJson('/admin/connectors/ai', aiPayload(['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'http://192.168.1.20:11434/v1', 'local_network' => true]))
        ->assertStatus(422)->assertJsonValidationErrors(['settings.base_url' => 'Les serveurs d\'IA sur le réseau local ne sont pas autorisés sur cette plateforme.']);

    $props = $this->get('/admin/connectors/ai')->assertOk()->viewData('page')['props'];
    expect($props['connector']['fields']['local_network']['hidden'])->toBeTrue();
});

it('accepts a local server when the box is checked', function () {
    $this->actingAs(admin(twoFactor: true));

    $this->putJson('/admin/connectors/ai', aiPayload(['provider' => 'openai_compatible', 'model' => 'llama3.1:8b', 'base_url' => 'http://192.168.1.20:11434/v1', 'local_network' => true]))
        ->assertRedirect();

    expect(ConnectorConfig::query()->where('connector_key', 'ai')->sole()->settings['local_network'])->toBeTrue();
});

it('asks for the key again when the provider or the address changes', function () {
    $this->actingAs(admin(twoFactor: true));
    $this->put('/admin/connectors/ai', aiPayload(['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'https://llm.example.com/v1'], key: 'sk-first-key'))->assertSessionHasNoErrors();

    $this->putJson('/admin/connectors/ai', aiPayload(['provider' => 'openai_compatible', 'model' => 'm', 'base_url' => 'https://evil.example.com/v1']))
        ->assertStatus(422)->assertJsonValidationErrors(['secrets.api_key']);
    $this->putJson('/admin/connectors/ai', aiPayload(['provider' => 'anthropic']))
        ->assertStatus(422)->assertJsonValidationErrors(['secrets.api_key']);
});

it('is reserved to administrators', function () {
    $this->actingAs(direction(twoFactor: true))->get('/admin/connectors/ai')->assertForbidden();
});

it('tests the connection with a tiny structured request', function () {
    $this->actingAs(admin(twoFactor: true));
    aiConfig(['model' => 'claude-sonnet-5-5']);
    aiHttp(['*' => Http::response(anthropicAnswer('{"ok":true,"label":null,"hours":null,"items":[]}'))]);

    $this->postJson('/admin/connectors/ai/test')->assertOk()
        ->assertJson(['ok' => true, 'message' => 'Intelligence artificielle joignable (modèle claude-sonnet-5-5).']);
    Http::assertSent(fn (Request $r) => $r->data()['output_config']['format']['schema']['required'] === ['ok', 'label', 'hours', 'items']);
});

it('reports a failed connection test with a fixed French message', function () {
    $this->actingAs(admin(twoFactor: true));
    aiConfig();
    aiHttp(['*' => Http::response(['error' => ['message' => AI_PROVIDER_TEXT]], 401)]);

    $this->postJson('/admin/connectors/ai/test')->assertOk()->assertJson(['ok' => false, 'message' => AiUnavailable::CREDENTIALS]);
    expect(ConnectorRun::query()->sole()->error)->toBe(AiUnavailable::CREDENTIALS);
});

it('is registered as an organisme-wide connector', function () {
    expect(app(ConnectorRegistry::class)->make('ai'))->toBeInstanceOf(AiConnector::class)
        ->and(AiConnector::label())->toBe('Intelligence artificielle');
});

// --- Nullable types sent as anyOf ---------------------------------------------

/** @return array<string, mixed> */
function aiNullableSchema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => ['string', 'null'], 'maxLength' => 20],
            'hours' => ['type' => ['number', 'null'], 'exclusiveMinimum' => 0],
            'modules' => ['type' => 'array', 'maxItems' => 2, 'items' => [
                'type' => 'object',
                'properties' => ['modality' => ['type' => ['string', 'null'], 'maxLength' => 5]],
                'required' => ['modality'],
                'additionalProperties' => false,
            ]],
        ],
        'required' => ['title', 'hours', 'modules'],
        'additionalProperties' => false,
    ];
}

/** The schema sent for aiNullableSchema(): nullable types as anyOf, checked keywords dropped. */
function aiNullableSent(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'title' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
            'hours' => ['anyOf' => [['type' => 'number'], ['type' => 'null']]],
            'modules' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => ['modality' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]]],
                'required' => ['modality'],
                'additionalProperties' => false,
            ]],
        ],
        'required' => ['title', 'hours', 'modules'],
        'additionalProperties' => false,
    ];
}

it('sends nullable types to Anthropic as anyOf, recursively, and still checks them here', function () {
    aiConfig();
    aiHttp(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicAnswer('{"title":null,"hours":7.5,"modules":[{"modality":null}]}'))
        ->push(anthropicAnswer('{"title":null,"hours":0,"modules":[]}'))
        ->push(anthropicAnswer('{"title":null,"hours":null,"modules":[{"modality":"Présentiel"}]}'))]);
    $call = fn () => app(Ai::class)->structured('s', 'u', aiNullableSchema(), 'test.nullable');

    expect($call())->toBe(['title' => null, 'hours' => 7.5, 'modules' => [['modality' => null]]]);
    Http::assertSent(fn (Request $r) => $r->data()['output_config']['format']['schema'] === aiNullableSent());

    // Validation on the answer is unchanged: bounds and lengths of the non-null value.
    expect($call)->toThrow(AiInvalidResponse::class);
    expect($call)->toThrow(AiInvalidResponse::class);
});

it('sends nullable types to an OpenAI-compatible server as anyOf', function () {
    aiConfig(['provider' => 'openai_compatible', 'base_url' => 'https://llm.example.com/v1', 'model' => 'mistral-large'], key: 'sk-openai-key-123');
    aiHttp(['llm.example.com/*' => Http::response(openAiAnswer('{"title":"Excel","hours":null,"modules":[]}'))]);

    expect(app(Ai::class)->structured('s', 'u', aiNullableSchema(), 'test.nullable'))->toBe(['title' => 'Excel', 'hours' => null, 'modules' => []]);
    Http::assertSent(fn (Request $r) => $r->data()['response_format']['json_schema']['schema'] === aiNullableSent());
});

it('rewrites a nullable type keeping its other keywords on the non-null branch', function () {
    expect(AiSchema::sendable(['type' => ['object', 'null'], 'properties' => ['a' => ['type' => 'string']], 'required' => ['a'], 'additionalProperties' => false]))
        ->toBe(['anyOf' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a'], 'additionalProperties' => false], ['type' => 'null']]])
        ->and(AiSchema::sendable(['type' => ['string', 'null'], 'enum' => ['a', null]]))
        ->toBe(['anyOf' => [['type' => 'string', 'enum' => ['a']], ['type' => 'null']]])
        ->and(AiSchema::sendable(['type' => ['string']]))->toBe(['type' => ['string']]);
});

// --- Anthropic schema complexity limits (16 union parameters, 24 optional) ----

/** A schema like the training sheet: more nullable fields than Anthropic accepts as unions. */
function aiWideSchema(int $strings = 18, int $numbers = 4): array
{
    $properties = [];
    for ($i = 1; $i <= $strings; $i++) {
        $properties['text_'.$i] = ['type' => ['string', 'null'], 'maxLength' => 50];
    }
    for ($i = 1; $i <= $numbers; $i++) {
        $properties['number_'.$i] = ['type' => ['number', 'null'], 'minimum' => 0];
    }

    return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
}

it('keeps a wide schema within the 16 union parameters Anthropic accepts: nullable texts sent as plain strings, empty read as null', function () {
    aiConfig();
    $answer = ['text_1' => '', 'text_2' => 'Excel', 'number_1' => null];
    for ($i = 3; $i <= 18; $i++) {
        $answer['text_'.$i] = '';
    }
    for ($i = 2; $i <= 4; $i++) {
        $answer['number_'.$i] = 7;
    }
    aiHttp(['api.anthropic.com/*' => Http::response(anthropicAnswer((string) json_encode($answer)))]);

    $result = app(Ai::class)->structured('s', 'u', aiWideSchema(), 'test.wide');

    expect($result['text_1'])->toBeNull()->and($result['text_2'])->toBe('Excel')->and($result['number_1'])->toBeNull();
    Http::assertSent(function (Request $r) {
        $sent = $r->data()['output_config']['format']['schema'];

        return AiSchema::unionCount($sent) <= AnthropicClient::MAX_UNION_PARAMETERS
            && $sent['properties']['text_1']['type'] === 'string'
            && $sent['properties']['number_1'] === ['anyOf' => [['type' => 'number'], ['type' => 'null']]];
    });
});

it('refuses a schema Anthropic would reject as too complex, without any request', function () {
    aiConfig();
    aiHttp([]);

    expect(fn () => app(Ai::class)->structured('s', 'u', aiWideSchema(strings: 0, numbers: 17), 'test.wide'))
        ->toThrow(AiUnavailable::class, AiUnavailable::SCHEMA_TOO_COMPLEX);
    Http::assertNothingSent();
});

it('names a schema refused by Anthropic, never the provider text', function () {
    aiConfig();
    aiHttp(['*' => Http::response(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Schema is too complex for compilation.']], 400)]);

    expect(fn () => aiCall())->toThrow(AiUnavailable::class, AiUnavailable::SCHEMA_TOO_COMPLEX);
});

it('tests the connection with nullable and nested fields, like a real request', function () {
    $this->actingAs(admin(twoFactor: true));
    aiConfig();
    aiHttp(['*' => Http::response(anthropicAnswer('{"ok":true,"label":null,"hours":null,"items":[{"name":"a"}]}'))]);

    $this->postJson('/admin/connectors/ai/test')->assertOk()->assertJson(['ok' => true]);
    Http::assertSent(function (Request $r) {
        $body = $r->data();
        $schema = $body['output_config']['format']['schema'];

        return $body['max_tokens'] === AnthropicClient::MAX_OUTPUT_TOKENS
            && $body['output_config']['effort'] === AnthropicClient::EFFORT
            && AiSchema::unionCount($schema) >= 2
            && $schema['properties']['items']['items']['additionalProperties'] === false;
    });
});

it('sends a list of types as one anyOf branch per type', function () {
    expect(AiSchema::sendable(['type' => ['string', 'boolean', 'null']]))
        ->toBe(['anyOf' => [['type' => 'string'], ['type' => 'boolean'], ['type' => 'null']]])
        ->and(AiSchema::unsupported(AiSchema::sendable(['type' => ['string', 'boolean', 'null']])))->toBe([]);
});

it('refuses, without any request, a schema using what Anthropic does not accept', function (array $schema) {
    aiConfig();
    aiHttp([]);

    expect(fn () => app(Ai::class)->structured('s', 'u', $schema, 'test.unsupported'))
        ->toThrow(AiUnavailable::class, AiUnavailable::SCHEMA_TOO_COMPLEX);
    Http::assertNothingSent();
})->with([
    'object without additionalProperties false' => [['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a']]],
    'oneOf' => [['type' => 'object', 'properties' => ['a' => ['oneOf' => [['type' => 'string'], ['type' => 'number']]]], 'required' => ['a'], 'additionalProperties' => false]],
]);

it('sends a connection test schema Anthropic accepts', function () {
    $this->actingAs(admin(twoFactor: true));
    aiConfig();
    aiHttp(['*' => Http::response(anthropicAnswer('{"ok":true,"label":null,"hours":null,"items":[]}'))]);

    $this->postJson('/admin/connectors/ai/test')->assertOk()->assertJson(['ok' => true]);
    Http::assertSent(fn (Request $r) => AiSchema::unsupported($r->data()['output_config']['format']['schema']) === []);
});
