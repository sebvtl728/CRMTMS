<?php

namespace App\Modules\Marches\Http;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Funders;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\CommitmentState;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Money;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Marchés publics › list, form and page of a commitment (spec M1 § 8).
 * Read under marches.view and its scope, written under marches.manage
 * (routes); the writer validates in French.
 */
class CommitmentController extends Controller
{
    public function __construct(private readonly CommitmentWriter $writer) {}

    public function index(Request $request): Response
    {
        $user = self::user($request);
        $filters = array_map(fn ($v) => is_string($v) ? $v : null, $request->only(['buyer', 'type', 'state', 'das']));
        $today = self::today();

        $commitments = MarchesVisibility::commitments($user, Permissions::VIEW)
            ->when(Str::isUuid((string) ($filters['buyer'] ?? '')), fn ($q) => $q->where('buyer_organisation_id', $filters['buyer']))
            ->when(Str::isUuid((string) ($filters['type'] ?? '')), fn ($q) => $q->where('type_id', $filters['type']))
            ->when(Str::isUuid((string) ($filters['das'] ?? '')), fn ($q) => $q->where('das_id', $filters['das']))
            ->when(($filters['state'] ?? null) === CommitmentState::Upcoming->value, fn ($q) => $q->where('starts_on', '>', $today))
            ->when(($filters['state'] ?? null) === CommitmentState::Current->value, fn ($q) => $q->where('starts_on', '<=', $today)->where('ends_on', '>=', $today))
            ->when(($filters['state'] ?? null) === CommitmentState::Ended->value, fn ($q) => $q->where('ends_on', '<', $today))
            ->orderByDesc('starts_on')->orderBy('title')->limit(500)->get();

        $buyers = collect(app(Funders::class)->all());
        $names = $buyers->pluck('name', 'id')->all();
        $labels = self::labels([ReferenceList::CommitmentType, ReferenceList::Das]);
        $places = PlaceCounts::forCommitments($commitments->pluck('id')->all());

        return Inertia::render('marches/index', [
            'commitments' => $commitments->map(fn (PublicCommitment $c) => [
                'id' => $c->id,
                'type' => $labels[$c->type_id] ?? null,
                'reference' => $c->reference,
                'title' => $c->title,
                'buyer' => $names[$c->buyer_organisation_id] ?? null,
                'das' => $c->das_id === null ? null : ($labels[$c->das_id] ?? null),
                'starts_on' => $c->starts_on->toDateString(),
                'ends_on' => $c->ends_on->toDateString(),
                'state' => $c->state(CarbonImmutable::parse($today))->value,
                'state_label' => $c->state(CarbonImmutable::parse($today))->label(),
                'places' => $places[$c->id],
            ])->values()->all(),
            'filters' => $filters,
            'options' => [
                'buyers' => $buyers->map(fn (array $b) => ['value' => $b['id'], 'label' => $b['name']])->values()->all(),
                'types' => self::options(ReferenceList::CommitmentType),
                'das' => self::options(ReferenceList::Das),
                'states' => array_map(fn (CommitmentState $s) => ['value' => $s->value, 'label' => $s->label()], CommitmentState::cases()),
            ],
            'can' => ['manage' => $user->can(Permissions::MANAGE)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('marches/form', ['commitment' => null, 'options' => self::formOptions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $commitment = $this->writer->create($request->all(), self::user($request));

        return redirect()->route('marches.show', $commitment->id)->with('status', 'Engagement enregistré.');
    }

    public function edit(Request $request, PublicCommitment $commitment): Response
    {
        self::manageable($request, $commitment);

        return Inertia::render('marches/form', ['commitment' => self::fields($commitment), 'options' => self::formOptions()]);
    }

    public function update(Request $request, PublicCommitment $commitment): RedirectResponse
    {
        self::manageable($request, $commitment);
        $this->writer->update($commitment, $request->all(), self::user($request));

        return redirect()->route('marches.show', $commitment->id)->with('status', 'Engagement enregistré.');
    }

    public function destroy(Request $request, PublicCommitment $commitment): RedirectResponse
    {
        self::manageable($request, $commitment);
        $this->writer->delete($commitment, self::user($request));

        return redirect()->route('marches.index')->with('status', 'Engagement supprimé.');
    }

    public function saveLot(Request $request, PublicCommitment $commitment): RedirectResponse
    {
        self::manageable($request, $commitment);
        $this->writer->saveLot($commitment, $request->all(), self::user($request));

        return back()->with('status', 'Lot enregistré.');
    }

    public function destroyLot(Request $request, PublicCommitment $commitment, string $lotId): RedirectResponse
    {
        self::manageable($request, $commitment);
        $this->writer->deleteLot(self::lot($commitment, $lotId), self::user($request));

        return back()->with('status', 'Lot supprimé.');
    }

    public function show(Request $request, PublicCommitment $commitment): Response
    {
        $user = self::user($request);
        $today = CarbonImmutable::parse(self::today());
        $lots = $commitment->lots()->orderBy('position')->orderBy('number')->get();
        $lotIds = $lots->pluck('id')->all();

        $lotTrainings = CommitmentLotTraining::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'training_id'])->groupBy('lot_id');
        $trainings = app(Trainings::class)->findMany($lotTrainings->flatten()->pluck('training_id')->unique()->values()->all());
        $sessionLinks = CommitmentSessionLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'training_session_id'])->groupBy('lot_id');
        $sessions = SessionLookup::many($sessionLinks->flatten()->pluck('training_session_id')->all());
        $fundingLinks = CommitmentFundingLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'funding_id'])->groupBy('lot_id');
        $coverage = Billing::fundingCoverage($fundingLinks->flatten()->pluck('funding_id')->all());
        $numbers = Billing::numbers(array_values(array_unique(array_column($coverage, 'dossier_id'))));
        $counts = PlaceCounts::forLots($lotIds);
        $unfunded = PlaceCounts::unfundedInSessions($lotIds);
        $labels = self::labels([ReferenceList::CommitmentType, ReferenceList::Das, ReferenceList::CommitmentBillingMode, ReferenceList::PricingUnit]);

