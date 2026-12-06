<?php

namespace App\Modules\Core\Trash;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the trash page asks one source: rows after the cursor, deleted since
 * the retention limit (and since $from), matching $search, at most $limit.
 */
final readonly class TrashQuery
{
    public function __construct(
        public string $key,
        public ?CarbonImmutable $before,
        public ?string $beforeKey,
        public ?string $beforeId,
        public CarbonImmutable $notBefore,
        public ?CarbonImmutable $from,
        public ?string $search,
        public int $limit,
    ) {}

    /**
     * Trashed rows of $query in the list's order, after the cursor.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query  a model using SoftDeletes
     * @return Builder<TModel>
     */
    public function apply(Builder $query, string $column = 'deleted_at'): Builder
    {
        $table = $query->getModel()->getTable();
        $col = $table.'.'.$column;
        $id = $table.'.'.$query->getModel()->getKeyName();

        // @phpstan-ignore method.notFound (SoftDeletes macro)
        $query->onlyTrashed()->where($col, '>=', $this->notBefore);
        if ($this->from !== null) {
            $query->where($col, '>=', $this->from);
        }
        if ($this->before !== null) {
            // A string keeps the microseconds (a bound Carbon is cut to the second): columns stored in µs page right.
            $at = $this->before->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s.uP');
            if ($this->key < (string) $this->beforeKey) {
                $query->where($col, '<=', $at);
            } elseif ($this->key === $this->beforeKey) {
                $query->where(fn (Builder $q) => $q->where($col, '<', $at)
                    ->orWhere(fn (Builder $q) => $q->where($col, '=', $at)->where($id, '<', $this->beforeId)));
            } else {
                $query->where($col, '<', $at);
            }
        }

        return $query->orderByDesc($col)->orderByDesc($id)->limit($this->limit);
    }
}
