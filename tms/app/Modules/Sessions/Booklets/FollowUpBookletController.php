<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\FollowUpBooklets;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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

    public const PARTS = ['centre' => 'Centre', 'company' => 'Entreprise', 'placement' => 'Stage'];

    public function index(Request $request, Fiches $fiches, Trainings $trainings): InertiaResponse
    {
        $user = $this->user($request);
        $q = trim((string) $request->query('q', ''));
        $part = is_string($request->query('partie')) && isset(self::PARTS[$request->query('partie')]) ? (string) $request->query('partie') : '';
        $sessionId = is_string($request->query('session')) && Str::isUuid($request->query('session')) ? (string) $request->query('session') : '';

        $query = BookletAccess::parcours($user);
        $sessionIds = clone $query;
        $sessionIds->getQuery()->groups = null;
        $sessionOptions = $this->sessionOptions($sessionIds->select('enrolments.training_session_id')->distinct()->pluck('training_session_id')->all(), $trainings);
        if ($sessionId !== '') {
            $query->where('enrolments.training_session_id', $sessionId);
        }
        $parcours = $query->get();
        $people = $fiches->personLabels($parcours->pluck('person_id')->unique()->values()->all());
        $label = fn (string $personId): string => $people[$personId]['label'] ?? 'Stagiaire';

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $parcours = $parcours->filter(fn (Enrolment $e) => str_contains(mb_strtolower($label($e->person_id)), $needle));
        }
        $pairs = fn ($rows) => $rows->map(fn (Enrolment $e) => ['dossier_id' => $e->dossier_id, 'person_id' => $e->person_id])->values()->all();
        $profiles = [];
        if ($part !== '') {
            // The part filter needs the profile of every candidate (one batch).
            $profiles = BookletProfile::forMany($pairs($parcours));
            $parcours = $parcours->filter(fn (Enrolment $e) => $profiles[BookletProfile::key($e->dossier_id, $e->person_id)][$part]);
        }
        $parcours = $parcours->sortBy(fn (Enrolment $e) => mb_strtolower($label($e->person_id)).$e->dossier_id)->values();
        $total = $parcours->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $current = min(max(1, (int) $request->query('page', 1)), $lastPage);
        $page = $parcours->forPage($current, self::PER_PAGE)->values();
        $profiles = BookletProfile::forMany($pairs($page)) + $profiles;
        $titles = $this->trainingTitles($page, $trainings);
        $pending = CentrePages::pendingMany($pairs($page));

        return Inertia::render('sessions/booklets/index', [
            'rows' => $page->map(function (Enrolment $e) use ($label, $titles, $profiles, $pending): array {
                $key = BookletProfile::key($e->dossier_id, $e->person_id);

                return [
                    'dossier_id' => $e->dossier_id,
                    'person_id' => $e->person_id,
                    'trainee' => $label($e->person_id),
                    'training' => $titles[$key] ?? null,
                    'parts' => $profiles[$key],
                    // Centre pages of a finished month not yet visaed.
                    'pending' => $profiles[$key]['centre'] ? $pending[$key] : 0,
                ];
            })->all(),
            'total' => $total,
            'page' => $current,
            'last_page' => $lastPage,
            'q' => $q,
            'part' => $part,
            'session' => $sessionId,
            'parts_options' => collect(self::PARTS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'session_options' => $sessionOptions,
        ]);
    }

    /**
     * @param  list<string>  $ids
     * @return list<array{value: string, label: string}>
     */
    private function sessionOptions(array $ids, Trainings $trainings): array
    {
        if ($ids === []) {
            return [];
        }
        $sessions = TrainingSession::withTrashed()->whereIn('id', $ids)->orderByDesc('starts_on')->limit(200)->get();
        $titles = $trainings->findMany($sessions->pluck('training_id')->filter()->unique()->values()->all());

        return $sessions->map(fn (TrainingSession $s) => ['value' => $s->id, 'label' => $s->label($titles[$s->training_id]->title ?? null)])->all();
    }

    public function show(Request $request, string $dossierId, string $personId, Fiches $fiches, Trainings $trainings, FollowUpGrid $grid): InertiaResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $profile = BookletProfile::of($dossierId, $personId);
        $centre = ['shown' => $profile['centre'] || CentrePages::hasSaved($dossierId, $personId), 'editable' => $profile['centre']];
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => $t !== 'centre' || $centre['shown']));
        $asked = $request->query('onglet');
        $tab = is_string($asked) && in_array($asked, $tabs, true) ? $asked : $tabs[0];
        $sides = array_values(array_filter([
            $centre['shown'] ? FollowUpPage::CENTRE : null,
            $profile['company'] ? FollowUpPage::COMPANY : null,
        ]));

        return Inertia::render('sessions/booklets/show', [
            'dossier_id' => $dossierId,
            'person_id' => $personId,
            'trainee' => $fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire',
            'training' => $this->trainingTitles(collect([(object) ['dossier_id' => $dossierId, 'person_id' => $personId]]), $trainings)[$dossierId.'|'.$personId] ?? null,
            'parts' => $profile,
            // Saved centre pages stay visible, read only, once the profile has no centre part (§ 11 bis 3).
            'centre' => $centre,
            'tabs' => $tabs,
            'tab' => $tab,
            'months' => $tab === 'centre' ? $this->centreMonths($dossierId, $personId) : [],
            'grid' => $tab === 'grille' ? $grid->tree($dossierId, $personId, $sides) : null,
            'apprenticeship_url' => $profile['company'] ? FollowUpBooklets::apprenticeshipLink($dossierId, $personId, $user) : null,
        ]);
    }

    public function pdf(Request $request, string $dossierId, string $personId, CentrePdf $pdf): Response
    {
        $this->allowed($request, $dossierId, $personId);
        if (! BookletProfile::of($dossierId, $personId)['centre'] && ! CentrePages::hasSaved($dossierId, $personId)) {
            throw new UserFacingHttpException(409, 'Ce livret n\'a pas de partie centre.');
        }

        return response($pdf->pdf($dossierId, $personId), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.CentrePdf::fileName($pdf->trainee($personId)).'"',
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

    /** The learner's weeks typed with him on the trainer's screen (« Saisir avec l'apprenant »). */
    public function learnerEntries(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        $weeks = $request->input('entries');
        CentrePages::saveOnSite($dossierId, $personId, $month, is_array($weeks) ? $weeks : []);

        return back();
    }

    /** The learner signs on the trainer's screen (no link: « signé sur place »). */
    public function learnerSignature(Request $request, string $dossierId, string $personId, string $month, Fiches $fiches): RedirectResponse
    {
        $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        $drawing = $request->input('drawing');
        $png = SignatureDrawing::decode(is_string($drawing) ? $drawing : '');
        $weeks = $request->input('entries');
        CentrePages::signOnSite(
            $dossierId, $personId, $month, is_array($weeks) ? $weeks : [], $png,
            $fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire',
            (string) $request->ip(), (string) $request->userAgent(),
        );

        return back();
    }

    public function grid(Request $request, string $dossierId, string $personId, FollowUpGrid $grid): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCentre($dossierId, $personId);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:64'],
            'level' => ['nullable', 'string', 'max:3'],
        ], [
            'key.required' => 'Savoir-faire inconnu.', 'key.string' => 'Savoir-faire inconnu.', 'key.max' => 'Savoir-faire inconnu.',
            'level.string' => 'Choisissez A, ECA ou NA.', 'level.max' => 'Choisissez A, ECA ou NA.',
        ]);
        $level = $data['level'] ?? null;
        $grid->set($dossierId, $personId, $data['key'], FollowUpPage::CENTRE, $level !== null && $level !== '' ? $level : null, $user);

        return back();
    }

    /**
     * The centre pages with what the learner typed and how he signed.
     *
     * @return list<array<string, mixed>>
     */
    private function centreMonths(string $dossierId, string $personId): array
    {
        $learner = CentrePages::learner($dossierId, $personId);
        $empty = ['entries' => array_fill_keys(array_keys(CentrePages::WEEKS), null), 'signed' => null, 'at' => null];

        return array_map(fn (array $m) => [...$m, 'learner' => $learner[$m['month']] ?? $empty], CentrePages::months($dossierId, $personId));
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