        return Inertia::render('marches/show', [
            'commitment' => [
                ...self::fields($commitment),
                'type' => $labels[$commitment->type_id] ?? null,
                'buyer' => app(Funders::class)->find($commitment->buyer_organisation_id)['name'] ?? null,
                'das' => $commitment->das_id === null ? null : ($labels[$commitment->das_id] ?? null),
                'billing_mode' => $commitment->billing_mode_id === null ? null : ($labels[$commitment->billing_mode_id] ?? null),
                'responsible' => $commitment->responsible_user_id === null ? null : User::query()->whereKey($commitment->responsible_user_id)->value('name'),
                'max_amount' => $commitment->maxAmountCents() === null ? null : Money::display($commitment->maxAmountCents()),
                'state' => $commitment->state($today)->value,
                'state_label' => $commitment->state($today)->label(),
                'places' => PlaceCounts::forCommitments([$commitment->id])[$commitment->id],
            ],
            'lots' => $lots->map(fn (CommitmentLot $lot) => [
                'id' => $lot->id,
                'number' => $lot->number,
                'title' => $lot->title,
                'places' => $lot->places,
                'unit_price' => $lot->unit_price === null ? null : str_replace('.', ',', (string) $lot->unit_price),
                'unit_price_label' => $lot->unitPriceCents() === null ? null : Money::display($lot->unitPriceCents()),
                'pricing_unit_id' => $lot->pricing_unit_id,
                'pricing_unit' => $lot->pricing_unit_id === null ? null : ($labels[$lot->pricing_unit_id] ?? null),
                'hours' => $lot->hours === null ? null : str_replace('.', ',', (string) $lot->hours),
                'training_ids' => ($lotTrainings[$lot->id] ?? collect())->pluck('training_id')->values()->all(),
                'covered_trainings' => ($lotTrainings[$lot->id] ?? collect())->map(fn ($t) => $trainings[$t->training_id] ?? null)->filter()
                    ->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->sortBy('title')->values()->all(),
                'counts' => $counts[$lot->id],
                'sessions' => ($sessionLinks[$lot->id] ?? collect())->map(fn ($l) => $sessions[$l->training_session_id] ?? null)->filter()
                    ->map(fn (array $s) => [
                        'id' => $s['id'], 'label' => $s['label'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'],
                        'unfunded' => $unfunded[$lot->id][$s['id']] ?? 0,
                    ])->sortBy('starts_on')->values()->all(),
                'fundings' => ($fundingLinks[$lot->id] ?? collect())->map(fn ($l) => isset($coverage[$l->funding_id]) ? [
                    'id' => $l->funding_id,
                    'dossier_id' => $coverage[$l->funding_id]['dossier_id'],
                    'dossier_number' => $numbers[$coverage[$l->funding_id]['dossier_id']]['number'] ?? null,
                    'status' => $coverage[$l->funding_id]['status'],
                    'funder_changed' => $coverage[$l->funding_id]['funder_organisation_id'] !== $commitment->buyer_organisation_id,
                    'trainees' => count($coverage[$l->funding_id]['enrolments']),
                ] : null)->filter()->sortBy('dossier_number')->values()->all(),
            ])->values()->all(),
            'options' => [
                'pricing_units' => self::options(ReferenceList::PricingUnit),
                'training_choices' => array_map(fn ($t) => ['value' => $t->id, 'label' => $t->title], app(Trainings::class)->options()),
            ],
            'can' => ['manage' => $user->can(Permissions::MANAGE) && MarchesVisibility::allows($user, Permissions::MANAGE, $commitment)],
        ]);
    }

