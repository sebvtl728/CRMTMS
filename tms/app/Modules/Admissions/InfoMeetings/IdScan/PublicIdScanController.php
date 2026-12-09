<?php

namespace App\Modules\Admissions\InfoMeetings\IdScan;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Connectors\Ai\AiInvalidResponse;
use App\Modules\Connectors\Ai\AiUnavailable;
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
 * is deleted at once). With an AI connector, the TEXT read (never the photo)
 * goes to DocumentIdentity for the contact details of any document; the
 * identity zone, checked by its digits, wins on the name and birth date.
 * Only the fields found wait for the screen. The same 404 for any unusable
 * link; at most IdScans::MAX_PHOTOS photos a link.
 */
class PublicIdScanController extends Controller
{
    public const UNREADABLE = 'Lecture impossible : reprenez la photo, document à plat, net et sans reflet.';

    public const TOO_MANY = 'Trop de photos pour ce QR code : affichez-en un nouveau sur l’ordinateur.';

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

    public function store(Request $request, string $token, IdScans $scans, ZoneOcr $ocr, DocumentIdentity $document): JsonResponse
    {
        abort_unless($scans->usable($token), 404);
        if (! $scans->attempt($token)) {
            throw new UserFacingHttpException(429, self::TOO_MANY);
        }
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
        $today = CarbonImmutable::now('Europe/Paris');
        $withAi = $document->configured();
        $read = $ocr->read($bytes, $today, withText: $withAi);
        $zone = array_filter($read['fields'] ?? [], fn ($v) => $v !== null);
        $found = [];
        $ai = 'IA : rien trouvé';
        if ($withAi && $read['text'] !== '') {
            try {
                $found = $document->read($read['text'], $today);
            } catch (AiUnavailable $e) {
                if ($zone === []) {
                    throw new UserFacingHttpException(422, $e->getMessage());
                }
            } catch (AiInvalidResponse) {
                $ai = 'IA : réponse invalide';
            }
        }
        /** @var array<string, string> $fields */
        $fields = [...$found, ...$zone];
        if ($fields === []) {
            $detail = implode(' / ', ZoneOcr::describe($read['seen']));
            if ($withAi) {
                // For the support: sizes only, never the text read.
                $lines = array_filter(explode("\n", $read['text']), fn (string $l) => $l !== '' && preg_match('/^Lecture \d :$/', $l) !== 1);
                $detail = implode(' · ', array_filter([$detail === '' ? '' : 'bande : '.$detail, sprintf('texte : %d lignes, %d caractères', count($lines), mb_strlen(implode('', $lines))), $ai]));
            }

            return response()->json(['message' => self::UNREADABLE, 'errors' => ['detail' => [$detail]]], 422);
        }
        abort_unless($scans->store($token, $fields), 404);

        return response()->json(['fields' => $fields]);
    }
}
