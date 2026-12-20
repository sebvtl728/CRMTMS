<?php

namespace App\Modules\Catalogue;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Assistant\TrainingAssistant;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Exports\ExportCell;
use App\Modules\Core\Exports\XlsxExporter;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * « Catalogue » screens: list with filters (read by every CRM role), create
 * / edit form, activation (catalogue.manage), deletion (catalogue.delete),
 * Excel export.
 */
class TrainingController extends Controller
{
    public const IN_USE_MESSAGE = 'Cette formation est utilisée (opportunités, devis, sessions) : désactivez-la plutôt.';

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = TrainingListQuery::filters($request->query());
        $export = new TrainingExport;

        return Inertia::render('catalogue/index', [
            'trainings' => TrainingListQuery::build($filters)->with(TrainingExport::relations())->paginate(25)->withQueryString()
                ->through(fn (Training $t) => self::row($t, $export)),
            'filters' => $filters,
            'options' => TrainingListQuery::options(),
            'can' => ['manage' => $user->can(Permissions::MANAGE), 'delete' => $user->can(Permissions::DELETE), 'export' => $user->can(Permissions::EXPORT)],
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * The training page: its data, its brochures and the blocks other
     * modules add (TrainingBlocks: « Sessions »); « Modifier » stays an action.
     */
    public function show(Request $request, Training $training): Response
    {
        $user = $this->user($request);
        $training->load(['das', 'fundingModes']);
        $brochures = app(Brochures::class)->forTrainingPage($training);
        $modalityIds = $training->modules()->whereNotNull('modality_id')->pluck('modality_id')->unique()->all();

        return Inertia::render('catalogue/show', [
            'training' => [
                ...self::row($training, new TrainingExport),
                'rncp_code' => $training->rncp_code,
                'rs_code' => $training->rs_code,
                'centre_hours' => ExportCell::display((new TrainingExport)->value($training, 'centre_hours')),
                'company_hours' => ExportCell::display((new TrainingExport)->value($training, 'company_hours')),
                'bpf_objective' => $training->bpf_objective?->label(),
                'nsf' => Nsf::display($training->nsf_code),
                'competences_count' => Competences::count($training->competences),
                'updated_on' => TrainingProgramme::updatedOn($training)->toDateString(),
                'custom_fields' => TrainingCustomFields::display($training),
                'modalities' => ReferenceItem::query()->withTrashed()->whereKey($modalityIds)->orderBy('position')->orderBy('label')->pluck('label')->values()->all(),
            ],
            'brochures' => $brochures,
            'blocks' => TrainingBlocks::for($training, $user),
            'can' => ['manage' => $user->can(Permissions::MANAGE), 'brochures' => $user->can(Permissions::VIEW)],
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * The programme of the training as a PDF, from its current sheet.
     */
    public function programme(Training $training, TrainingProgramme $programme): HttpResponse
    {
        return response($programme->pdf($training), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.TrainingProgramme::fileName($training).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Training::class);

        return Inertia::render('catalogue/form', [
            'training' => null,
            'options' => self::formOptions(null),
            'custom_fields' => TrainingCustomFields::form(),
            'assistant' => self::assistant(),
        ]);
    }

    public function store(TrainingRequest $request): RedirectResponse
    {
        Gate::authorize('create', Training::class);

        $validated = $request->validated();
        $funding = array_values($validated['funding_mode_ids'] ?? []);
        unset($validated['funding_mode_ids']);

        $modules = array_key_exists('modules', $validated) ? array_values($validated['modules'] ?? []) : null;
        unset($validated['modules']);
        if (array_key_exists('competences_text', $validated)) {
            $validated['competences'] = Competences::parse((string) ($validated['competences_text'] ?? ''));
            unset($validated['competences_text']);
        }

        $validated['custom_values'] = TrainingCustomFields::apply(null, (array) ($validated['custom_values'] ?? []));

        DB::transaction(function () use ($validated, $funding, $modules): void {
            $training = Training::query()->create($validated);
            $training->syncFundingModes($funding);
            if ($modules !== null) {
                TrainingModules::sync($training, $modules);
            }
        });

        return to_route('catalogue.index')->with('status', 'Formation créée.');
    }

    public function edit(Request $request, Training $training): Response
    {
        Gate::authorize('update', $training);

        return Inertia::render('catalogue/form', [
            'training' => [
                'id' => $training->id,
                'code' => $training->code,
                'title' => $training->title,
                'das_id' => $training->das_id,
                'duration_hours' => $training->duration_hours,
                'duration_days' => $training->duration_days,
                'centre_hours' => $training->centre_hours,
                'company_hours' => $training->company_hours,
                'audience' => $training->audience,
                'prerequisites' => $training->prerequisites,
                'price_company' => $training->price_company,
                'price_individual' => $training->price_individual,
                'is_active' => $training->is_active,
                'follow_up_booklet' => $training->follow_up_booklet,
                'positioning_test' => $training->positioning_test,
                'asks_region_data' => $training->asks_region_data,
                'description' => $training->description,
                'objectives' => $training->objectives ?? [],
                'methods' => $training->methods,
                'evaluation' => $training->evaluation,
                'sanction' => $training->sanction,
                'accessibility' => $training->accessibility,
                'access_terms' => $training->access_terms,
                'rncp_code' => $training->rncp_code,
                'rs_code' => $training->rs_code,
                'bpf_objective' => $training->bpf_objective?->value,
                'competences_text' => Competences::toText($training->competences),
                'nsf_code' => $training->nsf_code,
                'results' => $training->results,
                'modules' => app(Trainings::class)->modules($training->id),
                'modules_hours' => TrainingModules::hours($training),
                'modules_gap' => TrainingModules::gap($training),
                'funding_mode_ids' => $training->fundingModes()->pluck('reference_items.id')->all(),
                'custom_values' => (object) ($training->custom_values ?? []),
            ],
            'options' => self::formOptions($training),
            'custom_fields' => TrainingCustomFields::form(),
            'assistant' => self::assistant(),
            'brochures' => app(Brochures::class)->forTrainingPage($training),
            'can' => ['brochures' => $this->user($request)->can(Permissions::VIEW), 'manage' => $this->user($request)->can(Permissions::MANAGE)],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(TrainingRequest $request, Training $training): RedirectResponse
    {
        Gate::authorize('update', $training);

        $validated = $request->validated();
        $funding = array_key_exists('funding_mode_ids', $validated) ? array_values($validated['funding_mode_ids'] ?? []) : null;
        unset($validated['funding_mode_ids']);

        $modules = array_key_exists('modules', $validated) ? array_values($validated['modules'] ?? []) : null;
        unset($validated['modules']);
        if (array_key_exists('competences_text', $validated)) {
            $validated['competences'] = Competences::parse((string) ($validated['competences_text'] ?? ''));
            unset($validated['competences_text']);
        }

        if (array_key_exists('custom_values', $validated)) {
            $validated['custom_values'] = TrainingCustomFields::apply($training, (array) ($validated['custom_values'] ?? []));
        }

        DB::transaction(function () use ($training, $validated, $funding, $modules): void {
            $training->update($validated);
            if ($modules !== null) {
                TrainingModules::sync($training, $modules);
            }
            if ($funding !== null) {
                $training->syncFundingModes($funding);
            }
        });

        return to_route('catalogue.index')->with('status', 'Formation enregistrée.');
    }

    /**
     * An independent, inactive copy (TrainingDuplicator), opened for
     * checking before it is activated.
     */
    /** What a pasted competence grid holds, before saving. */
    public function competencesPreview(Request $request): JsonResponse
    {
        $request->validate(['competences_text' => ['nullable', 'string', 'max:300000']]);

        return response()->json(Competences::preview((string) $request->input('competences_text')));
    }

    public function duplicate(Training $training, TrainingDuplicator $duplicator): RedirectResponse
    {
        Gate::authorize('create', Training::class);

        $copy = $duplicator->duplicate($training);

        return to_route('catalogue.edit', $copy)->with('status', 'Formation dupliquée : vérifiez-la puis activez-la.');
    }

    public function toggle(Training $training): RedirectResponse
    {
        Gate::authorize('update', $training);

        $training->update(['is_active' => ! $training->is_active]);

        return back()->with('status', $training->is_active ? 'Formation activée.' : 'Formation désactivée.');
    }

    /**
     * A training used elsewhere (opportunities, quotes: TrainingUsage) is
     * never deleted, only deactivated.
     */
    public function destroy(Training $training): RedirectResponse
    {
        Gate::authorize('delete', $training);

        if (TrainingUsage::isUsed($training->id)) {
            throw ValidationException::withMessages(['training' => self::IN_USE_MESSAGE]);
        }

        DB::transaction(fn () => $training->delete());

        return to_route('catalogue.index')->with('status', 'Formation supprimée.');
    }

    /**
     * Excel export (crm.export): the filters and sort of the list, the
     * columns asked among those offered. Audited with the filters and the
     * row count, never the content.
     */
    public function export(Request $request, XlsxExporter $exporter, AuditRecorder $audit): StreamedResponse
    {
        $resource = new TrainingExport;
        $filters = TrainingListQuery::filters($request->query());
        $columns = self::columns($request, $resource);

        /** @var Builder<Model> $query */
        $query = TrainingListQuery::build($filters);
        $rows = $exporter->count($query);

        $audit->export('catalogue.trainings', [
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            'columns' => $columns,
            'rows' => $rows,
        ]);

        return $exporter->export($query, $resource, $this->user($request), $columns, $resource->fileName().'-'.now()->format('Ymd-Hi').'.xlsx', $rows);
    }

    /**
     * A list row: the export cells as French text (« 1 250,50 », « 14,5 »).
     *
     * @return array<string, mixed>
     */
    private static function row(Training $training, TrainingExport $export): array
    {
        $text = fn (string $column) => ExportCell::display($export->value($training, $column));

        return [
            'id' => $training->id,
            'code' => $training->code,
            'title' => $training->title,
            'das' => $training->das?->label,
            'duration_hours' => $text('duration_hours'),
            'duration_days' => $text('duration_days'),
            'price_company' => $text('price_company'),
            'price_individual' => $text('price_individual'),
            'funding_modes' => $training->fundingModes->pluck('label')->values()->all(),
            'is_active' => $training->is_active,
        ];
    }

    /**
     * @return list<string>
     */
    private static function columns(Request $request, TrainingExport $export): array
    {
        $asked = $request->query('columns');

        if ($asked === null || $asked === [] || $asked === '') {
            return $export->defaults();
        }

        $known = array_keys($export->columns());
        if (! is_array($asked) || array_filter($asked, fn ($c) => ! is_string($c) || ! in_array($c, $known, true)) !== []) {
            throw ValidationException::withMessages(['columns' => 'Colonne inconnue.']);
        }

        // The order the user chose, no duplicates.
        return array_values(array_unique($asked));
    }

    /**
     * @return array<string, list<array{value: string, label: string}>>
     */
    private static function formOptions(?Training $current): array
    {
        return [
            'das' => TrainingListQuery::reference(ReferenceList::Das, array_filter([$current?->das_id])),
            'funding_mode' => TrainingListQuery::reference(ReferenceList::FundingMode, $current?->fundingModes()->pluck('reference_items.id')->all() ?? []),
            'bpf_objective' => BpfObjective::options(),
            'nsf' => Nsf::options(),
            'modality' => TrainingListQuery::reference(ReferenceList::TrainingModality, $current?->modules()->whereNotNull('modality_id')->pluck('modality_id')->all() ?? []),
            'module_family' => TrainingListQuery::reference(ReferenceList::ModuleFamily, $current?->modules()->whereNotNull('family_id')->pluck('family_id')->all() ?? []),
        ];
    }

    /**
     * The AI assistant of the form: usable when the organisme's AI connector is active.
     *
     * @return array{configured: bool}
     */
    private static function assistant(): array
    {
        return ['configured' => app(TrainingAssistant::class)->configured()];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
