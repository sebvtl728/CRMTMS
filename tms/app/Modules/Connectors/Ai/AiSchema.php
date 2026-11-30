<?php

namespace App\Modules\Connectors\Ai;

/**
 * The JSON schemas of the AI requests.
 *
 *  - sendable(): the schema without the constraints providers do not all
 *    accept in a structured output (lengths, ranges, item counts, pattern):
 *    they are checked here instead, on the answer; nullable types sent as
 *    anyOf (see nullableAsAnyOf);
 *  - conform(): checks a decoded answer against the full schema (types,
 *    required properties, enum, lengths, ranges, item counts) and drops the
 *    properties the schema does not declare. Supported keywords: type
 *    (string or list), properties, required, additionalProperties, items,
 *    enum, minLength, maxLength, minimum, maximum, exclusiveMinimum,
 *    exclusiveMaximum, minItems, maxItems.
 */
final class AiSchema
{
    private const CHECKED_HERE = ['minLength', 'maxLength', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'minItems', 'maxItems', 'uniqueItems', 'pattern'];

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function sendable(array $schema): array
    {
        $out = [];
        foreach ($schema as $key => $value) {
            if (in_array($key, self::CHECKED_HERE, true)) {
                continue;
            }
            $out[$key] = match (true) {
                $key === 'properties' && is_array($value) => array_map(fn ($s) => is_array($s) ? self::sendable($s) : $s, $value),
                $key === 'items' && is_array($value) => self::sendable($value),
                in_array($key, ['anyOf', 'allOf', 'oneOf'], true) && is_array($value) => array_map(fn ($s) => is_array($s) ? self::sendable($s) : $s, $value),
                default => $value,
            };
        }

        return self::nullableAsAnyOf($out);
    }

    /**
     * `type: [X, "null"]` is not documented by every provider for structured
     * outputs: sent as `anyOf: [{type: X, ...other keywords}, {type: "null"}]`
     * (null removed from an enum of the non-null branch). The answer is still
     * checked against the original schema (conform()).
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function nullableAsAnyOf(array $schema): array
    {
        $types = $schema['type'] ?? null;
        if (! is_array($types) || ! in_array('null', $types, true)) {
            return $schema;
        }
        $others = array_values(array_filter($types, fn ($t) => $t !== 'null'));
        if ($others === []) {
            return $schema;
        }

        // One branch per type: a list of types is a union too, not accepted
        // by every provider inside anyOf.
        $branches = [];
        foreach ($others as $type) {
            $branch = ['type' => $type, ...array_diff_key($schema, ['type' => true])];
            if (isset($branch['enum']) && is_array($branch['enum'])) {
                $branch['enum'] = array_values(array_filter($branch['enum'], fn ($v) => $v !== null));
            }
            $branches[] = $branch;
        }

        return ['anyOf' => [...$branches, ['type' => 'null']]];
    }

    /**
     * Parameters using a union (anyOf, or a list of types) in a sendable
     * schema, nested ones included: Anthropic accepts 16 at most.
     *
     * @param  array<string, mixed>  $schema
     */
    public static function unionCount(array $schema): int
    {
        $count = isset($schema['anyOf']) || is_array($schema['type'] ?? null) ? 1 : 0;

        return $count + array_sum(array_map(self::unionCount(...), self::children($schema)));
    }

    /**
     * Properties not listed in `required`, nested ones included: Anthropic
     * accepts 24 at most.
     *
     * @param  array<string, mixed>  $schema
     */
    public static function optionalCount(array $schema): int
    {
        $count = 0;
        if (is_array($schema['properties'] ?? null)) {
            $count = count(array_diff(array_keys($schema['properties']), (array) ($schema['required'] ?? [])));
        }

        return $count + array_sum(array_map(self::optionalCount(...), self::children($schema)));
    }

