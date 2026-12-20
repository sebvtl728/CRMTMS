<?php

namespace App\Modules\Sessions\Booklets;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Signatures\SignatureDrawing;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Sessions\Attendance\Attendances;
use App\Modules\Sessions\Booklets\Journal\GroupVisa;
use App\Modules\Sessions\Booklets\Opening\GroupOpening;
use App\Modules\Sessions\Booklets\Opening\GroupOpeningController;
use App\Modules\Sessions\Booklets\Opening\OpeningAlerts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Database\Eloquent\Builder;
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
 * one of them (BookletView, as the « Livret » tab of the « Suivi » page).
 * Its writes redirect back: to this page or to the « Suivi » tab they came
 * from, on the same sub-tab (?partie=, the URL they were sent from).
 * Anything out of the user's reach is a 404.
 */
final class FollowUpBookletController extends Controller
{
    public const PER_PAGE = 25;

    public const PARTS = ['centre' => 'Centre', 'company' => 'Entreprise', 'placement' => 'Stage'];

    public const NO_PLACEMENT = 'Ce livret n\'a pas de partie stage.';

    public const NO_COMPANY = 'Ce livret n\'a pas de partie entreprise.';

    /** ?partie= of the list also takes the names of the sub-tabs. */
    private const PART_ALIASES = ['entreprise' => 'company', 'stage' => 'placement'];

    /** ?ouverture= of the list (links of « À traiter »). */
    private const OPENINGS = ['retard' => 'late', 'erreur' => 'notes'];

