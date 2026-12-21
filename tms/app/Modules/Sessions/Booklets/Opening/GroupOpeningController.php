<?php

namespace App\Modules\Sessions\Booklets\Opening;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Booklets\Journal\GroupVisa;
use App\Modules\Sessions\Planning\PlanningRows;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Ouverture du groupe » of a session and « Faire signer à la suite »
 * (GroupOpening). A session where the user follows no booklet is a 404. The
 * signing page holds names only: the documents of one trainee are fetched
 * when his turn comes.
 */
final class GroupOpeningController extends Controller
{
    public function __construct(private readonly GroupOpening $openings, private readonly GroupVisa $group) {}

    public function show(Request $request, string $sessionId): Response
    {
        $user = self::user($request);
        $session = $this->session($user, $sessionId);

        return Inertia::render('sessions/booklets/opening', ['session' => self::heading($session), 'rows' => $this->openings->rows($user, $session)]);
    }

    public function send(Request $request, string $sessionId): RedirectResponse
    {
        $user = self::user($request);
        $out = $this->openings->send($user, $this->session($user, $sessionId));

        return self::told($out, $out['done'] === 1 ? '1 lien envoyé.' : $out['done'].' liens envoyés.', 'Non envoyé', 'Personne à qui envoyer un lien.');
    }

    public function visa(Request $request, string $sessionId): RedirectResponse
    {
        $user = self::user($request);
        $out = $this->openings->visa($user, $this->session($user, $sessionId));
        $said = $out['done'] === 1 ? '1 ouverture visée.' : $out['done'].' ouvertures visées.';
        if ($out['heavy'] !== []) {
            $said .= ' PDF trop lourd pour un e-mail, à remettre : '.implode(', ', $out['heavy']).'.';
        }

        return self::told($out, $said, 'Non visée', 'Aucune ouverture prête à viser.');
    }

    public function signing(Request $request, string $sessionId): Response
    {
        $user = self::user($request);
        $session = $this->session($user, $sessionId);

        return Inertia::render('sessions/booklets/opening-sign', [
            'session' => self::heading($session),
            'waiting' => collect($this->openings->rows($user, $session))
                ->filter(fn (array $r) => collect($r['signers'])->contains(fn (array $s) => $s['key'] === 'trainee' && $s['status'] !== 'signed'))
                ->map(fn (array $r) => ['dossier_id' => $r['dossier_id'], 'person_id' => $r['person_id'], 'name' => $r['name']])->values()->all(),
        ]);
    }

    /** The documents of one trainee, as he reads them before signing. */
    public function documents(Request $request, string $sessionId, string $dossierId, string $personId): JsonResponse
    {
        $user = $this->reached($request, $sessionId, $dossierId, $personId);

        return response()->json($this->openings->reading($user, $dossierId, $personId) ?? throw new UserFacingHttpException(409, BookletOpening::SIGNED))
            ->header('Cache-Control', 'no-store, private');
    }

    public function sign(Request $request, string $sessionId, string $dossierId, string $personId, BookletOpening $opening): JsonResponse
    {
        $user = $this->reached($request, $sessionId, $dossierId, $personId);
        $opening->signOnSite($dossierId, $personId, 'trainee', $request->only(['approved', 'hash', 'drawing']), $user);

        return response()->json(['signed' => true], 201);
    }

    public static function href(string $sessionId): string
    {
        return route('sessions.booklets.group-opening', [$sessionId], false);
    }

    /** @param array{done: int, failed: list<string>, ...} $out */
    private static function told(array $out, string $said, string $not, string $nobody): RedirectResponse
    {
        $back = back();
        if ($out['failed'] !== []) {
            return $back->with('error', ($out['done'] > 0 ? $said.' ' : '').$not.' : '.implode(', ', $out['failed']).'.');
        }

        return $out['done'] > 0 ? $back->with('success', $said) : $back->with('error', $nobody);
    }

    private function reached(Request $request, string $sessionId, string $dossierId, string $personId): User
    {
        $user = self::user($request);
        abort_unless($this->openings->reaches($user, $this->session($user, $sessionId), $dossierId, $personId), 404);

        return $user;
    }

    /** @return array{id: string, label: string} */
    private static function heading(TrainingSession $session): array
    {
        return ['id' => $session->id, 'label' => PlanningRows::sessionLabels([$session])[$session->id]];
    }

    private function session(User $user, string $sessionId): TrainingSession
    {
        $session = TrainingSession::withTrashed()->findOrFail($sessionId);
        abort_unless($this->group->opens($user, $session), 404);

        return $session;
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