    /**
     * A sendable schema whose nullable strings (anyOf string | null) become
     * plain strings, an empty string standing for « none »: fewer unions for
     * a provider that limits them. conform() reads an empty string back as
     * null where the full schema allows null.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function plainNullableStrings(array $schema): array
    {
        $anyOf = $schema['anyOf'] ?? null;
        if (is_array($anyOf) && count($anyOf) === 2 && ($anyOf[1] ?? null) === ['type' => 'null']
            && is_array($anyOf[0] ?? null) && ($anyOf[0]['type'] ?? null) === 'string' && ! isset($anyOf[0]['enum'])) {
            return [...$anyOf[0], 'description' => 'Chaîne vide si l\'information est absente.'];
        }
        foreach (['properties', 'anyOf', 'allOf', 'oneOf'] as $key) {
            if (is_array($schema[$key] ?? null)) {
                $schema[$key] = array_map(fn ($s) => is_array($s) ? self::plainNullableStrings($s) : $s, $schema[$key]);
            }
        }
        if (is_array($schema['items'] ?? null)) {
            $schema['items'] = self::plainNullableStrings($schema['items']);
        }

        return $schema;
    }

    /**
     * What a sendable schema uses that Anthropic structured outputs refuse
     * (400): a list of types, an object without `additionalProperties:
     * false`, oneOf / not, a keyword sendable() should have removed.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function unsupported(array $schema, string $path = '$'): array
    {
        $problems = [];
        if (is_array($schema['type'] ?? null)) {
            $problems[] = $path.' : liste de types';
        }
        if (($schema['type'] ?? null) === 'object' && ($schema['additionalProperties'] ?? null) !== false) {
            $problems[] = $path.' : additionalProperties doit valoir false';
        }
        foreach (['oneOf', 'not', ...self::CHECKED_HERE] as $key) {
            if (array_key_exists($key, $schema)) {
                $problems[] = $path.' : '.$key;
            }
        }
        foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $child) {
            $problems = [...$problems, ...(is_array($child) ? self::unsupported($child, $path.'.'.$name) : [])];
        }
        foreach (['anyOf', 'allOf'] as $key) {
            foreach (is_array($schema[$key] ?? null) ? $schema[$key] : [] as $i => $child) {
                $problems = [...$problems, ...(is_array($child) ? self::unsupported($child, $path.'.'.$key.'['.$i.']') : [])];
            }
        }
        if (is_array($schema['items'] ?? null)) {
            $problems = [...$problems, ...self::unsupported($schema['items'], $path.'[]')];
        }

        return $problems;
    }

    /**
     * The sub-schemas of a schema node.
     *
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    private static function children(array $schema): array
    {
        $children = [];
        foreach (['properties', 'anyOf', 'allOf', 'oneOf'] as $key) {
            foreach (is_array($schema[$key] ?? null) ? $schema[$key] : [] as $child) {
                if (is_array($child)) {
                    $children[] = $child;
                }
            }
        }
        if (is_array($schema['items'] ?? null)) {
            $children[] = $schema['items'];
        }

        return $children;
    }

    /**
     * @param  array<string, mixed>  $schema
     *
     * @throws AiInvalidResponse
     */
    public static function conform(mixed $value, array $schema): mixed
    {
        $types = (array) ($schema['type'] ?? []);
        // An empty text where null is allowed means « none » (see plainNullableStrings).
        if ($value === '' && in_array('null', $types, true) && in_array('string', $types, true)) {
            return null;
        }
        // 7.0 is an integer for JSON Schema: some models write integers that way.
        if (is_float($value) && in_array('integer', $types, true) && ! in_array('number', $types, true)
            && is_finite($value) && floor($value) === $value && abs($value) < 2 ** 53) {
            $value = (int) $value;
        }
        if ($types !== [] && ! self::anyType($value, $types)) {
            throw new AiInvalidResponse;
        }
        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            throw new AiInvalidResponse;
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if ((isset($schema['minLength']) && $length < $schema['minLength']) || (isset($schema['maxLength']) && $length > $schema['maxLength'])) {
                throw new AiInvalidResponse;
            }
        } elseif (is_int($value) || is_float($value)) {
            if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])
                || (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) || (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum'])) {
                throw new AiInvalidResponse;
            }
        } elseif (is_array($value) && array_is_list($value) && in_array('array', $types, true)) {
            $count = count($value);
            if ((isset($schema['minItems']) && $count < $schema['minItems']) || (isset($schema['maxItems']) && $count > $schema['maxItems'])) {
                throw new AiInvalidResponse;
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                $value = array_map(fn (mixed $item) => self::conform($item, $schema['items']), $value);
            }
        } elseif (is_array($value)) {
            $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            foreach ((array) ($schema['required'] ?? []) as $required) {
                if (! array_key_exists($required, $value)) {
                    throw new AiInvalidResponse;
                }
            }
            $kept = [];
            foreach ($value as $key => $item) {
                if (isset($properties[$key]) && is_array($properties[$key])) {
                    $kept[$key] = self::conform($item, $properties[$key]);
                } elseif (($schema['additionalProperties'] ?? true) !== false && $properties === []) {
                    $kept[$key] = $item;
                }
            }
            $value = $kept;
        }

        return $value;
    }

    /**
     * @param  list<mixed>  $types
     */
    private static function anyType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }
}
