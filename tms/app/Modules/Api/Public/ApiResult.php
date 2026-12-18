<?php

namespace App\Modules\Api\Public;

/** What a function handler answers: the JSON body and the number of items (call log). */
final readonly class ApiResult
{
    /** @param  array<string, mixed>|list<mixed>  $body */
    private function __construct(public array $body, public int $items, public int $status) {}

    /** @param  array<string, mixed>|list<mixed>  $body */
    public static function ok(array $body, int $items = 0, int $status = 200): self
    {
        return new self($body, $items, $status);
    }
}
