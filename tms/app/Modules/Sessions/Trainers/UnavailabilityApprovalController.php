<?php

namespace App\Modules\Sessions\Trainers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Indisponibilités à valider » (sessions.trainers.validate_unavailabilities):
 * the pending unavailabilities of the trainers within the validator's scope
 * (UnavailabilityApprovals), approved or refused with an optional reason.
 * An unavailability out of reach answers 404.
 */
class UnavailabilityApprovalController extends Controller
{
    public const LIMIT = 200;

    public function index(Request $request, Fiches $fiches): Response
    {
        $pending = UnavailabilityApprovals::pending($this->user($request))->with('trainer')->limit(self::LIMIT)->get();
        $labels = $fiches->personLabels($pending->map(fn (TrainerUnavailability $u) => $u->trainer->person_id)->unique()->values()->all());

        return Inertia::render('sessions/unavailabilities', [
            'unavailabilities' => $pending->map(fn (TrainerUnavailability $u): array => [
                'id' => $u->id,
                'trainer' => $labels[$u->trainer->person_id]['label'] ?? '',
                'label' => $u->label(),
                'reason' => $u->reason,
                'requested_at' => $u->created_at?->setTimezone('Europe/Paris')->format('d/m/Y'),
            ])->values()->all(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function approve(Request $request, string $unavailabilityId): RedirectResponse
    {
        $user = $this->user($request);
        UnavailabilityApprovals::approve($this->reachable($user, $unavailabilityId), $user);

        return back()->with('status', 'Indisponibilité validée.');
    }

    public function refuse(Request $request, string $unavailabilityId): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']], [
            'reason.string' => 'Le motif doit être un texte.',
            'reason.max' => 'Le motif ne doit pas dépasser 200 caractères.',
        ]);
        UnavailabilityApprovals::refuse($this->reachable($user, $unavailabilityId), $user, isset($data['reason']) ? (string) $data['reason'] : null);

        return back()->with('status', 'Indisponibilité refusée.');
    }

    private function reachable(User $user, string $id): TrainerUnavailability
    {
        abort_unless(Str::isUuid($id), 404);

        return UnavailabilityApprovals::reachable($user)->whereKey($id)->first() ?? abort(404);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
