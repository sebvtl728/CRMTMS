<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The public page of a signer of the opening (no account); the same 404 page for any invalid link. */
final class PublicOpeningController extends Controller
{
    public function __construct(private readonly OpeningAnswering $answering) {}

    public function show(Request $request, string $token): Response
    {
        $row = $this->answering->find($token);
        if ($row === null) {
            return Inertia::render('public/booklet-opening', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }
        $url = fn (string $name, string ...$more) => route('booklet-opening.public.'.$name, [$token, ...$more], false);
        $response = Inertia::render('public/booklet-opening', [
            ...$this->answering->view($row, fn (string $id) => $url('document', $id)),
            'code_url' => $url('code'), 'sign_url' => $url('sign'), 'note_url' => $url('note'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function document(string $token, string $openingPart): HttpResponse
    {
        $found = $this->answering->document($this->row($token), $openingPart) ?? abort(404);

        return BookletOpeningController::pdf($found['bytes'], 'document.pdf');
    }

    public function note(Request $request, string $token): JsonResponse
    {
        $this->answering->report($this->row($token), $request->input('note'));

        return self::json(['reported' => true]);
    }

    public function code(string $token): JsonResponse
    {
        $this->answering->sendCode($this->row($token));

        return self::json(['sent' => true]);
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $this->answering->sign($this->row($token), $request->only(['approved', 'hash', 'title', 'code', 'drawing']), (string) $request->ip(), (string) $request->userAgent());

        return self::json(['signed' => true], 201);
    }

    private function row(string $token): Commitment
    {
        return $this->answering->find($token) ?? abort(404);
    }

    /** @param array<string, bool> $data */
    private static function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store, private');
    }
}
