<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Users\User;

final class UserGuideReader implements GuideReader
{
    public function __construct(private readonly User $user) {}

    public function holds(string $permission): bool
    {
        return $this->user->can($permission);
    }

    public function scope(string $permission): ?AccessScope
    {
        return Permissions::isScoped($permission) ? Scopes::of($this->user, $permission) : null;
    }

    public function roleLabel(): ?string
    {
        return $this->user->role()?->label();
    }

    public function trainerOnly(): bool
    {
        return Scopes::trainerOnly($this->user);
    }
}
