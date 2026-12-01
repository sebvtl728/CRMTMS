<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\AccessScope;

/** What the guide needs to know about a reader: rights, scopes, role label. */
interface GuideReader
{
    public function holds(string $permission): bool;

    /** Null when the right is not held or has no scope. */
    public function scope(string $permission): ?AccessScope;

    public function roleLabel(): ?string;

    /** Rights on « Ses séances » only (Scopes::trainerOnly): the trainer's own menu. */
    public function trainerOnly(): bool;
}
