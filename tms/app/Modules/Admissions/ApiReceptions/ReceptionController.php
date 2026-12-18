<?php

namespace App\Modules\Admissions\ApiReceptions;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\Candidatures\CandidatureController;
use App\Modules\Api\Public\ApiKeyFacts;
use App\Modules\Catalogue\Trainings;
use App\Modules\Sessions\Public\SessionLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admissions › « Reçues par l'API »: the pending receptions the user may
 * review (DAS of their training), their check and validation. 404 outside
 * the scope.
 */
class ReceptionController extends Controller
{
    public const LIMIT = 200;

    public function index(Request $request): Response
    {
        $user = CandidatureController::user($request);
        $receptions = ReceptionReview::visible(ApiReception::query(), $user)->where('status', ApiReception::PENDING)
            ->orderBy('received_at')->orderBy('id')->limit(self::LIMIT)->get();
        $total = ReceptionReview::visible(ApiReception::query(), $user)->where('status', ApiReception::PENDING)->count();
        $keys = ApiKeyFacts::of($receptions->pluck('api_key_id')->unique()->values()->all());
        $trainings = app(Trainings::class)->findMany($receptions->pluck('training_id')->filter()->unique()->values()->all());
        $sessions = SessionLookup::many($receptions->pluck('training_session_id')->filter()->unique()->values()->all());

        return Inertia::render('admissions/api-receptions/index', [
            'total' => $total,
            'receptions' => $receptions->map(fn (ApiReception $r): array => [
                'id' => $r->id,
                'kind' => $r->kind,
                'batch_id' => $r->batch_id,
                'batch_ref' => $r->batch_ref,
                'reference' => $r->external_ref,
                'received_at' => $r->received_at->toIso8601String(),
                'key' => $keys[$r->api_key_id]['name'] ?? '—',
                'training' => $r->training_id === null ? null : ($trainings[$r->training_id]->title ?? 'Formation supprimée'),
                'session' => $r->training_session_id === null ? null : ($sessions[$r->training_session_id]['label'] ?? null),
                'name' => trim(($r->data['first_name'] ?? '').' '.($r->data['last_name'] ?? '')),
            ])->values()->all(),
        ]);
    }

    public function preview(Request $request, string $reception, ReceptionReview $review): JsonResponse
    {
        $user = CandidatureController::user($request);
        $personId = $request->query('person_id');

        return response()->json($review->preview(self::reception($reception, $request), is_string($personId) && Str::isUuid($personId) ? $personId : null, $user));
    }

    public function approve(Request $request, string $reception, ReceptionReview $review): RedirectResponse
    {
        $personId = $request->input('person_id');
        $replace = $request->input('replace', []);
        $done = $review->validate(self::reception($reception, $request), [
            'person_id' => is_string($personId) && $personId !== '' ? $personId : null,
            'replace' => is_array($replace) ? array_values(array_filter($replace, 'is_string')) : [],
        ], CandidatureController::user($request));
        $notes = array_unique($done['notes']);

        return back()->with('status', $notes === [] ? 'Candidature validée.' : 'Candidature validée. '.implode(' ', $notes));
    }

    public function discard(Request $request, string $reception, ReceptionReview $review): RedirectResponse
    {
        $reason = $request->input('reason');
        $review->discard(self::reception($reception, $request), is_string($reason) ? $reason : null, CandidatureController::user($request));

        return back()->with('status', 'Réception écartée.');
    }

    public function validateAll(Request $request, ReceptionReview $review): RedirectResponse
    {
        $batch = $request->input('batch_id');
        $count = $review->validateAllWithoutSimilar(is_string($batch) && Str::isUuid($batch) ? $batch : null, CandidatureController::user($request));

        return back()->with('status', $count === 0 ? 'Aucune réception à valider sans vérification.' : "{$count} réception(s) validée(s).");
    }

    private static function reception(string $id, Request $request): ApiReception
    {
        abort_unless(Str::isUuid($id), 404);

        return ReceptionReview::visible(ApiReception::query(), CandidatureController::user($request))->findOrFail($id);
    }
}