    public function index(Request $request, Fiches $fiches, Trainings $trainings, GroupOpening $group): InertiaResponse
    {
        $user = $this->user($request);
        $q = trim((string) $request->query('q', ''));
        $asked = $request->query('partie');
        $asked = is_string($asked) ? (self::PART_ALIASES[$asked] ?? $asked) : '';
        $part = isset(self::PARTS[$asked]) ? $asked : '';
        $sessionId = self::uuid($request, 'session');
        $trainingId = self::uuid($request, 'formation');
        $dasId = self::uuid($request, 'das');

        $opening = $request->query('ouverture');
        $opening = is_string($opening) && isset(self::OPENINGS[$opening]) ? $opening : '';

        $query = BookletAccess::parcours($user);
        $sessionIds = clone $query;
        $sessionIds->getQuery()->groups = null;
        $sessionOptions = $this->sessionOptions($sessionIds->select('enrolments.training_session_id')->whereNotNull('enrolments.training_session_id')
            ->distinct()->pluck('training_session_id')->all(), $trainings);
        if ($sessionId !== '') {
            $query->where('enrolments.training_session_id', $sessionId);
        }
        if ($trainingId !== '') {
            $query->where(fn (Builder $q) => $q
                ->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()->where('training_id', $trainingId)->select('id'))
                ->orWhere(fn (Builder $contract) => $contract->whereNull('enrolments.training_session_id')
                    ->whereIn('enrolments.dossier_id', self::contractDossiersOf($trainingId))));
        }
        if ($dasId !== '') {
            $query->where(fn (Builder $q) => $q
                ->whereIn('enrolments.training_session_id', TrainingSession::withTrashed()->where('das_id', $dasId)->select('id'))
                ->orWhere(fn (Builder $contract) => $contract->whereNull('enrolments.training_session_id')
                    ->whereIn('enrolments.dossier_id', Dossier::query()->where('das_id', $dasId)->select('id'))));
        }
        $parcours = $query->get();
        $missing = $sessionId === '' && $trainingId === '' ? [] : $this->missing($user, $sessionId, $trainingId, $dasId, $parcours, $q, $fiches, $trainings);
        $people = $fiches->personLabels($parcours->pluck('person_id')->unique()->values()->all());
        $label = fn (string $personId): string => $people[$personId]['label'] ?? 'Stagiaire';

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $parcours = $parcours->filter(fn (Enrolment $e) => str_contains(mb_strtolower($label($e->person_id)), $needle));
        }
        $alerts = OpeningAlerts::of($user);
        if ($opening !== '') {
            $parcours = $parcours->filter(fn (Enrolment $e) => isset($alerts[self::OPENINGS[$opening]][BookletProfile::key($e->dossier_id, $e->person_id)]));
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
        $enrolled = BookletProfile::liveEnrolmentsMany($pairs($page));
        $pending = CentrePages::pendingMany($pairs($page));
        $placements = PlacementPages::summaryMany($pairs($page));
        $openings = OpeningAlerts::statuses($page->pluck('dossier_id')->unique()->values()->all());

        $session = self::centreSession(in_array($sessionId, array_column($sessionOptions, 'value'), true) ? $sessionId : '', $trainings);

        return Inertia::render('sessions/booklets/index', [
            'rows' => $page->map(function (Enrolment $e) use ($label, $titles, $enrolled, $profiles, $pending, $placements, $openings, $alerts): array {
                $key = BookletProfile::key($e->dossier_id, $e->person_id);

                return [
                    'dossier_id' => $e->dossier_id,
                    'person_id' => $e->person_id,
                    'trainee' => $label($e->person_id),
                    'training' => $titles[$key] ?? null,
                    'parts' => $profiles[$key],
                    // An apprentice whose contract opens the booklet before any session.
                    'enrolled' => isset($enrolled[$key]),
                    // Centre pages of a finished month not yet visaed.
                    'pending' => $profiles[$key]['centre'] ? $pending[$key] : 0,
                    // Placements: how many, signed by both, ended and still to sign.
                    'placement' => $placements[$key] ?? null,
                    // The signed opening, once begun.
                    'opening' => isset($openings[$key]) ? ['status' => $openings[$key], 'late' => isset($alerts['late'][$key]), 'note' => isset($alerts['notes'][$key])] : null,
                ];
            })->all(),
            'total' => $total,
            'page' => $current,
            'last_page' => $lastPage,
            'q' => $q,
            'part' => $part,
            'opening' => $opening,
            'session' => $sessionId,
            'formation' => $trainingId,
            'das' => $dasId,
            'formation_options' => array_map(fn ($t) => ['value' => $t->id, 'label' => $t->title], $trainings->options()),
            'das_options' => ReferenceItem::query()->where('list', ReferenceList::Das)->orderBy('position')->orderBy('label')->get(['id', 'label'])
                ->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->all(),
            'missing' => $missing,
            'parts_options' => collect(self::PARTS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'session_options' => $sessionOptions,
            // « Viser le mois » and « Ouverture du groupe » of the session filtered on, when its training has the centre part.
            'visa_href' => $session === null ? null : GroupVisa::href($session->id, GroupVisa::defaultMonth($session)),
            'opening_href' => $session !== null && $group->offered($session) ? GroupOpeningController::href($session->id) : null,
        ]);
    }

    private static function uuid(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) && Str::isUuid($value) ? $value : '';
    }

    /**
     * Ids of the dossiers whose alternance contract is for this training.
     *
     * @return list<string>
     */
    private static function contractDossiersOf(string $trainingId): array
    {
        $ids = Dossier::query()->whereIn('id', Paperwork::alternanceDossierIds())->pluck('id')->all();

        return array_keys(array_filter(Paperwork::alternanceMany($ids), fn (array $c) => ($c['training_id'] ?? null) === $trainingId));
    }

    /**
     * The trainees of the session or training filtered on (scope of the
     * user) whose training gives no booklet out of alternance, and why.
     *
     * @param  Collection<int, Enrolment>  $parcours
     * @return list<array{trainee: string, training: ?string, reason: string, settings_href: ?string}>
     */
    private function missing(User $user, string $sessionId, string $trainingId, string $dasId, Collection $parcours, string $q, Fiches $fiches, Trainings $trainings): array
    {
        $sessions = TrainingSession::query()->whereNotIn('training_id', $trainings->withFollowUpBooklet())
            ->when($sessionId !== '', fn (Builder $b) => $b->whereKey($sessionId))
            ->when($trainingId !== '', fn (Builder $b) => $b->where('training_id', $trainingId))
            ->when($dasId !== '', fn (Builder $b) => $b->where('das_id', $dasId));
        $have = $parcours->map(fn (Enrolment $e) => $e->dossier_id.'|'.$e->person_id)->flip();
        $rows = BookletAccess::scope(Enrolment::query()->whereIn('enrolments.status', Attendances::ATTENDING)
            ->whereIn('enrolments.dossier_id', Dossier::query()->select('id'))
            ->whereIn('enrolments.training_session_id', $sessions->select('id')), $user)
            ->limit(200)->get(['enrolments.dossier_id', 'enrolments.person_id', 'enrolments.training_session_id'])
            ->reject(fn (Enrolment $e) => $have->has($e->dossier_id.'|'.$e->person_id))->unique(fn (Enrolment $e) => $e->dossier_id.'|'.$e->person_id);
        if ($rows->isEmpty()) {
            return [];
        }
        $labels = $fiches->personLabels($rows->pluck('person_id')->unique()->values()->all());
        $trainingOf = TrainingSession::withTrashed()->whereKey($rows->pluck('training_session_id')->unique()->all())->pluck('training_id', 'id');
        $titles = $trainings->findMany($trainingOf->filter()->unique()->values()->all());
        $settings = $user->can('admissions.settings');
        $needle = mb_strtolower($q);

        return $rows->map(function (Enrolment $e) use ($labels, $trainingOf, $titles, $settings): array {
            $training = $trainingOf[$e->training_session_id] ?? null;

            return [
                'trainee' => $labels[$e->person_id]['label'] ?? 'Stagiaire',
                'training' => $titles[$training]->title ?? null,
                'reason' => 'Livret désactivé pour les stagiaires hors alternance de cette formation.',
                'settings_href' => $settings && $training !== null ? '/catalogue/'.$training : null,
            ];
        })->filter(fn (array $r) => $needle === '' || str_contains(mb_strtolower($r['trainee']), $needle))
            ->sortBy(fn (array $r) => mb_strtolower($r['trainee']))->values()->all();
    }

    private static function centreSession(string $sessionId, Trainings $trainings): ?TrainingSession
    {
        return $sessionId === '' ? null : TrainingSession::query()->whereIn('training_id', $trainings->withFollowUpBooklet())->find($sessionId);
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

    public function show(Request $request, string $dossierId, string $personId, Fiches $fiches, Trainings $trainings): InertiaResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        // ?partie= (?onglet= for older links): the same booklet as the « Livret » tab of the trainee's « Suivi » page.
        $asked = $request->query('partie', $request->query('onglet'));
        $view = BookletView::for($dossierId, $personId, $user, is_string($asked) ? $asked : null, requirePart: false);
        abort_if($view === null, 404);

        return Inertia::render('sessions/booklets/show', [
            ...$view,
            'trainee' => $fiches->personLabels([$personId])[$personId]['label'] ?? 'Stagiaire',
            'training' => $this->trainingTitles(collect([(object) ['dossier_id' => $dossierId, 'person_id' => $personId]]), $trainings)[$dossierId.'|'.$personId] ?? null,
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

    public function placementPdf(Request $request, string $dossierId, string $personId, PlacementPdf $pdf): Response
    {
        $this->allowed($request, $dossierId, $personId);
        if (PlacementPages::of($dossierId, $personId) === []) {
            throw new UserFacingHttpException(409, self::NO_PLACEMENT);
        }

        return response($pdf->pdf($dossierId, $personId), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.PlacementPdf::fileName($pdf->trainee($personId)).'"',
        ]);
    }

    /** « Envoyer au stagiaire » / « Envoyer au tuteur » (or again: the open link is closed). */
    public function placementSend(Request $request, string $dossierId, string $personId, string $periodId, string $signer, FollowUpLinks $links): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requirePlacement($dossierId, $personId);
        $link = $links->send(PlacementPages::page($periodId, $dossierId, $personId), $signer, $user);

        return back()->with('success', 'Lien envoyé à '.$link->email.'.');
    }

    /** « Signé sur papier » for the trainee's or the tutor's part (his open link closes). */
    public function placementPaper(Request $request, string $dossierId, string $personId, string $periodId, string $signer): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requirePlacement($dossierId, $personId);
        PlacementPages::markPaper(PlacementPages::page($periodId, $dossierId, $personId), $signer, $user);

        return back();
    }

    /** The apprenticeship booklet PDF (company part: header of the contract, months, grid, visits). */
    public function companyPdf(Request $request, string $dossierId, string $personId, CompanyPdf $pdf): Response
    {
        $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        $rendered = $pdf->render($dossierId, $personId);

        return response($rendered['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$rendered['file_name'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The tutor's observations of a company page, typed by the trainer (told by the tutor). */
    public function companyObservations(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        $weeks = $request->input('observations');
        CompanyPages::saveObservations($dossierId, $personId, $month, is_array($weeks) ? $weeks : [], $user);

        return back();
    }

    public function companyVisa(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        CompanyPages::visa($dossierId, $personId, $month, $user);

        return back();
    }

    public function companyUnvisa(Request $request, string $dossierId, string $personId, string $month): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        CompanyPages::unvisa($dossierId, $personId, $month, $user);

        return back();
    }

    /** « Envoyer à l'apprenti » / « Envoyer au tuteur » for a month (or again: the open link is closed). */
    public function companySend(Request $request, string $dossierId, string $personId, string $month, string $signer, FollowUpLinks $links): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        $link = $links->send(CompanyPages::page($dossierId, $personId, $month), $signer, $user);

        return back()->with('success', 'Lien envoyé à '.$link->email.'.');
    }

    /** « Signé sur papier » for the apprentice's part (company and centre pages of the month) or the tutor's. */
    public function companyPaper(Request $request, string $dossierId, string $personId, string $month, string $signer): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        CompanyPages::markPaper($dossierId, $personId, $month, $signer, $user);

        return back();
    }

    public function storeVisit(Request $request, string $dossierId, string $personId): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        FollowUpVisits::create($dossierId, $personId, $request->only(['visited_on', 'points', 'trainer_user_id']), $user);

        return back()->with('success', 'Visite enregistrée.');
    }

    public function updateVisit(Request $request, string $dossierId, string $personId, string $visitId): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        FollowUpVisits::update($dossierId, $personId, $visitId, $request->only(['visited_on', 'points', 'trainer_user_id']), $user);

        return back()->with('success', 'Visite modifiée.');
    }

    /** The tutor or the apprentice signs a visit on the trainer's screen (« signé sur place »). */
    public function signVisit(Request $request, string $dossierId, string $personId, string $visitId, string $signer): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        $drawing = $request->input('drawing');
        FollowUpVisits::sign($dossierId, $personId, $visitId, $signer, SignatureDrawing::decode(is_string($drawing) ? $drawing : ''), $user);

        return back()->with('success', 'Signature enregistrée.');
    }

    public function destroyVisit(Request $request, string $dossierId, string $personId, string $visitId): RedirectResponse
    {
        $user = $this->allowed($request, $dossierId, $personId);
        $this->requireCompany($dossierId, $personId);
        FollowUpVisits::delete($dossierId, $personId, $visitId, $user);

        return back()->with('success', 'Visite supprimée.');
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
            is_string($read = $request->input('fingerprint')) ? $read : null,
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

    private function requirePlacement(string $dossierId, string $personId): void
    {
        if (! BookletProfile::of($dossierId, $personId)['placement']) {
            throw new UserFacingHttpException(409, self::NO_PLACEMENT);
        }
    }

    private function requireCompany(string $dossierId, string $personId): void
    {
        if (! BookletProfile::of($dossierId, $personId)['company']) {
            throw new UserFacingHttpException(409, self::NO_COMPANY);
        }
    }

    private function requireCentre(string $dossierId, string $personId): void
    {
        if (! BookletProfile::of($dossierId, $personId)['centre']) {
            throw new UserFacingHttpException(409, 'Ce livret n\'a pas de partie centre.');
        }
    }

    /**
     * Title of the training of the most recent live session of each parcours,
     * else of the alternance contract of its apprentice, in a fixed number
     * of queries.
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
        $untitled = $parcours->filter(fn ($p) => ! isset($out[$p->dossier_id.'|'.$p->person_id]));
        $contracts = array_filter(Paperwork::alternanceMany($untitled->pluck('dossier_id')->unique()->values()->all()), fn (array $c) => is_string($c['training_id'] ?? null));
        $titles = $trainings->findMany(array_values(array_unique(array_column($contracts, 'training_id'))));
        foreach ($untitled as $p) {
            $contract = $contracts[$p->dossier_id] ?? null;
            $title = $contract === null || $contract['apprentice_person_id'] !== $p->person_id ? null : ($titles[$contract['training_id']]->title ?? null);
            if ($title !== null) {
                $out[$p->dossier_id.'|'.$p->person_id] = $title;
            }
        }

        return $out;
    }
}
