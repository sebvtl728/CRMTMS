<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\BookletAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The « Ouverture » tab of a booklet, on the centre's side; out of the user's reach: 404. */
final class BookletOpeningController extends Controller
{
    public function __construct(private readonly BookletOpening $opening) {}

    /** To one signer (input signer), or to everyone who has not signed. */
    public function send(Request $request, string $dossierId, string $personId): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $signer = $request->input('signer');
        $out = $this->opening->send($dossierId, $personId, is_string($signer) && $signer !== '' ? $signer : null, $user);
        $message = 'Envoyé à '.implode(', ', $out['sent']).'.';

        return back()->with('success', $out['missing'] === [] ? $message : $message.' Pas encore envoyé, faute d\'adresse : '.mb_strtolower(implode(', ', $out['missing'])).'.');
    }

    public function refresh(Request $request, string $dossierId, string $personId): RedirectResponse
    {
        $this->opening->refresh($dossierId, $personId, $this->allowed($request, $dossierId, $personId));

        return back()->with('success', 'Le livret reprend le modèle actuel.');
    }

    public function sign(Request $request, string $dossierId, string $personId, string $signer): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->opening->signOnSite($dossierId, $personId, $signer, $request->only(['approved', 'hash', 'title', 'drawing']), $user);

        return back()->with('success', 'Signature enregistrée.');
    }

    public function paper(Request $request, string $dossierId, string $personId, string $signer): RedirectResponse
    {
        $this->opening->paper($dossierId, $personId, $signer, $this->allowed($request, $dossierId, $personId));

        return back()->with('success', 'Signature sur papier enregistrée.');
    }

    public function noteDone(Request $request, string $dossierId, string $personId, string $openingNote): RedirectResponse
    {
        $this->allowed($request, $dossierId, $personId);
        $this->opening->noteDone($dossierId, $personId, $openingNote);

        return back()->with('success', 'Erreur signalée : traitée.');
    }

    public function visa(Request $request, string $dossierId, string $personId): RedirectResponse
    {
        $copies = $this->opening->visa($dossierId, $personId, $this->allowed($request, $dossierId, $personId));

        return back()->with('success', $copies ? 'Ouverture visée : chaque signataire reçoit sa copie par e-mail.'
            : 'Ouverture visée. Le PDF est trop lourd pour un e-mail : téléchargez-le et remettez-le aux signataires.');
    }

    public function document(Request $request, string $dossierId, string $personId, string $openingPart): Response
    {
        $this->allowed($request, $dossierId, $personId);

        return self::pdf($this->opening->document($dossierId, $personId, $openingPart) ?? abort(404), 'document.pdf');
    }

    public function archive(Request $request, string $dossierId, string $personId, string $archive): Response
    {
        $this->allowed($request, $dossierId, $personId);
        $booklet = BookletOpening::bookletOf($dossierId, $personId);
        abort_if($booklet === null || ! in_array($archive, array_column($booklet->archives, 'id'), true), 404);

        return self::pdf(SendOpeningCopy::archive($booklet, $archive)
            ?? throw new UserFacingHttpException(409, 'Le PDF archivé est introuvable ou a été modifié : il n\'est plus servi.'), 'livret-ouverture.pdf');
    }

    public static function pdf(string $bytes, string $name): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function allowed(Request $request, string $dossierId, string $personId): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(BookletAccess::allows($user, $dossierId, $personId), 404);

        return $user;
    }
}