    /** @return array<string, mixed> */
    private static function fields(PublicCommitment $c): array
    {
        return [
            'id' => $c->id,
            'type_id' => $c->type_id,
            'buyer_organisation_id' => $c->buyer_organisation_id,
            'reference' => $c->reference,
            'title' => $c->title,
            'das_id' => $c->das_id,
            'starts_on' => $c->starts_on->toDateString(),
            'ends_on' => $c->ends_on->toDateString(),
            'max_amount_input' => $c->max_amount === null ? null : str_replace('.', ',', (string) $c->max_amount),
            'billing_mode_id' => $c->billing_mode_id,
            'responsible_user_id' => $c->responsible_user_id,
            'notes' => $c->notes,
        ];
    }

    /** @return array<string, mixed> */
    private static function formOptions(): array
    {
        return [
            'types' => self::options(ReferenceList::CommitmentType),
            'buyers' => array_map(fn (array $b) => ['value' => $b['id'], 'label' => $b['name']], app(Funders::class)->all()),
            'das' => self::options(ReferenceList::Das),
            'billing_modes' => self::options(ReferenceList::CommitmentBillingMode),
            'users' => User::query()->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->all(),
        ];
    }

    /** The user's marches.manage scope reaches $commitment, else 403. */
    public static function manageable(Request $request, PublicCommitment $commitment): void
    {
        abort_unless(MarchesVisibility::allows(self::user($request), Permissions::MANAGE, $commitment), 403);
    }

    public static function lot(PublicCommitment $commitment, string $lotId): CommitmentLot
    {
        abort_unless(Str::isUuid($lotId), 404);

        return $commitment->lots()->whereKey($lotId)->firstOrFail();
    }

    private static function today(): string
    {
        return CarbonImmutable::now('Europe/Paris')->toDateString();
    }

    /** @return list<array{value: string, label: string}> */
    private static function options(ReferenceList $list): array
    {
        return ReferenceItem::options($list)->map(fn (ReferenceItem $i) => ['value' => $i->id, 'label' => $i->label])->values()->all();
    }

    /**
     * id => label of these lists, inactive and deleted items included.
     *
     * @param  list<ReferenceList>  $lists
     * @return array<string, string>
     */
    private static function labels(array $lists): array
    {
        return ReferenceItem::withTrashed()->whereIn('list', array_map(fn (ReferenceList $l) => $l->value, $lists))->pluck('label', 'id')->all();
    }

    public static function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
