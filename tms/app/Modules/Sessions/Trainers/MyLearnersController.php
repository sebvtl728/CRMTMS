<?php

namespace App\Modules\Sessions\Trainers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\TraineeFollowUp;
use App\Modules\Sessions\Booklets\BookletView;
use App\Modules\Sessions\Planning\IndividualAgenda;
use App\Modules\Sessions\Planning\PlanningPeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Mes apprenants »: the trainees of the sessions where the trainer linked to
 * the account teaches, and the trainer mode of their follow-up (no reasons,
 * no e-mail, recording only on his own séances). 404 for whoever is not a
 * linked trainer with the séances right, and for an enrolment out of his reach.
 */
final class MyLearnersController extends Controller
{
    /** URL value => MyLearners filter. */
    private const FILTERS = ['en-cours' => 'current', 'a-venir' => 'upcoming', 'terminees' => 'ended'];

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        abort_if(MyLearners::trainerOf($user) === null, 404);
        $asked = $request->query('filtre');
        $filter = is_string($asked) && isset(self::FILTERS[$asked]) ? $asked : 'en-cours';
        $search = is_string($q = $request->query('q')) && trim($q) !== '' ? trim($q) : null;
        $page = max(1, (int) $request->query('page', 1));
        $list = MyLearners::rows($user, self::FILTERS[$filter], $search, $page);

        return Inertia::render('sessions/my-learners', [
            'rows' => $list['rows'],
            'total' => $list['total'],
            'per_page' => MyLearners::PER_PAGE,
            'page' => $page,
            'filter' => $filter,
            'search' => $search ?? '',
        ]);
    }

    public function show(Request $request, string $learner): Response
    {
        $user = $this->user($request);
        $trainer = MyLearners::trainerOf($user);
        $found = MyLearners::enrolment($user, $learner);
        abort_if($trainer === null || $found === null, 404);
        $followUp = TraineeFollowUp::forEnrolment($found, $user, $trainer);
        abort_if($followUp === null, 404);
        $label = app(Fiches::class)->personLabels([(string) $found->person_id])[$found->person_id]['label'] ?? 'Stagiaire';

        return Inertia::render('sessions/sessions/enrolment-follow-up', [
            'trainee' => ['id' => $found->person_id, 'label' => $label],
            'back' => '/mes-apprenants',
            'breadcrumbs' => [
                ['title' => 'Mes apprenants', 'href' => '/mes-apprenants'],
                ['title' => "Suivi de {$label}", 'href' => ''],
            ],
            'follow_up' => $followUp,
            'agenda' => fn () => IndividualAgenda::of($found, PlanningPeriod::fromRequest($request), $user, $trainer),
            'booklet' => fn () => BookletView::for((string) $found->dossier_id, (string) $found->person_id, $user, self::part($request)),
        ]);
    }

    private static function part(Request $request): ?string
    {
        $part = $request->query('partie');

        return is_string($part) ? $part : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
