<?php

namespace App\Modules\Core\Trash;

use Carbon\CarbonImmutable;

/** One item of a source, as the trash page shows it. */
final readonly class TrashRow
{
    public function __construct(
        public string $id,
        public string $title,
        public CarbonImmutable $deletedAt,
        public ?string $detail = null,
        public ?string $viewUrl = null,
    ) {}
}
