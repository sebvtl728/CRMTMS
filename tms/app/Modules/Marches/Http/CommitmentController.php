<?php

namespace App\Modules\Marches\Http;

use App\Exceptions\UserFacingHttpException;
use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Trainings;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Crm\Public\Opportunities;
use App\Modules\Marches\Alerts\CommitmentAlerts;
use App\Modules\Marches\Billing\BillingView;
use App\Modules\Marches\Commitments\CommitmentFundingLink;
use App\Modules\Marches\Commitments\CommitmentLot;
use App\Modules\Marches\Commitments\CommitmentLotTraining;
use App\Modules\Marches\Commitments\CommitmentMember;
use App\Modules\Marches\Commitments\CommitmentSessionLink;
use App\Modules\Marches\Commitments\CommitmentState;
use App\Modules\Marches\Commitments\CommitmentWriter;
use App\Modules\Marches\Commitments\PublicCommitment;
use App\Modules\Marches\Consumption\Consumption;
use App\Modules\Marches\Consumption\Labels;
use App\Modules\Marches\MarchesVisibility;
use App\Modules\Marches\Money;
use App\Modules\Marches\Orders\CommitmentOrder;
use App\Modules\Marches\Orders\OrderSessions;
use App\Modules\Marches\Orientation\LotOrientation;
use App\Modules\Marches\Permissions;
use App\Modules\Marches\Places\PlaceCounts;
use App\Modules\Marches\Region\RegionLines;
use App\Modules\Marches\Tenders\Tender;
use App\Modules\Marches\Tenders\TenderLot;
use App\Modules\Marches\Tenders\TenderMember;
use App\Modules\Sessions\Public\Billing;
use App\Modules\Sessions\Public\SessionLookup;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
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
        $filters = array_map(fn ($v) => is_string($v) ? $v : null, $request->only(['buyer', 'type', 'state', 'das', 'alerte', 'miens']));
        $alertOnly = ($filters['alerte'] ?? null) === '1';
        $today = self::today();

        $commitments = MarchesVisibility::commitments($user, Permissions::VIEW)
            ->when(Str::isUuid((string) ($filters['buyer'] ?? '')), fn ($q) => $q->where('buyer_organisation_id', $filters['buyer']))
            ->when(Str::isUuid((string) ($filters['type'] ?? '')), fn ($q) => $q->where('type_id', $filters['type']))
            ->when(Str::isUuid((string) ($filters['das'] ?? '')), fn ($q) => $q->where('das_id', $filters['das']))
            ->when(($filters['state'] ?? null) === CommitmentState::Upcoming->value, fn ($q) => $q->where('starts_on', '>', $today))
            ->when(($filters['state'] ?? null) === CommitmentState::Current->value, fn ($q) => $q->where('starts_on', '<=', $today)->where('ends_on', '>=', $today))
            ->when(($filters['state'] ?? null) === CommitmentState::Ended->value, fn ($q) => $q->where('ends_on', '<', $today))
            ->when(($filters['miens'] ?? null) === '1', fn ($q) => $q->where('responsible_user_id', $user->getKey()))
            ->orderByDesc('starts_on')->orderBy('title')
            // The alert filter applies before the limit: else it would hide commitments past the 500th.
            ->when(! $alertOnly, fn ($q) => $q->limit(500))->get();
        $alerts = CommitmentAlerts::for($commitments);
        if ($alertOnly) {
            $commitments = $commitments->filter(fn (PublicCommitment $c) => $alerts[$c->id] !== [])->take(500)->values();
        }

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
                'alerts' => count($alerts[$c->id]),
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

    /** ?tender=: the form prefilled from a won appel d'offres without commitment (422 otherwise). */
    public function create(Request $request): Response
    {
        $tenderId = $request->query('tender');

        return Inertia::render('marches/form', [
            'commitment' => null,
            'prefill' => is_string($tenderId) ? self::prefill($tenderId, self::user($request)) : null,
            'options' => self::formOptions(),
        ]);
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
        $orders = CommitmentOrder::query()->where('commitment_id', $commitment->id)->orderBy('ordered_on')->orderBy('number')->get()->groupBy('lot_id');
        // The sessions of each order (multi-session orders of « session » lots too) and the funder invoiced in place of the buyer.
        $orderSessions = OrderSessions::forOrders($orders->flatten());
        $billTo = app(Fiches::class)->organisationLabels($orders->flatten()->pluck('bill_to_organisation_id')->filter()->unique()->values()->all());
        $sessions = SessionLookup::many(array_values(array_unique([
            ...$sessionLinks->flatten()->pluck('training_session_id')->all(),
            ...array_merge([], ...array_values($orderSessions)),
        ])));
        $consumption = Consumption::forCommitments([$commitment->id])[$commitment->id];
        $orientation = LotOrientation::forLots($lotIds);
        $fundingLinks = CommitmentFundingLink::query()->whereIn('lot_id', $lotIds)->get(['lot_id', 'funding_id'])->groupBy('lot_id');
        $coverage = Billing::fundingCoverage($fundingLinks->flatten()->pluck('funding_id')->all());
        $numbers = Billing::numbers(array_values(array_unique(array_column($coverage, 'dossier_id'))));
        $counts = PlaceCounts::forLots($lotIds);
        // M6b: the trainees of each lot and the state of their Région form (never their values).
        $region = $commitment->region_export ? collect(RegionLines::forLots($lotIds))->groupBy('lot_id') : null;
        $unfunded = PlaceCounts::unfundedInSessions($lotIds);
        $labels = self::labels([ReferenceList::CommitmentType, ReferenceList::Das, ReferenceList::CommitmentBillingMode, ReferenceList::PricingUnit, ReferenceList::TenderRole]);
        // meta.unit of the pricing units of the lots (hour, place, flat): the order dialog computes its amount from it.
        $units = ReferenceItem::query()->whereKey($lots->pluck('pricing_unit_id')->filter()->unique()->values()->all())->get(['id', 'meta'])
            ->mapWithKeys(fn (ReferenceItem $i) => [$i->id => is_string(data_get($i->meta, 'unit')) ? data_get($i->meta, 'unit') : null])->all();

        return Inertia::render('marches/show', [
            'commitment' => [
                ...self::fields($commitment),
                'type' => $labels[$commitment->type_id] ?? null,
                'buyer' => app(Funders::class)->find($commitment->buyer_organisation_id)['name'] ?? null,
                'das' => $commitment->das_id === null ? null : ($labels[$commitment->das_id] ?? null),
                'billing_mode' => $commitment->billing_mode_id === null ? null : ($labels[$commitment->billing_mode_id] ?? null),
                'responsible' => $commitment->responsible_user_id === null ? null : User::query()->whereKey($commitment->responsible_user_id)->value('name'),
                'max_amount' => $commitment->maxAmountCents() === null ? null : Money::display($commitment->maxAmountCents()),
                'max_amount_cents' => $commitment->maxAmountCents(),
                // What the orders already commit (the order dialog warns beyond the maximum).
                'ordered_amount_cents' => $orders->flatten()->sum(fn (CommitmentOrder $o) => $o->amount === null ? 0 : Money::cents($o->amount)),
                'state' => $commitment->state($today)->value,
                'state_label' => $commitment->state($today)->label(),
                'places' => PlaceCounts::forCommitments([$commitment->id])[$commitment->id],
                'consumption_label' => Labels::of($consumption['commitment']),
                'own_role' => $commitment->own_role_id === null ? null : ($labels[$commitment->own_role_id] ?? null),
                'members' => array_map(fn (array $m) => ['label' => $m['label'], 'role' => $labels[$m['role_id']] ?? null, 'share' => $m['share']], self::members($commitment->id)),
                'tender' => ($tender = Tender::query()->where('commitment_id', $commitment->id)->first(['opportunity_id', 'consultation_ref'])) === null
                    ? null : ['opportunity_id' => $tender->opportunity_id, 'reference' => $tender->consultation_ref],
            ],
            'billing' => BillingView::for($commitment, $user),
            'alerts' => CommitmentAlerts::for(new Collection([$commitment]))[$commitment->id],
            'lots' => $lots->map(fn (CommitmentLot $lot) => [
                'id' => $lot->id,
                'number' => $lot->number,
                'title' => $lot->title,
                'places' => $lot->places,
                'unit_price' => $lot->unit_price === null ? null : str_replace('.', ',', (string) $lot->unit_price),
                'unit_price_label' => $lot->unitPriceCents() === null ? null : Money::display($lot->unitPriceCents()),
                'pricing_unit_id' => $lot->pricing_unit_id,
                'pricing_unit' => $lot->pricing_unit_id === null ? null : ($labels[$lot->pricing_unit_id] ?? null),
                'unit' => $lot->pricing_unit_id === null ? null : ($units[$lot->pricing_unit_id] ?? null),
                'hours' => $lot->hours === null ? null : str_replace('.', ',', (string) $lot->hours),
                // « session » lots (spec 2026-12-15): sessions planned in the lot and the cancellation fee rate.
                'sessions_planned' => $lot->sessions,
                'cancellation_rate' => $lot->cancellation_rate === null ? null : str_replace('.', ',', rtrim(rtrim((string) $lot->cancellation_rate, '0'), '.')),
                'hours_label' => $lot->hours === null ? null : CommitmentAlerts::hours(BigDecimal::of((string) $lot->hours)->multipliedBy(60)->toScale(0, RoundingMode::HALF_UP)->toInt()),
                'training_ids' => ($lotTrainings[$lot->id] ?? collect())->pluck('training_id')->values()->all(),
                'region_agora' => (bool) $lot->region_agora,
                'region_contract_number' => $lot->region_contract_number,
                'region_general_objective_id' => $lot->region_general_objective_id,
                'region_remuneration_open' => (bool) $lot->region_remuneration_open,
                'region' => $region === null ? null : ($region[$lot->id] ?? collect())->map(fn (array $l) => [
                    'enrolment_id' => $l['enrolment_id'],
                    'dossier_id' => $l['dossier_id'],
                    'name' => $l['name'],
                    'complete' => $l['complete'],
                    'missing' => count($l['errors']),
                    'messages' => array_column($l['errors'], 'message'),
                    'exported_at' => $l['exported_at'],
                ])->values()->all(),
                'covered_trainings' => ($lotTrainings[$lot->id] ?? collect())->map(fn ($t) => $trainings[$t->training_id] ?? null)->filter()
                    ->map(fn ($t) => ['id' => $t->id, 'title' => $t->title])->sortBy('title')->values()->all(),
                'counts' => $counts[$lot->id],
                'orders' => ($orders[$lot->id] ?? collect())->map(fn (CommitmentOrder $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'ordered_on' => $o->ordered_on->toDateString(),
                    'session_id' => $o->training_session_id,
                    'session_label' => $o->training_session_id === null ? null : ($sessions[$o->training_session_id]['label'] ?? null),
                    'sessions' => $o->sessions,
                    'session_ids' => $o->training_session_id === null ? ($orderSessions[$o->id] ?? []) : [],
                    'sessions_list' => array_map(fn (string $id) => ['id' => $id, 'label' => $sessions[$id]['label'] ?? null],
                        $o->training_session_id === null ? ($orderSessions[$o->id] ?? []) : []),
                    'bill_to_organisation_id' => $o->bill_to_organisation_id,
                    'bill_to_label' => $o->bill_to_organisation_id === null ? null : ($billTo[$o->bill_to_organisation_id]['label'] ?? null),
                    'sessions_label' => isset($consumption['orders'][$o->id]['sessions']) ? Labels::sessions($consumption['orders'][$o->id]['sessions']) : null,
                    'places' => $o->places,
                    'hours' => $o->hours === null ? null : str_replace('.', ',', $o->hours),
                    'amount' => $o->amount === null ? null : str_replace('.', ',', $o->amount),
                    'starts_on' => $o->starts_on?->toDateString(),
                    'ends_on' => $o->ends_on?->toDateString(),
                    'notes' => $o->notes,
                    'ordered_label' => Labels::of(['places' => $o->places, 'minutes' => $o->orderedMinutes(), 'amount_cents' => $o->amount === null ? null : Money::cents($o->amount)]),
                    'consumed_label' => Labels::of($consumption['orders'][$o->id]),
                ])->values()->all(),
                'orientation' => $orientation[$lot->id],
                'consumption' => [
                    'total_label' => Labels::of($consumption['lots'][$lot->id]['total']),
                    'planned_label' => Labels::of($consumption['lots'][$lot->id]['planned']),
                    'under_orders_label' => Labels::of($consumption['lots'][$lot->id]['under_orders']),
                    'ordered_label' => Labels::of($consumption['lots'][$lot->id]['ordered']),
                    'sessions_label' => isset($consumption['lots'][$lot->id]['sessions']) ? Labels::sessions($consumption['lots'][$lot->id]['sessions']) : null,
                    'without_order' => collect($consumption['lots'][$lot->id]['without_order'])
                        ->map(fn (int $n, string $id) => ['session_id' => $id, 'label' => $sessions[$id]['label'] ?? null, 'trainees' => $n])->values()->all(),
                ],
                'sessions' => ($sessionLinks[$lot->id] ?? collect())->map(fn ($l) => $sessions[$l->training_session_id] ?? null)->filter()
                    ->map(fn (array $s) => [
                        'id' => $s['id'], 'label' => $s['label'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'],
                        'capacity' => $s['capacity'], 'planned_hours' => $s['planned_hours'],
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
                // The pricing units of meta.unit « session »: the lot dialog then asks the sessions and the cancellation rate.
                'session_units' => ReferenceItem::query()->where('list', ReferenceList::PricingUnit->value)->whereRaw("meta->>'unit' = 'session'")->pluck('id')->all(),
                // « Facturé à » of an order: the funders of the directory (the buyer by default).
                'bill_to' => array_map(fn (array $f) => ['value' => $f['id'], 'label' => $f['name']], app(Funders::class)->all()),
                'region_objectives' => self::options(ReferenceList::RegionGeneralObjective),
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
            'own_role_id' => $c->own_role_id,
            'members' => self::members($c->id),
            'region_export' => (bool) $c->region_export,
        ];
    }

    /**
     * The other members of the groupement of a commitment, as the form edits them.
     *
     * @return list<array{organisation_id: string, label: string, role_id: string, share: ?string}>
     */
    private static function members(string $commitmentId): array
    {
        $rows = CommitmentMember::query()->where('commitment_id', $commitmentId)->orderBy('created_at')->orderBy('id')->get();
        $names = app(Fiches::class)->organisationLabels($rows->pluck('organisation_id')->all());

        return $rows->map(fn (CommitmentMember $m) => [
            'organisation_id' => $m->organisation_id, 'label' => $names[$m->organisation_id]['label'] ?? '-', 'role_id' => $m->role_id, 'share' => $m->share,
        ])->values()->all();
    }

    /**
     * The fields of a new commitment taken from a won appel d'offres (spec M3 § 3).
     *
     * @return array<string, mixed>
     */
    private static function prefill(string $tenderId, User $user): array
    {
        $tender = Str::isUuid($tenderId) ? Tender::query()->find($tenderId) : null;
        $opportunity = $tender === null ? null : app(Opportunities::class)->find($tender->opportunity_id, $user);
        abort_if($tender === null || $opportunity === null, 404);
        if ($tender->commitment_id !== null) {
            throw new UserFacingHttpException(422, CommitmentWriter::TENDER_TAKEN);
        }
        if ($opportunity['outcome'] !== 'won') {
            throw new UserFacingHttpException(422, CommitmentWriter::TENDER_NOT_WON);
        }
        $won = CommitmentWriter::wonLots($tender);
        $amounts = TenderLot::query()->where('tender_id', $tender->id)->whereIn('number', array_column($won, 'number'))->pluck('amount');
        $cents = $amounts->sum(fn ($a) => $a === null ? 0 : Money::cents((string) $a));
        $members = TenderMember::query()->where('tender_id', $tender->id)->orderBy('created_at')->orderBy('id')->get();
        $names = app(Fiches::class)->organisationLabels($members->pluck('organisation_id')->all());

        return [
            'tender_id' => $tender->id,
            'buyer_organisation_id' => $opportunity['organisation_id'],
            'reference' => $tender->consultation_ref,
            'title' => $opportunity['title'],
            'das_id' => $opportunity['das_id'],
            'responsible_user_id' => $opportunity['responsible_user_id'],
            'max_amount_input' => $cents === 0 ? null : str_replace('.', ',', (string) BigDecimal::ofUnscaledValue($cents, 2)),
            'own_role_id' => $tender->own_role_id,
            'members' => $members->map(fn (TenderMember $m) => [
                'organisation_id' => $m->organisation_id, 'label' => $names[$m->organisation_id]['label'] ?? '-', 'role_id' => $m->role_id, 'share' => $m->share,
            ])->values()->all(),
            'lots' => $won,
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
            'roles' => self::options(ReferenceList::TenderRole),
            'pricing_units' => self::options(ReferenceList::PricingUnit),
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
