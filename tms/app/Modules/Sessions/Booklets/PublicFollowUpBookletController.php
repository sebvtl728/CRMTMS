<?php

namespace App\Modules\Sessions\Booklets;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page of a follow-up booklet link (placement: the trainee, then
 * the tutor; no account, the host gives the organisme): the same 404 page
 * for any invalid link.
 */
final class PublicFollowUpBookletController extends Controller
{
    public function __construct(private readonly PlacementAnswering $answering) {}

    public function show(Request $request, string $token): Response
    {
        $link = FollowUpLinks::find($token);
        if ($link === null) {
            return Inertia::render('public/follow-up-booklet', ['state' => 'invalid'])->toResponse($request)->setStatusCode(404);
        }

        $response = Inertia::render('public/follow-up-booklet', [
            ...$this->answering->view($link),
            'save_url' => route('follow-up-booklet.public.save', $token, false),
            'code_url' => route('follow-up-booklet.public.code', $token, false),
            'sign_url' => route('follow-up-booklet.public.sign', $token, false),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function save(Request $request, string $token): JsonResponse
    {
        $this->answering->save(FollowUpLinks::find($token) ?? abort(404), $request->only(['missions', 'appreciation', 'marks']));

        return response()->json(['saved' => true])->header('Cache-Control', 'no-store, private');
    }

    public function code(string $token): JsonResponse
    {
        $this->answering->sendCode(FollowUpLinks::find($token) ?? abort(404));

        return response()->json(['sent' => true])->header('Cache-Control', 'no-store, private');
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $link = FollowUpLinks::find($token) ?? abort(404);
        $this->answering->sign($link, (string) $request->input('code', ''), (string) $request->input('drawing', ''), (string) $request->ip(), (string) $request->userAgent());

        return response()->json(['signed' => true], 201)->header('Cache-Control', 'no-store, private');
    }
}
