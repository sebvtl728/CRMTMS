<?php

namespace App\Modules\Api\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Api\Calls\ApiCall;
use App\Modules\Api\Keys\ApiKey;
use App\Modules\Api\Keys\ApiKeys;
use App\Modules\Api\Public\ApiFunctions;
use App\Modules\Api\Switches\ApiSwitches;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\TenantUrl;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\Fiches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › API: the functions switched on for the organisme, the
 * access keys (secret shown once after creation), the origin of the
 * candidatures received and the last calls.
 */
class ApiAdminController extends Controller
{
    private const CALLS = 100;

    public function index(Request $request, Fiches $fiches): Response
    {
        $keys = ApiKey::query()->orderByRaw('revoked_at is not null')->orderBy('name')->get();
        $prescribers = $fiches->organisationLabels($keys->pluck('prescriber_organisation_id')->filter()->values()->all());
        $names = $keys->pluck('name', 'id');
        $labels = ApiFunctions::labels();
        $on = ApiSwitches::all();

        $calls = ApiCall::query()
            ->when($request->string('key')->isNotEmpty(), fn ($q) => $q->where('api_key_id', $request->string('key')->toString()))
            ->when(in_array($request->query('function'), ApiFunctions::KEYS, true), fn ($q) => $q->where('function', $request->query('function')))
            ->when($request->query('status') === 'erreurs', fn ($q) => $q->where('status', '>=', 400))
            ->when($request->query('status') === 'succes', fn ($q) => $q->where('status', '<', 400))
            ->latest('created_at')->limit(self::CALLS)->get();

        return Inertia::render('admin/api', [
            'base_url' => rtrim(TenantUrl::root(), '/').'/api/v1',
            'functions' => array_map(fn (string $key): array => [
                'key' => $key,
                'label' => ApiFunctions::DEFINITIONS[$key]['label'],
                'description' => ApiFunctions::DEFINITIONS[$key]['description'],
                'method' => ApiFunctions::DEFINITIONS[$key]['method'],
                'path' => ApiFunctions::DEFINITIONS[$key]['path'],
                'on' => in_array($key, $on, true),
            ], ApiFunctions::KEYS),
            'keys' => $keys->map(fn (ApiKey $k): array => [
                'id' => $k->id,
                'name' => $k->name,
                'prefix' => 'oct_'.$k->prefix,
                'functions' => $k->functions,
                'prescriber' => $k->prescriber_organisation_id !== null && isset($prescribers[$k->prescriber_organisation_id])
                    ? ['id' => $k->prescriber_organisation_id, 'label' => $prescribers[$k->prescriber_organisation_id]['label']] : null,
                'last_used_at' => $k->last_used_at?->timezone('Europe/Paris')->format('d/m/Y H:i'),
                'created_at' => $k->created_at->timezone('Europe/Paris')->format('d/m/Y'),
                'revoked_at' => $k->revoked_at?->timezone('Europe/Paris')->format('d/m/Y'),
            ])->values(),
            'calls' => $calls->map(fn (ApiCall $c): array => [
                'id' => $c->id,
                'at' => $c->created_at->timezone('Europe/Paris')->format('d/m/Y H:i:s'),
                'key_name' => $c->api_key_id === null ? null : ($names[$c->api_key_id] ?? null),
                'function_label' => $c->function === null ? null : ($labels[$c->function] ?? $c->function),
                'path' => $c->path_pattern,
                'status' => $c->status,
                'duration_ms' => $c->duration_ms,
                'items' => $c->items,
            ])->values(),
            'filters' => ['key' => $request->query('key'), 'function' => $request->query('function'), 'status' => $request->query('status')],
            'origin_id' => ApiSwitches::originId(),
            'origin_options' => ReferenceItem::options(ReferenceList::ContactOrigin)->map(fn (ReferenceItem $i): array => ['id' => $i->id, 'label' => $i->label])->values(),
            'new_secret' => $request->session()->get('api_new_secret'),
        ]);
    }

    public function updateFunction(Request $request, string $function): RedirectResponse
    {
        abort_unless(in_array($function, ApiFunctions::KEYS, true), 404);
        $data = $request->validate(['on' => ['required', 'boolean']]);
        ApiSwitches::set($function, (bool) $data['on'], $this->user($request));

        return back()->with('status', $data['on'] ? 'Fonction allumée.' : 'Fonction éteinte.');
    }

    public function updateOrigin(Request $request): RedirectResponse
    {
        $data = $request->validate(['origin_id' => ['nullable', 'uuid', Rule::exists('reference_items', 'id')->where('list', ReferenceList::ContactOrigin->value)->where('is_active', true)]]);
        ApiSwitches::setOrigin($data['origin_id'] ?? null, $this->user($request));

        return back()->with('status', 'Origine enregistrée.');
    }

    public function store(Request $request, Fiches $fiches): RedirectResponse
    {
        $data = $this->validated($request, $fiches);
        ['key' => $key, 'secret' => $secret] = ApiKeys::create($data['name'], $data['functions'], $data['prescriber_organisation_id'], $this->user($request));

        return to_route('admin.api.index')->with('api_new_secret', ['name' => $key->name, 'secret' => $secret]);
    }

    public function update(Request $request, ApiKey $apiKey, Fiches $fiches): RedirectResponse
    {
        $data = $this->validated($request, $fiches);
        ApiKeys::update($apiKey, $data['name'], $data['functions'], $data['prescriber_organisation_id'], $this->user($request));

        return back()->with('status', 'Clé enregistrée.');
    }

    public function revoke(Request $request, ApiKey $apiKey): RedirectResponse
    {
        ApiKeys::revoke($apiKey, $this->user($request));

        return back()->with('status', 'Clé révoquée.');
    }

    public function organisations(Request $request, Fiches $fiches): JsonResponse
    {
        return response()->json($fiches->searchOrganisations($request->string('q')->limit(100, '')->toString(), 10));
    }

    /** @return array{name: string, functions: list<string>, prescriber_organisation_id: string|null} */
    private function validated(Request $request, Fiches $fiches): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'functions' => ['present', 'array'],
            'functions.*' => ['string', Rule::in(ApiFunctions::KEYS)],
            'prescriber_organisation_id' => ['nullable', 'uuid'],
        ], [], ['name' => 'nom', 'prescriber_organisation_id' => 'commanditaire']);
        $prescriber = $data['prescriber_organisation_id'] ?? null;
        if ($prescriber !== null && $fiches->organisation($prescriber) === null) {
            throw ValidationException::withMessages(['prescriber_organisation_id' => "Cette entreprise n'existe pas dans le CRM."]);
        }

        return ['name' => (string) $data['name'], 'functions' => array_values($data['functions']), 'prescriber_organisation_id' => $prescriber];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
