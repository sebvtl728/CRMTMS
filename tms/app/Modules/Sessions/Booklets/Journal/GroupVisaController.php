<?php

namespace App\Modules\Sessions\Booklets\Journal;

use App\Http\Controllers\Controller;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Planning\PlanningRows;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Viser le mois » of a session and « Faire signer à la suite »
 * (GroupVisa). A session where the user follows no booklet is a 404. The
 * signing page holds names only: the month of one trainee is fetched when
 * his turn comes, and never with another one's.
 */
class GroupVisaController extends Controller
{
    public function __construct(private readonly GroupVisa $visa) {}

    public function show(Request $request, string $sessionId, string $month): Response
    {
        $user = self::user($request);
        $session = self::session($user, $sessionId);

        return Inertia::render('sessions/booklets/visa', [
            ...$this->heading($session, $month),
            'month' => $month,
            'months' => self::months($session, $month),
            'rows' => $this->visa->rows($user, $session, $month),
        ]);
    }

    public function visa(Request $request, string $sessionId, string $month): RedirectResponse
    {
        $user = self::user($request);
        ['done' => $done, 'failed' => $failed] = $this->visa->visa($user, self::session($user, $sessionId), $month);
        $said = $done === 1 ? '1 livret visé.' : "{$done} livrets visés.";
        $back = back();
        if ($done > 0) {
            $back->with('success', $said);
        }
        if ($failed !== []) {
            $back->with('error', ($done > 0 ? $said.' ' : '').'Non visé : '.implode(', ', $failed).'.');
        } elseif ($done === 0) {
            $back->with('error', 'Aucun livret prêt à viser.');
        }

        return $back;
    }

    /** « Faire signer à la suite »: who has still to sign, by name. */
    public function signing(Request $request, string $sessionId, string $month): Response
    {
        $user = self::user($request);
        $session = self::session($user, $sessionId);

        return Inertia::render('sessions/booklets/sign', [
            ...$this->heading($session, $month),
            'month' => $month,
            'back' => GroupVisa::href($session->id, $month),
            'waiting' => collect($this->visa->rows($user, $session, $month))->filter(fn (array $r) => $r['signed'] === null)
                ->map(fn (array $r) => ['dossier_id' => $r['dossier_id'], 'person_id' => $r['person_id'], 'name' => $r['name']])->values()->all(),
        ]);
    }

    /** The month of one trainee, as he reads it before signing. */
    public function month(Request $request, string $sessionId, string $month, string $dossierId, string $personId): JsonResponse
    {
        $this->reached($request, $sessionId, $dossierId, $personId);
        $journal = MonthJournal::one($dossierId, $personId, $month);

        return response()->json([
            'journal' => ['rows' => MonthJournal::shown($journal['rows']), 'added' => [], 'pending' => $journal['pending'], 'signed' => $journal['signed'], 'fingerprint' => $journal['fingerprint']],
            'trainer' => CentrePages::observations($dossierId, $personId, $month),
            'entries' => CentrePages::learner($dossierId, $personId)[$month]['entries'] ?? array_fill_keys(array_keys(CentrePages::WEEKS), null),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function sign(Request $request, string $sessionId, string $month, string $dossierId, string $personId, Fiches $fiches): JsonResponse
    {
        $this->reached($request, $sessionId, $dossierId, $personId);
        $drawing = $request->input('drawing');
        $weeks = $request->input('entries');
        $read = $request->input('fingerprint');
        CentrePages::signOnSite(
            $dossierId, $personId, $month, is_array($weeks) ? $weeks : [], SignatureDrawing::decode(is_string($drawing) ? $drawing : ''),
            $fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire',
            (string) $request->ip(), (string) $request->userAgent(), is_string($read) ? $read : null,
        );

        return response()->json(['signed' => true], 201);
    }

    private function reached(Request $request, string $sessionId, string $dossierId, string $personId): void
    {
        $user = self::user($request);
        abort_unless($this->visa->reaches($user, self::session($user, $sessionId), $dossierId, $personId), 404);
    }

    /**
     * @return array{session: array{id: string, label: string}, month_label: string}
     */
    private function heading(TrainingSession $session, string $month): array
    {
        return [
            'session' => ['id' => $session->id, 'label' => PlanningRows::sessionLabels([$session])[$session->id]],
            'month_label' => CentrePages::label(CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Paris') ?: CentrePages::today()),
        ];
    }

    /**
     * The months of the session, up to the current one (and the one asked), the latest first.
     *
     * @return list<array{value: string, label: string, href: string}>
     */
    private static function months(TrainingSession $session, string $asked): array
    {
        $end = min(CentrePages::today()->format('Y-m'), $session->ends_on->format('Y-m'));
        $months = [$asked];
        for ($m = CarbonImmutable::parse($session->starts_on->format('Y-m').'-01'); $m->format('Y-m') <= $end; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $months = array_unique($months);
        rsort($months);

        return array_map(fn (string $m): array => [
            'value' => $m, 'label' => CentrePages::label(CarbonImmutable::parse($m.'-01')), 'href' => GroupVisa::href($session->id, $m),
        ], $months);
    }

    private static function session(User $user, string $sessionId): TrainingSession
    {
        abort_unless(BookletAccess::parcours($user)->where('enrolments.training_session_id', $sessionId)->exists(), 404);

        return TrainingSession::withTrashed()->findOrFail($sessionId);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
