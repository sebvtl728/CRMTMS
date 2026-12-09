<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Security\SecurityHeaders;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The phone page of a scan (no account; the host gives the organisme): the
 * photo is read on the phone, only the lines of the zone come here, are read
 * by MrzReader and never kept. The same 404 for any unusable link.
 */
class PublicIdScanController extends Controller
{
    public const UNREADABLE = 'Lecture impossible : reprenez la photo, bande du bas bien nette et sans reflet.';

    public function show(Request $request, string $token, IdScans $scans): SymfonyResponse
    {
        if (! $scans->usable($token)) {
            return Inertia::render('public/id-scan', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }
        $response = Inertia::render('public/id-scan', [
            'state' => 'open',
            'organisme' => (string) (app(TenantContext::class)->current()->name ?? ''),
            'ocr_base' => asset('build/ocr'),
        ])->toResponse($request);
        // Tesseract runs as WebAssembly on the phone.
        $response->headers->set(SecurityHeaders::ALLOW_WASM, '1');

        return $response;
    }

    public function store(Request $request, string $token, IdScans $scans): JsonResponse
    {
        abort_unless($scans->usable($token), 404);
        $lines = $request->input('lines');
        if (! is_array($lines) || count($lines) > 20 || array_filter($lines, fn ($l) => ! is_string($l) || strlen($l) > 80) !== []) {
            throw new UserFacingHttpException(422, self::UNREADABLE);
        }
        $fields = MrzReader::read(array_values($lines), CarbonImmutable::now('Europe/Paris'));
        if ($fields === null) {
            throw new UserFacingHttpException(422, self::UNREADABLE);
        }
        abort_unless($scans->store($token, $fields), 404);

        return response()->json(['fields' => $fields]);
    }
}
