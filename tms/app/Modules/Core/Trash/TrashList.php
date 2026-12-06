<?php

namespace App\Modules\Core\Trash;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The administrator's trash (spec 2026-12-06 § 5, § 6.1): every source's
 * trashed rows merged newest first, the deleter read from audit_logs in one
 * query per page, a failing source named without breaking the page.
 */
final class TrashList
{
    public const AUTOMATIC = 'Traitement automatique';

    public const UNKNOWN = 'Inconnu';

    /**
     * @return array{rows: list<array{key: string, type: string, id: string, title: string, detail: string|null, deleted_at: string, expires_on: string, deleted_by: string, view_url: string|null}>, next: string|null, unavailable: list<string>}
     */
    public function page(?string $type, ?CarbonImmutable $from, ?string $search, ?string $cursor, int $limit = 50): array
    {
        $position = TrashCursor::decode($cursor);
        $notBefore = TrashRetention::notBefore(CarbonImmutable::now());
        $search = $search === null || trim($search) === '' ? null : trim($search);

        $sources = $type === null ? TrashSources::all() : [$type => TrashSources::get($type)];
        $found = [];
        $unavailable = [];
        foreach ($sources as $key => $source) {
            $query = new TrashQuery($key, $position['at'] ?? null, $position['key'] ?? null, $position['id'] ?? null, $notBefore, $from, $search, $limit + 1);
            try {
                foreach (($source->list)($query) as $row) {
                    $found[] = [$source, $row];
                }
            } catch (Throwable $e) {
                Log::warning('Trash source failed.', ['source' => $key, 'error' => $e::class]);
                $unavailable[] = $source->label;
            }
        }

        usort($found, fn (array $a, array $b) => [$b[1]->deletedAt->getTimestamp(), (int) $b[1]->deletedAt->format('u'), $b[0]->key, $b[1]->id]
            <=> [$a[1]->deletedAt->getTimestamp(), (int) $a[1]->deletedAt->format('u'), $a[0]->key, $a[1]->id]);
        $more = count($found) > $limit;
        $found = array_slice($found, 0, $limit);
        $authors = $this->authors($found);

        $rows = array_map(fn (array $pair) => [
            'key' => $pair[0]->key,
            'type' => $pair[0]->label,
            'id' => $pair[1]->id,
            'title' => $pair[1]->title,
            'detail' => $pair[1]->detail,
            'deleted_at' => $pair[1]->deletedAt->setTimezone(config('app.timezone'))->toIso8601String(),
            'expires_on' => TrashRetention::expiresOn($pair[1]->deletedAt)->toDateString(),
            'deleted_by' => $authors[$pair[0]->morphAlias.'|'.$pair[1]->id] ?? self::UNKNOWN,
            'view_url' => $pair[1]->viewUrl,
        ], $found);

        $last = end($found);
        $next = $more && $last !== false ? TrashCursor::encode($last[1]->deletedAt, $last[0]->key, $last[1]->id) : null;

        return ['rows' => $rows, 'next' => $next, 'unavailable' => $unavailable];
    }

    /**
     * Name of the latest deleter of each row, one query (« Traitement automatique » without a user).
     *
     * @param  list<array{0: TrashSource, 1: TrashRow}>  $found
     * @return array<string, string>
     */
    private function authors(array $found): array
    {
        if ($found === []) {
            return [];
        }
        $pairs = [];
        $bindings = [];
        foreach ($found as [$source, $row]) {
            $pairs[] = '(?, ?)';
            array_push($bindings, $source->morphAlias, $row->id);
        }
        $rows = DB::select('select distinct on (a.auditable_type, a.auditable_id) a.auditable_type, a.auditable_id, u.name
            from audit_logs a left join users u on u.id = a.user_id
            where a.event = \'deleted\' and (a.auditable_type, a.auditable_id) in ('.implode(', ', $pairs).')
            order by a.auditable_type, a.auditable_id, a.created_at desc', $bindings);

        $authors = [];
        foreach ($rows as $r) {
            $authors[$r->auditable_type.'|'.$r->auditable_id] = $r->name ?? self::AUTOMATIC;
        }

        return $authors;
    }
}
