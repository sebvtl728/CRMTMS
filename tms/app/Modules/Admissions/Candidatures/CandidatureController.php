<?php

namespace App\Modules\Admissions\Candidatures;

use App\Http\Controllers\Controller;
use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Alternance\ContractType;
use App\Modules\Admissions\CustomFields\CustomFieldValues;
use App\Modules\Admissions\History\CandidatureHistory;
use App\Modules\Admissions\InfoMeetings\InfoMeetingRegistrations;
use App\Modules\Admissions\OnlineTests\OnlineReview;
use App\Modules\Admissions\OnlineTests\OnlineTests;
use App\Modules\Admissions\Permissions;
use App\Modules\Admissions\Positioning\PositioningSendings;
use App\Modules\Admissions\Trash\AdmissionsRestorer;
use App\Modules\Catalogue\TrainingData;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Documents\PdfRenderingFailed;
use App\Modules\Core\Exports\CsvExporter;
use App\Modules\Core\Exports\XlsxExporter;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Trainees;
use App\Modules\Sessions\Public\Admission;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Page, creation, change, trash and restore of a candidature. The route
 * binding (AdmissionsServiceProvider) already answers 404 outside the view
 * scope; each write checks the scope of its own right.
 */
class CandidatureController extends Controller
{
    public function index(Request $request): Response
    {
        $user = self::user($request);
        $filters = CandidatureListQuery::filters($request->query());
        $page = CandidatureListQuery::build($user, $filters)->paginate(25)->withQueryString();
        $rows = new CandidatureRows;
        $rows->prefetch($page->items());

        return Inertia::render('admissions/candidatures/index', [
            'status' => $request->session()->get('status'),
            'rows' => [
                'data' => array_map(fn (Candidature $c) => $rows->row($c), $page->items()),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev_page_url' => $page->previousPageUrl(),
                'next_page_url' => $page->nextPageUrl(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
            'filters' => $filters,
            'counts' => CandidatureListQuery::counts($user, $filters),
            'options' => self::options(null),
            'can' => ['create' => $user->can(Permissions::CANDIDATURES_UPDATE), 'export' => $user->can('crm.export')],
        ]);
    }

    /**
     * CSV export (« ; ») of the list as filtered, every column; audited with
     * the filters and the row count, never the content.
     */
    public function export(Request $request, XlsxExporter $counter, CsvExporter $exporter, AuditRecorder $audit): StreamedResponse
    {
        $user = self::user($request);
        $resource = new CandidatureExport;
        $filters = CandidatureListQuery::filters($request->query());
        /** @var Builder<Model> $query */
        $query = CandidatureListQuery::build($user, $filters);
        $rows = $counter->count($query);
        $audit->export('admissions.candidatures', ['filters' => array_filter($filters, fn ($v) => $v !== null), 'columns' => $resource->defaults(), 'rows' => $rows]);

        return $exporter->export($query, $resource, $user, $resource->defaults(), $resource->fileName().'-'.now()->format('Ymd-Hi').'.csv');
    }

    public function create(Request $request): Response
    {
        $personId = (string) $request->query('person', '');
        $person = $personId !== '' ? app(Fiches::class)->person($personId) : null;

        return Inertia::render('admissions/candidatures/create', [
            'custom_fields' => CustomFieldValues::forPage(new Candidature, AdmissionsVisibility::nir(self::user($request))),
            'person' => $person === null ? null : ['id' => $person['id'], 'label' => $person['label'], ...self::candidateCard($person['id'])],
            'options' => self::options(null),
            // Who receives the candidature, by DAS (the page follows the DAS of the training chosen).
            'das_recipients' => DasRecipients::names(),
            // Planned or running information meetings a new candidature may join (filtered by training on the page).
            'info_meetings' => InfoMeetingRegistrations::offered(self::user($request)),
        ]);
    }

    /**
     * Age (whole years, Paris days) and professional situation of a candidate.
     *
     * @return array{age: ?int, situation: ?string}
     */
    private static function candidateCard(string $personId): array
    {
        $profile = app(Trainees::class)->profile($personId);
        $birth = $profile['birth_date'] ?? null;
        $situationId = $profile['professional_situation_id'] ?? null;

        return [
            'age' => $birth === null ? null : (int) CarbonImmutable::parse($birth, 'Europe/Paris')
                ->diffInYears(CarbonImmutable::now('Europe/Paris')->startOfDay()),
            'situation' => $situationId === null ? null : ReferenceItem::query()->whereKey($situationId)->value('label'),
        ];
    }

    public function store(Request $request, CandidatureWriter $writer): RedirectResponse
    {
        $user = self::user($request);
        $data = $request->all();
        $dasId = $data['das_id'] ?? (is_string($data['training_id'] ?? null) ? app(Trainings::class)->find($data['training_id'])?->das_id : null);
        if (is_string($dasId) && ! AdmissionsVisibility::allowsDas($user, Permissions::CANDIDATURES_UPDATE, $dasId)) {
            abort(403);
        }
        $candidature = $writer->create($data, $user);

        return to_route('admissions.candidatures.show', $candidature)->with('status', 'Candidature créée.');
    }

    public function show(Request $request, Candidature $candidature): Response
    {
        $user = self::user($request);
        $bookletUrl = $candidature->dossier_id === null ? null : FollowUpBooklets::url($user, $candidature->dossier_id, $candidature->person_id);
        // Admitted without a live dossier: shown to all (« Dossier à créer »), created by who holds the right.
        $toCreate = $candidature->status === CandidatureStatus::Admitted && ! $candidature->trashed()
            && ($candidature->dossier_id === null || Admission::dossierState($candidature->dossier_id) !== 'live');

        return Inertia::render('admissions/candidatures/show', [
            'status' => $request->session()->get('status'),
            'dossier_to_create' => $toCreate,
            'candidature' => CandidaturePresenter::show($candidature, $user),
            'custom_fields' => CustomFieldValues::forPage($candidature, AdmissionsVisibility::nir($user)),
            'history' => CandidatureHistory::forCandidature($candidature),
            // Planning, attendance and signatures of the trainee, as the rights on Sessions allow (null: nothing to show).
            // The « Entreprise » part of the follow-up booklet (Formation › Livrets), null without dossier or right.
            'booklet_url' => $bookletUrl,
            'follow_up' => $candidature->dossier_id === null ? null : Admission::followUp($candidature->dossier_id, $candidature->person_id, $user),
            'can' => [
                'update' => AdmissionsVisibility::allows($user, Permissions::CANDIDATURES_UPDATE, $candidature) && ! $candidature->trashed(),
                'delete' => AdmissionsVisibility::allows($user, Permissions::CANDIDATURES_DELETE, $candidature),
                'rqth' => AdmissionsVisibility::field($user, 'rqth'),
                'adaptation' => AdmissionsVisibility::field($user, 'adaptation_needs'),
                'interview_report' => AdmissionsVisibility::field($user, 'interview_report'),
                'nir' => AdmissionsVisibility::nir($user),
                // « Suivi du livret » (carte Alternance): the « Entreprise » part of the apprentice's follow-up booklet.
                'booklet' => $bookletUrl !== null,
                'create_dossier' => $toCreate
                    && AdmissionsVisibility::allows($user, Permissions::CANDIDATURES_UPDATE, $candidature)
                    && Admission::mayCreateDossier($user, $candidature->das_id),
            ],
            'options' => self::options($candidature),
            // Planned or running information meetings the candidature may move to (filtered by training on the page).
            'info_meetings' => InfoMeetingRegistrations::offered($user),
            'positioning' => [
                'tests' => app(PositioningSendings::class)->offered($candidature),
                'online_tests' => app(OnlineTests::class)->offered($candidature->training_id, $candidature->das_id),
                'defaults' => app(PositioningSendings::class)->defaults($candidature),
                'sendings' => PositioningSendings::forPage($candidature),
                'attempt' => OnlineReview::forPage($candidature, AdmissionsVisibility::allows($user, Permissions::POSITIONING_MANAGE, $candidature)),
                // The link to copy: only for who may change the candidature.
                'link' => AdmissionsVisibility::allows($user, Permissions::POSITIONING_MANAGE, $candidature) ? PositioningSendings::activeLink($candidature) : null,
                'can_send' => AdmissionsVisibility::allows($user, Permissions::POSITIONING_MANAGE, $candidature) && ! $candidature->trashed(),
            ],
        ]);
    }

    public function update(Request $request, Candidature $candidature, CandidatureWriter $writer): RedirectResponse
    {
        $user = self::user($request);
        self::authorizeOn($user, Permissions::CANDIDATURES_UPDATE, $candidature);
        // « Test de positionnement » saved once the test is back: on to « Entretien ».
        if ($request->boolean('to_interview')) {
            return back()->with('status', app(PositioningToInterview::class)->save($candidature, $request->except('to_interview'), $user)
                ? 'Test enregistré : la candidature passe à l\'étape « Entretien ».'
                : 'Candidature enregistrée.');
        }
        $writer->update($candidature, $request->except(['interview_card', 'interview_pdf']), $user);

        // « Entretien » saved with something in it: the interview took place, the candidature reaches that stage (never back).
        $toInterview = $request->boolean('interview_card') && InterviewReportPdf::hasContent($candidature)
            && ($rank = $candidature->status->rank()) !== null && $rank < CandidatureStatus::Interview->rank();
        if ($toInterview) {
            app(CandidatureTransitions::class)->move($candidature, CandidatureStatus::Interview, $user);
        }

        // « Entretien » saved: its report archived as a PDF, for who may read it (sensitive data inside).
        if ($request->boolean('interview_pdf') && AdmissionsVisibility::field($user, 'interview_report') && InterviewReportPdf::hasContent($candidature)) {
            try {
                app(InterviewReportPdf::class)->archive($candidature, $user);
            } catch (PdfRenderingFailed $e) {
                report($e);

                return back()->with('status', 'Entretien enregistré, mais son PDF n\'a pas pu être produit : enregistrez à nouveau dans un instant.');
            }

            return back()->with('status', 'Entretien enregistré : compte rendu PDF archivé.');
        }

        return back()->with('status', 'Candidature enregistrée.');
    }

    public function destroy(Request $request, Candidature $candidature): RedirectResponse
    {
        self::authorizeOn(self::user($request), Permissions::CANDIDATURES_DELETE, $candidature);
        $candidature->delete();

        return to_route('admissions.candidatures.index')->with('status', 'Candidature mise à la corbeille.');
    }

    public function restore(Request $request, Candidature $candidature, AdmissionsRestorer $restorer): RedirectResponse
    {
        self::authorizeOn(self::user($request), Permissions::CANDIDATURES_DELETE, $candidature);
        $restorer->candidature($candidature->id);

        return to_route('admissions.candidatures.show', $candidature)->with('status', 'Candidature restaurée.');
    }

    public static function authorizeOn(User $user, string $permission, Candidature $candidature): void
    {
        if (! AdmissionsVisibility::allows($user, $permission, $candidature)) {
            abort(403);
        }
    }

    public static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * Select options of the candidature forms.
     *
     * @return array<string, mixed>
     */
    public static function options(?Candidature $candidature): array
    {
        $items = fn (ReferenceList $list) => ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();

        return [
            'statuses' => CandidatureStatus::options(),
            'contract_types' => ContractType::options(),
            'pathways' => Pathway::options(),
            'refusal_reasons' => $items(ReferenceList::CandidatureRefusalReason),
            'das' => $items(ReferenceList::Das),
            'origins' => $items(ReferenceList::ContactOrigin),
            'education_levels' => $items(ReferenceList::EducationLevel),
            'situations' => $items(ReferenceList::ProfessionalSituation),
            'funding_types' => $items(ReferenceList::FundingType),
            // Situation at entry: active values of the Région lists (and the ones the candidature holds).
            'region' => EntrySituation::options($candidature),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->values()->all(),
            'training_options' => array_map(fn (TrainingData $t) => ['value' => $t->id, 'label' => $t->title, 'rncp_code' => $t->rncp_code, 'das_id' => $t->das_id], app(Trainings::class)->options()),
            'sessions' => $candidature?->training_id !== null ? Admission::sessionOptions($candidature->training_id, $candidature->das_id) : [],
        ];
    }
}
