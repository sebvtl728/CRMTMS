<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Permissions;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use Illuminate\Support\Facades\DB;

/** The guide as a role sees it (preview by an administrator). */
final class RoleGuideReader implements GuideReader
{
    /** @var array<string, true> */
    private array $held;

    /** @var array<string, string> */
    private array $scopes;

    public function __construct(private readonly RoleModel $role)
    {
        $this->held = array_fill_keys($role->permissions()->pluck('name')->all(), true);
        $this->scopes = DB::table(Scopes::TABLE)->where('role_id', $role->getKey())->pluck('scope', 'permission')->all();
    }

    public function holds(string $permission): bool
    {
        return isset($this->held[$permission]);
    }

    public function scope(string $permission): ?AccessScope
    {
        if (! $this->holds($permission) || ! Permissions::isScoped($permission)) {
            return null;
        }

        $scope = AccessScope::tryFrom($this->scopes[$permission] ?? '') ?? AccessScope::All;

        // As Scopes::of: a scope never offered for this right reads as « Ses fiches ».
        return Permissions::allowsScope($permission, $scope) ? $scope : AccessScope::Own;
    }

    public function trainerOnly(): bool
    {
        return Scopes::trainerOnlyBy(
            fn (string $permission): bool => $this->holds($permission),
            fn (string $permission): ?AccessScope => Permissions::isScoped($permission) ? $this->scope($permission) : AccessScope::All,
        );
    }

    public function roleLabel(): string
    {
        return $this->role->label();
    }
}
