<?php

namespace App\Modules\Sessions\Archive;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** « Archive de la session », on its « Synthèse »: the check, the request, the download. */
class SessionArchiveController extends Controller
{
    public function __construct(private readonly SessionArchives $archives) {}

    public function show(Request $request, TrainingSession $trainingSession): JsonResponse
    {
        return response()->json($this->archives->panel($trainingSession, $this->allowed($request, $trainingSession)));
    }

    public function store(Request $request, TrainingSession $trainingSession): JsonResponse
    {
        $user = $this->allowed($request, $trainingSession);
        $this->archives->request($trainingSession, $user, $request->boolean('with_proofs'));

        return response()->json($this->archives->panel($trainingSession, $user), 202);
    }

    public function download(Request $request, TrainingSession $trainingSession, string $archive): StreamedResponse
    {
        $user = $this->allowed($request, $trainingSession);
        $path = $this->archives->download($trainingSession, SessionArchive::query()->findOrFail($archive), $user);

        return Storage::disk(TenantStorage::DISK)->download($path, 'archive-'.$trainingSession->number.'.zip', [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function allowed(Request $request, TrainingSession $session): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(SessionsVisibility::allows($user, Permissions::ARCHIVE_EXPORT, $session), 404);

        return $user;
    }
}
