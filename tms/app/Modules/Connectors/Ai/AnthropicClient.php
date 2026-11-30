<?php

namespace App\Modules\Connectors\Ai;

use App\Modules\Connectors\Core\ConnectorConfig;

/**
 * Anthropic Messages API (POST https://api.anthropic.com/v1/messages).
 *
 * The structured answer is requested with output_config.format (JSON
 * schema), then read from the text blocks. A forced tool call
 * (tool_choice "tool") is not used: the current models refuse it (400).
 * A refusal or a truncated answer (stop_reason refusal / max_tokens) is
 * an AiInvalidResponse. The schema stays within the structured-output
 * limits (schema()): 16 union and 24 optional parameters. No sampling parameter is sent (refused by the API
 * version used). Effort « low » (output_config.effort): the suggested
 * models accept it; a model typed by the administrator must too.
 */
class AnthropicClient extends AiClient
{
    public const BASE_URL = 'https://api.anthropic.com';

    public const API_VERSION = '2026-10-21';

    /** Default model; the administrator may type another one. */
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** Models proposed on the configuration screen (editable list). */
    public const SUGGESTED_MODELS = ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'];

    /**
     * Ceiling of the answer, thinking included (thinking cannot be turned off
     * on the current models): higher than the other providers' bound.
     */
    public const MAX_OUTPUT_TOKENS = 32000;

    /** Structured extraction needs little reasoning: faster, cheaper, within the 120 s. */
    public const EFFORT = 'low';

    /** Structured outputs: parameters with a union (anyOf, list of types) per request. */
    public const MAX_UNION_PARAMETERS = 16;

    /** Structured outputs: parameters not listed in `required` per request. */
    public const MAX_OPTIONAL_PARAMETERS = 24;

    /**
     * The schema sent to Anthropic: sendable(), with nullable strings sent as
     * plain strings when there are more unions than the API accepts (it
     * answers 400 otherwise). Still over the limits, or using a keyword the
     * API refuses (AiSchema::unsupported): AiUnavailable, nothing sent.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     *
     * @throws AiUnavailable
     */
    public static function schema(array $schema): array
    {
        $sent = AiSchema::sendable($schema);
        if (AiSchema::unionCount($sent) > self::MAX_UNION_PARAMETERS) {
            $sent = AiSchema::plainNullableStrings($sent);
        }
        if (AiSchema::unionCount($sent) > self::MAX_UNION_PARAMETERS || AiSchema::optionalCount($sent) > self::MAX_OPTIONAL_PARAMETERS
            || AiSchema::unsupported($sent) !== []) {
            throw AiUnavailable::schemaTooComplex();
        }

        return $sent;
    }

    public function model(ConnectorConfig $config): string
    {
        $model = $config->settings['model'] ?? null;

        return is_string($model) && trim($model) !== '' ? trim($model) : self::DEFAULT_MODEL;
    }

    public function structured(ConnectorConfig $config, string $system, string $user, array $schema): array
    {
        $key = $config->secret('api_key') ?? throw AiUnavailable::notConfigured();
        $sent = self::schema($schema);

        $response = $this->post(AiEndpoint::fromConfig($config), self::BASE_URL.'/v1/messages', [
            'x-api-key' => $key,
            'anthropic-version' => self::API_VERSION,
        ], [
            'model' => $this->model($config),
            'max_tokens' => self::MAX_OUTPUT_TOKENS,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
            'output_config' => ['effort' => self::EFFORT, 'format' => ['type' => 'json_schema', 'schema' => $sent]],
        ]);

        if (! $response->successful()) {
            throw $this->failure($response, $this->model($config));
        }
        if ($response->json('stop_reason') !== 'end_turn') {
            throw new AiInvalidResponse;
        }

        $text = '';
        foreach ((array) $response->json('content') as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return self::decodeObject($text);
    }
}
