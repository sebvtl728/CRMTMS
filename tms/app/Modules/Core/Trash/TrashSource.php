<?php

namespace App\Modules\Core\Trash;

use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Closure;

/**
 * One type of item of the administrator's trash, declared by its module
 * (TrashSources::register in the module's boot): how to list what is in the
 * trash, how to restore one item (the module's single restore door) and,
 * for leaf types only, how to delete for good what left the trash.
 */
final readonly class TrashSource
{
    /**
     * @param  string  $morphAlias  auditable_type of the model: the deleter is read from audit_logs
     * @param  Closure(TrashQuery): list<TrashRow>  $list
     * @param  Closure(string, User): ?string  $restore  URL of the restored item (or null); refuses with UserFacingHttpException
     * @param  (Closure(CarbonImmutable): int)|null  $purge  deletes for good the rows trashed before the limit; never a parent type
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $morphAlias,
        public Closure $list,
        public Closure $restore,
        public ?Closure $purge = null,
    ) {}
}
