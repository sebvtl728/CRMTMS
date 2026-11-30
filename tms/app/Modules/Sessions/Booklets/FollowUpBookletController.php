<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * « Livrets »: the trainees whose follow-up booklet the user follows
 * (sessions.booklets.manage on its scope, BookletAccess) and the booklet of
 * one of them: centre pages (observations, visa) and competence grid.
 * Anything out of the user's reach is a 404.
 */
final class FollowUpBookletController extends Controller
{
    public const PER_PAGE = 25;

    public const TABS = ['centre', 'grille'];

    public function index(Request $request, Fiches $fiches, Trainings $trainings): InertiaResponse
    {
        $user = $this->user($request);
        $q = trim((string) $request->query('q', ''));
        $parcours = BookletAccess::parcours($user)->get();
        $people = $fiches->personLabels($parcours->pluck('person_id')->unique()->values()->all());
        $label = fn (string $personId): string => $people[$personId]['label'] ?? 'Stagiaire';

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $parcours = $parcours->filter(fn (Enrolment $e) => str_contains(mb_strtolower($label($e->person_id)), $needle));
        }
        $parcours = $parcours->sortBy(fn (Enrolment $e) => mb_strtolower($label($e->person_id)).$e->dossier_id)->values();
        $page = $parcours->forPage(max(1, (int) $request->query('page', 1)), self::PER_PAGE)->values();
        $titles = $this->trainingTitles($page, $trainings);
        $current = CentrePages::today()->format('Y-m');

        return Inertia::render('sessions/booklets/index', [
            'rows' => $page->map(function (Enrolment $e) use ($label, $titles, $current): array {
                $profile = BookletProfile::of($e->dossier_id, $e->person_id);

                return [
                    'dossier_id' => $e->dossier_id,
                    'person_id' => $e->person_id,
                    'trainee' => $label($e->person_id),
                    'training' => $titles[$e->dossier_id.'|'.$e->person_id] ?? null,
                    'parts' => $profile,
                    // Centre pages of a finished month not yet visaed.
                    'pending' => $profile['centre']
                        ? count(array_filter(CentrePages::months($e->dossier_id, $e->person_id), fn (array $m) => $m['month'] < $current && $m['page']['visa'] === null))
                        : 0,
                ];
            })->all(),
            'total' => $parcours->count(),
            'q' => $q,
        ]);
    }

    public function show(Request $request, string $dossierId, string $personId, Fiches $fiches, Trainings $trainings, FollowUpGrid $grid): InertiaResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $profile = BookletProfile::of($dossierId, $personId);
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => $t !== 'centre' || $profile['centre']));
        $asked = $request->query('onglet');
        $tab = is_string($asked) && in_array($asked, $tabs, true) ? $asked : $tabs[0];
        $sides = array_values(array_filter([
            $profile['centre'] ? FollowUpPage::CENTRE : null,
            $profile['company'] ? FollowUpPage::COMPANY : null,
        ]));

        return Inertia::render('sessions/booklets/show', [
            'dossier_id' => $dossierId,
            'person_id' => $personId,
            'trainee' => $fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire',
            'training' => $this->trainingTitles(collect([(object) ['dossier_id' => $dossierId, 'person_id' => $personId]]), $trainings)[$dossierId.'|'.$personId] ?? null,
            'parts' => $profile,
            'tabs' => $tabs,
            'tab' => $tab,
            'months' => $tab === 'centre' ? CentrePages::months($dossierId, $personId) : [],
            'grid' => $tab === 'grille' ? $grid->tree($dossierId, $personId, $sides) : null,
            'apprenticeship_url' => $profile['company'] ? FollowUpBooklets::apprenticeshipLink($dossierId, $personId, $user) : null,
        ]);
    }

    public function observations(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        $weeks = $request->input('observations');
        CentrePages::saveObservations($dossierId, $personId, $month, is_array($weeks) ? $weeks : [], $user);

        return back();
    }

    public function visa(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        CentrePages::visa($dossierId, $personId, $month, $user);

        return back();
    }

    public function unvisa(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        CentrePages::unvisa($dossierId, $personId, $month, $user);

        return back();
    }

    public function grid(Request $request, string $dossierId, string $personId, FollowUpGrid $grid): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        $level = $request->input('level');
        $grid->set($dossierId, $personId, (string) $request->input('key'), FollowUpPage::CENTRE, is_string($level) && $level !== '' ? $level : null, $user);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function allowed(Request $request, string $dossierId, string $personId): User
    {
        $user = $this->user($request);
        abort_unless(BookletAccess::allows($user, $dossierId, $personId), 404);

        return $user;
    }

    private function requireCentre(string $dossierId, string $personId): void
    {
        if (! BookletProfile::of($dossierId, $personId)['centre']) {
            throw new UserFacingHttpException(409, 'Ce livret n\'a pas de partie centre.');
        }
    }

    /**
     * Title of the training of the most recent live session of each parcours
     * (one query for the enrolments, one for the sessions, one for the titles).
     *
     * @param  Collection<int, mixed>  $parcours  objects with dossier_id and person_id
     * @return array<string, string> 'dossier|person' => title
     */
    private function trainingTitles(Collection $parcours, Trainings $trainings): array
    {
        if ($parcours->isEmpty()) {
            return [];
        }
        $enrolments = Enrolment::query()->whereIn('dossier_id', $parcours->pluck('dossier_id')->unique()->all())
            ->whereIn('person_id', $parcours->pluck('person_id')->unique()->all())
            ->whereIn('status', Attendances::ATTENDING)->get(['dossier_id', 'person_id', 'training_session_id']);
        $sessions = TrainingSession::withTrashed()->whereIn('id', $enrolments->pluck('training_session_id')->unique()->all())
            ->get(['id', 'training_id', 'starts_on'])->keyBy('id');
        $titles = $trainings->findMany($sessions->pluck('training_id')->filter()->unique()->values()->all());

        $out = [];
        $starts = [];
        foreach ($enrolments as $e) {
            $session = $sessions[$e->training_session_id] ?? null;
            $key = $e->dossier_id.'|'.$e->person_id;
            $title = $session === null ? null : ($titles[$session->training_id]->title ?? null);
            if ($title !== null && ($starts[$key] ?? '') <= $session->starts_on->toDateString()) {
                $out[$key] = $title;
                $starts[$key] = $session->starts_on->toDateString();
            }
        }

        return $out;
    }
}
