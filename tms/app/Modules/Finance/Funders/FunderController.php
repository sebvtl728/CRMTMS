<?php

namespace App\Modules\Finance\Funders;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use App\Modules\Crm\Public\Funders;
use App\Modules\Finance\Invoices\Invoice;
use App\Modules\Finance\Invoices\InvoiceStatus;
use App\Modules\Finance\Payments\Balances;
use App\Modules\Finance\Permissions;
use App\Modules\Sessions\Public\Billing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Finance › Financeurs (spec 2026-11-30): the directory of the funders
 * (entreprise fiches with a funder type, Crm\Public\Funders), what each
 * owes, its billing rules; adding from the catalogue or an existing fiche.
 */
final class FunderController extends Controller
{
    /** Rows per page of the list. */
    public const PER_PAGE = 50;

    /** Invoices shown on the page of a funder. */
    public const INVOICES = 200;

    public function __construct(private readonly Funders $funders) {}

    public function index(Request $request): Response
    {
        $user = self::user($request);
        $filters = self::filters($request);
        $all = $this->funders->all();
        $ids = array_column($all, 'id');
        $balances = FunderBalances::of($ids);
        $agreed = Billing::agreedByFunders($ids);

        $needle = $filters['q'] === null ? null : Funders::comparable($filters['q']);
        $rows = [];
        foreach ($all as $funder) {
            $balance = $balances[$funder['id']] ?? FunderBalances::none();
            if ($needle !== null && ! str_contains(Funders::comparable($funder['name']), $needle) && ! str_contains((string) $funder['siret'], $needle)) {
                continue;
            }
            if ($filters['type'] !== null && ! in_array($filters['type'], array_column($funder['types'], 'id'), true)) {
                continue;
            }
            if ($filters['open'] && $balance['remaining_cents'] <= 0) {
                continue;
            }
            $rows[] = [
                'id' => $funder['id'],
                'name' => $funder['name'],
                'types' => array_column($funder['types'], 'label'),
                'agreed_cents' => $agreed[$funder['id']]['agreed_cents'] ?? 0,
                ...$balance,
            ];
        }

        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($filters['page'], $lastPage);
        $canManage = $user->can(Permissions::FUNDERS_MANAGE);

        return Inertia::render('finance/funders/index', [
            'rows' => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'totals' => [
                'billed_cents' => array_sum(array_column($rows, 'billed_cents')),
                'remaining_cents' => array_sum(array_column($rows, 'remaining_cents')),
                'overdue_cents' => array_sum(array_column($rows, 'overdue_cents')),
            ],
            'pagination' => ['page' => $page, 'last_page' => $lastPage, 'total' => $total],
            'filters' => [...$filters, 'page' => $page],
            'types' => array_map(fn (array $t) => ['value' => $t['id'], 'label' => $t['label'], 'kind' => $t['kind']], $this->funders->types()),
            'catalogue' => $canManage ? [
                'groups' => array_map(fn (string $key, string $label) => ['key' => $key, 'label' => $label], array_keys(FunderCatalogue::GROUPS), FunderCatalogue::GROUPS),
                'entries' => array_map(fn (array $e) => ['key' => $e['key'], 'name' => $e['name'], 'group' => $e['group'], 'present' => $e['present'] !== null],
                    app(FunderCatalogue::class)->withPresence($all)),
            ] : null,
            'can' => ['manage' => $canManage],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function show(Request $request, string $organisationId): Response
    {
        $user = self::user($request);
        $funder = $this->funder($organisationId);
        $profile = FunderProfiles::of($funder['id']);
        $agreed = Billing::agreedByFunders([$funder['id']])[$funder['id']] ?? ['agreed_cents' => 0, 'dossier_count' => 0];

        $invoices = Invoice::query()
            ->where('recipient_type', 'organisation')->where('recipient_id', $funder['id'])
            ->whereIn('status', InvoiceStatus::values(InvoiceStatus::ISSUED))
            ->orderByDesc('issued_on')->orderByDesc('number')->limit(self::INVOICES)
            ->get(['id', 'number', 'kind', 'status', 'issued_on', 'due_on', 'total_ttc_cents', 'dossier_id']);
        $invoiceBalances = Balances::of($invoices->pluck('id')->all());
        $numbers = Billing::numbers($invoices->pluck('dossier_id')->filter()->values()->all());

        return Inertia::render('finance/funders/show', [
            'funder' => [
                'id' => $funder['id'],
                'name' => $funder['name'],
                'siret' => $funder['siret'],
                'types' => array_column($funder['types'], 'label'),
                'can_open' => isset(app(Fiches::class)->openable($user, 'organisation', [$funder['id']])[$funder['id']]),
            ],
            'balance' => [...(FunderBalances::of([$funder['id']])[$funder['id']] ?? FunderBalances::none()), ...$agreed],
            'rules' => FunderProfiles::form($profile),
            'has_rules' => $profile !== null,
            'funding_rows' => Billing::fundingsOfFunder($funder['id']),
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->number,
                'kind' => $i->kind,
                'issued_on' => $i->issued_on?->toDateString(),
                'due_on' => $i->due_on?->toDateString(),
                'ttc_cents' => $i->total_ttc_cents,
                'remaining_cents' => $invoiceBalances[$i->id]['remaining_cents'] ?? null,
                'overdue' => $invoiceBalances[$i->id]['overdue'] ?? false,
                'dossier' => $i->dossier_id === null ? null : ['id' => $i->dossier_id, 'number' => $numbers[$i->dossier_id]['number'] ?? null],
            ])->values()->all(),
            'can' => ['manage' => $user->can(Permissions::FUNDERS_MANAGE)],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(Request $request, string $organisationId, FunderProfiles $profiles): RedirectResponse
    {
        $funder = $this->funder($organisationId);
        $profiles->save($funder['id'], $request->only(FunderProfiles::FIELDS), self::user($request));

        return back()->with('status', 'Règles de facturation enregistrées.');
    }

    /** Entreprises of the organisme for « Fiche existante » (finance.funders.manage). */
    public function lookup(Request $request, Fiches $fiches): JsonResponse
    {
        $q = $request->query('q');
        $q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $organisations = mb_strlen($q) < 2 ? [] : array_map(
            fn (array $o) => ['type' => 'organisation', 'id' => $o['id'], 'label' => $o['label'].($o['siret'] !== null ? ' · '.$o['siret'] : '')],
            $fiches->searchOrganisations($q, 10),
        );

        return response()->json(['clients' => $organisations])->header('Cache-Control', 'no-store, private');
    }

    /** « Fiche existante »: an entreprise of the CRM becomes a funder. */
    public function store(Request $request): RedirectResponse
    {
        $organisationId = (string) $request->input('organisation_id', '');
        $typeId = (string) $request->input('type_id', '');
        if (! $this->funders->markAsFunder($organisationId, $typeId)) {
            throw ValidationException::withMessages(['organisation_id' => 'Choisissez une entreprise et un type de financeur.']);
        }

        return to_route('finance.funders.show', $organisationId)->with('status', 'Financeur ajouté à l\'annuaire.');
    }

    /** « Annuaire »: the ticked funders of the catalogue. */
    public function prefill(Request $request, FunderCatalogue $catalogue): RedirectResponse
    {
        $keys = array_values(array_filter((array) $request->input('keys', []), 'is_string'));
        if ($keys === []) {
            throw ValidationException::withMessages(['keys' => FunderCatalogue::NOTHING]);
        }
        try {
            $result = $catalogue->prefill($keys, self::user($request));
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['keys' => $e->getMessage()]);
        }

        return back()->with('status', sprintf(
            '%d financeur%s ajouté%s à l\'annuaire, %d déjà présent%s.',
            $result['created'], $result['created'] > 1 ? 's' : '', $result['created'] > 1 ? 's' : '',
            $result['existing'], $result['existing'] > 1 ? 's' : '',
        ));
    }

    /**
     * @return array{id: string, name: string, siret: ?string, types: list<array{id: string, label: string, kind: string}>}
     */
    private function funder(string $organisationId): array
    {
        return $this->funders->find($organisationId) ?? throw new NotFoundHttpException;
    }

    /**
     * @return array{q: ?string, type: ?string, open: bool, page: int}
     */
    private static function filters(Request $request): array
    {
        $q = $request->query('q');

        return [
            'q' => is_string($q) && trim($q) !== '' ? mb_substr(trim($q), 0, 100) : null,
            'type' => is_string($t = $request->query('type')) && Str::isUuid($t) ? $t : null,
            'open' => $request->boolean('open'),
            'page' => max(1, (int) $request->query('page', '1')),
        ];
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
