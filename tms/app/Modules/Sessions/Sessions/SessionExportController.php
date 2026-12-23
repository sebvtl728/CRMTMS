<?php

namespace App\Modules\Sessions\Sessions;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Exports\CsvExporter;
use App\Modules\Core\Exports\XlsxExporter;
use App\Modules\Core\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export of the « Sessions » list: the list query (filters and view
 * scope of sessions.sessions.view), journaled; a JSON pre-flight first.
 */
final class SessionExportController extends Controller
{
    public function export(Request $request, XlsxExporter $counter, CsvExporter $exporter, AuditRecorder $audit): StreamedResponse
    {
        $user = $this->user($request);
        $resource = new SessionExport;
        $filters = SessionListQuery::filters($request->query());
        $columns = $resource->defaults();

        /** @var Builder<Model> $query */
        $query = SessionListQuery::build($filters, $user, TrainingSession::today());

        $audit->export('sessions.sessions', [
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== '' && $v !== false),
            'columns' => $columns,
            'rows' => $counter->count($query),
        ]);

        return $exporter->export($query, $resource, $user, $columns, $resource->fileName().'-'.now()->format('Ymd-Hi').'.csv');
    }

    /**
     * Is the export allowed, and why not (too many rows). Writes nothing,
     * journals nothing.
     */
    public function check(Request $request, XlsxExporter $counter): JsonResponse
    {
        /** @var Builder<Model> $query */
        $query = SessionListQuery::build(SessionListQuery::filters($request->query()), $this->user($request), TrainingSession::today());
        $size = $counter->size($query);
        $allowed = $size['rows'] <= $size['max'];

        return response()->json([
            'rows' => $size['rows'],
            'max' => $size['max'],
            'allowed' => $allowed,
            'message' => $allowed ? null : XlsxExporter::tooManyRows($size['rows'], $size['max']),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
