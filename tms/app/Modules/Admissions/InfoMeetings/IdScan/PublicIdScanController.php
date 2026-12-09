<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The phone page of a scan (no account; the host gives the organisme): the
 * photo comes here, is read in memory by ZoneOcr and never kept (its upload
 * is deleted at once); only the identity read waits for the screen. The same
 * 404 for any unusable link.
 */
class PublicIdScanController extends Controller
{
    public const UNREADABLE = 'Lecture impossible : reprenez la photo, bande du bas bien nette et sans reflet.';

    public const NOT_A_PHOTO = 'La photo n’a pas pu être lue : reprenez-la.';

    public const MAX_KILOBYTES = 10240;

    public function show(Request $request, string $token, IdScans $scans): SymfonyResponse
    {
        if (! $scans->usable($token)) {
            return Inertia::render('public/id-scan', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }

        return Inertia::render('public/id-scan', [
            'state' => 'open',
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
        ])->toResponse($request);
    }

    public function store(Request $request, string $token, IdScans $scans, ZoneOcr $ocr): JsonResponse
    {
        abort_unless($scans->usable($token), 404);
        $photo = $request->file('photo');
        if (! $photo instanceof UploadedFile || ! $photo->isValid() || $photo->getSize() > self::MAX_KILOBYTES * 1024) {
            throw new UserFacingHttpException(422, self::NOT_A_PHOTO);
        }
        $path = (string) $photo->getRealPath();
        try {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $bytes = in_array($mime, ['image/jpeg', 'image/png'], true) ? (string) file_get_contents($path) : '';
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if ($bytes === '') {
            throw new UserFacingHttpException(422, self::NOT_A_PHOTO);
        }
        $read = $ocr->read($bytes, CarbonImmutable::now('Europe/Paris'));
        if ($read['fields'] === null) {
            return response()->json(['message' => self::UNREADABLE, 'errors' => ['detail' => [implode(' / ', ZoneOcr::describe($read['seen']))]]], 422);
        }
        abort_unless($scans->store($token, $read['fields']), 404);

        return response()->json(['fields' => $read['fields']]);
    }
}
