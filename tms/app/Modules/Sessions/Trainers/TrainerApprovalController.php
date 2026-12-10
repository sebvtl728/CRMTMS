<?php

namespace App\Modules\Sessions\Trainers;

use App\Http\Controllers\Controller;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Administration › Formateurs à valider » (sessions.trainers.approve):
 * the freelance trainers on hold within the approver's scope (own / das /
 * all, as TrainerVisibility), approved or refused with a reason. A trainer
 * out of that scope, or not on hold, is a 404.
 */
class TrainerApprovalController extends Controller
{
    public function index(Request $request, Fiches $fiches): Response
    {
        $user = $request->user();
        assert($user instanceof User);
        $trainers = TrainerVisibility::toApprove($user)->orderBy('created_at')->get();
        $people = $trainers->pluck('person_id')->map(fn ($id) => (string) $id)->all();
        $labels = $fiches->personLabels($people);
        $emails = $fiches->personEmails($people);
        $authors = User::query()->whereIn('id', $trainers->pluck('created_by')->filter()->all())->pluck('name', 'id');
        $das = TrainerDas::query()->whereIn('trainer_id', $trainers->pluck('id')->all())->get()->groupBy('trainer_id');
        $dasLabels = ReferenceItem::query()->where('list', ReferenceList::Das)->pluck('label', 'id');

        return Inertia::render('admin/trainer-approvals', [
            'trainers' => $trainers->map(fn (Trainer $t): array => [
                'id' => $t->id,
                'label' => $labels[$t->person_id]['label'] ?? 'Personne introuvable',
                'email' => $emails[$t->person_id] ?? null,
                'status_label' => $t->statusLabel(),
                'das' => ($das[$t->id] ?? collect())->map(fn (TrainerDas $d) => (string) ($dasLabels[$d->das_id] ?? ''))->filter()->sort()->values()->all(),
                'created_by' => $t->created_by !== null ? ($authors[$t->created_by] ?? null) : null,
                'created_at' => $t->created_at?->timezone('Europe/Paris')->format('d/m/Y H:i'),
            ])->values()->all(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function approve(Request $request, string $trainerId): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        Trainers::decide($this->find($user, $trainerId), $user, true);

        return back()->with('status', 'Formateur validé : il peut maintenant être affecté à des séances.');
    }

    public function refuse(Request $request, string $trainerId): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'Indiquez le motif du refus.',
            'reason.string' => 'Indiquez le motif du refus.',
            'reason.max' => 'Le motif ne doit pas dépasser 500 caractères.',
        ]);
        Trainers::decide($this->find($user, $trainerId), $user, false, trim((string) $data['reason']));

        return back()->with('status', 'Formateur refusé.');
    }

    /** A trainer the approver reaches (decided ones included: 409 then), else 404. */
    private function find(User $user, string $id): Trainer
    {
        abort_unless(Str::isUuid($id), 404);

        return TrainerVisibility::scoped(Trainer::query(), $user, Permissions::TRAINERS_APPROVE)->findOrFail($id);
    }
}
