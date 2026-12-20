<?php

namespace App\Modules\Sessions\Booklets;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page of a follow-up booklet link (no account, the host gives
 * the organisme), served by livret-suivi/{token} and livret/{token} (the
 * address of the apprenticeship booklet, kept for the links sent before
 * the switch): any valid link opens by both, the page's part says what it
 * shows (placement: PlacementAnswering; company: CompanyAnswering). The
 * same 404 page for any invalid link.
 */
final class PublicFollowUpBookletController extends Controller
{
    public function __construct(
        private readonly PlacementAnswering $placement,
        private readonly CompanyAnswering $company,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $link = FollowUpLinks::find($token);
        if ($link === null) {
            $part = $request->is(FollowUpLinks::COMPANY_PATH.'/*') ? FollowUpPage::COMPANY : FollowUpPage::PLACEMENT;

            return Inertia::render('public/follow-up-booklet', ['state' => 'invalid', 'part' => $part])->toResponse($request)->setStatusCode(404);
        }
        $part = self::part($link);
        $routes = FollowUpLinks::routePrefix($part);

        $response = Inertia::render('public/follow-up-booklet', [
            'part' => $part,
            ...($part === FollowUpPage::COMPANY ? $this->company->view($link) : $this->placement->view($link)),
            'save_url' => route($routes.'save', $token, false),
            'code_url' => route($routes.'code', $token, false),
            'sign_url' => route($routes.'sign', $token, false),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function save(Request $request, string $token): JsonResponse
    {
        $link = FollowUpLinks::find($token) ?? abort(404);
        if (self::part($link) === FollowUpPage::COMPANY) {
            $this->company->save($link, $request->only(['entries', 'observations', 'marks']));
        } else {
            $this->placement->save($link, $request->only(['missions', 'appreciation', 'marks']));
        }

        return response()->json(['saved' => true])->header('Cache-Control', 'no-store, private');
    }

    public function code(string $token): JsonResponse
    {
        $link = FollowUpLinks::find($token) ?? abort(404);
        self::part($link) === FollowUpPage::COMPANY ? $this->company->sendCode($link) : $this->placement->sendCode($link);

        return response()->json(['sent' => true])->header('Cache-Control', 'no-store, private');
    }

    public function sign(Request $request, string $token): JsonResponse
    {
        $link = FollowUpLinks::find($token) ?? abort(404);
        $args = [$link, (string) $request->input('code', ''), (string) $request->input('drawing', ''), (string) $request->ip(), (string) $request->userAgent()];
        // The séances of the centre page as they were displayed (409 when they changed since).
        $read = $request->input('fingerprint');
        self::part($link) === FollowUpPage::COMPANY ? $this->company->sign(...[...$args, is_string($read) ? $read : null]) : $this->placement->sign(...$args);

        return response()->json(['signed' => true], 201)->header('Cache-Control', 'no-store, private');
    }

    private static function part(FollowUpLink $link): string
    {
        return (string) FollowUpPage::query()->whereKey($link->follow_up_page_id)->value('part');
    }
}
