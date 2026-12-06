<?php

namespace App\Modules\Core\Trash;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Corbeille (permission trash.manage, no scope): the merged
 * list of every module's trash and the restore button, which goes through
 * the module's own restore door (refusals come back as its French message).
 */
class TrashController extends Controller
{
    /** « depuis » filter => days (all = the whole retention). */
    private const SINCE = ['7' => 7, '30' => 30, '90' => 90, 'all' => null];

    public function index(Request $request, TrashList $list): Response
    {
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'max:64'],
            'depuis' => ['nullable', 'in:'.implode(',', array_keys(self::SINCE))],
            'q' => ['nullable', 'string', 'max:100'],
            'curseur' => ['nullable', 'string', 'max:512'],
        ]);
        $type = isset($filters['type'], TrashSources::all()[$filters['type']]) ? $filters['type'] : null;
        $since = $filters['depuis'] ?? 'all';
        $days = self::SINCE[$since];
        $from = $days === null ? null : CarbonImmutable::now()->subDays($days)->startOfDay();

        $page = $list->page($type, $from, $filters['q'] ?? null, $filters['curseur'] ?? null);

        return Inertia::render('admin/trash/index', [
            ...$page,
            'types' => array_values(array_map(fn (TrashSource $s) => ['key' => $s->key, 'label' => $s->label], TrashSources::all())),
            'filters' => ['type' => $type ?? '', 'depuis' => $since, 'q' => $filters['q'] ?? ''],
            'append' => isset($filters['curseur']),
        ]);
    }

    public function restore(Request $request, string $key, string $id, AuditRecorder $audit): RedirectResponse
    {
        $source = TrashSources::get($key);
        /** @var User $user */
        $user = $request->user();

        $url = DB::transaction(function () use ($source, $id, $user, $audit): ?string {
            $url = ($source->restore)($id, $user);
            $audit->record('trash.restored', null, [], ['type' => $source->key, 'id' => $id]);

            return $url;
        });

        return back()->with('status', 'Restauré.')->with('restored_url', $url);
    }
}
