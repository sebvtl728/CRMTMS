<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\AccessScope;

/**
 * A section of the user guide. $file is relative to resource_path('guide');
 * $scopes applies to the scope of $requires[0] (null = any scope);
 * $trainerOnly: true = only for a trainer-only reader (GuideReader::trainerOnly),
 * false = hidden from him (screens out of his menu), null = everyone.
 */
final readonly class GuideSection
{
    /**
     * @param  list<string>  $requires  every permission needed to see the section
     * @param  list<AccessScope>|null  $scopes
     */
    public function __construct(
        public string $key,
        public string $chapter,
        public string $title,
        public int $order,
        public string $file,
        public array $requires = [],
        public ?array $scopes = null,
        public ?bool $trainerOnly = null,
    ) {}
}
