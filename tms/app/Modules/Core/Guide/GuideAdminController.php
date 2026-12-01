<?php

namespace App\Modules\Core\Guide;

use App\Http\Controllers\Controller;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Documentation (users.manage): preview by role or user, welcome text, sending. */
class GuideAdminController extends Controller
{
    public function __construct(
        private readonly GuideController $guide,
        private readonly GuideSending $sending,
        private readonly AuditRecorder $audit,
        private readonly TenantContext $tenants,
    ) {}

    public function index(Request $request): Response
    {
        $active = User::query()->with('roles')->whereNull('deactivated_at')->orderBy('name')->get();
        $counts = $active->countBy(fn (User $u) => $u->role()?->id);

        return Inertia::render('admin/guide/index', [
            'roles' => RoleModel::query()->orderBy('label')->get()
                ->map(fn (RoleModel $r) => ['id' => $r->id, 'label' => $r->label(), 'active_users' => (int) ($counts[$r->id] ?? 0)])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'users' => $active->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role()?->label()])->values()->all(),
            'settings' => GuideSettings::get(),
            'preview' => $this->preview($request),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $values = $request->only(['welcome', 'contact']);
        DB::transaction(function () use ($values): void {
            // Row lock: two administrators saving at once do not overwrite each other.
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($this->tenants->id());
            $old = GuideSettings::get();
            GuideSettings::save($values);
            // The texts themselves stay out of the journal: only which ones changed.
            $new = GuideSettings::get();
            $changed = array_keys(array_filter($old, fn (string $v, string $k) => $v !== $new[$k], ARRAY_FILTER_USE_BOTH));
            if ($changed !== []) {
                $this->audit->record('guide.settings.updated', $tenant, [], ['changed' => $changed]);
            }
        });

        return to_route('admin.guide.index')->with('status', 'Mot d\'accueil enregistré.');
    }

    public function sendUser(Request $request, User $user): RedirectResponse
    {
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['user' => 'Ce compte est désactivé.']);
        }
        $by = $request->user();
        assert($by instanceof User);
        $this->sending->toUser($user, $by);

        return back(fallback: route('admin.guide.index'))->with('status', '1 e-mail(s) mis en file.');
    }

    public function sendRole(Request $request, RoleModel $role): RedirectResponse
    {
        $by = $request->user();
        assert($by instanceof User);
        $count = $this->sending->toRole($role, $by);
        if ($count === 0) {
            throw ValidationException::withMessages(['role' => 'Aucun utilisateur actif n\'a ce rôle.']);
        }

        return back(fallback: route('admin.guide.index'))->with('status', "{$count} e-mail(s) mis en file.");
    }

    /** @return array{document: array<string, mixed>, banner: string}|null */
    private function preview(Request $request): ?array
    {
        $roleId = $request->string('role')->toString();
        $userId = $request->string('user')->toString();
        abort_if(($roleId !== '' && ! Str::isUuid($roleId)) || ($userId !== '' && ! Str::isUuid($userId)), 404);
        if ($roleId !== '') {
            $role = RoleModel::query()->findOrFail($roleId);

            return ['document' => $this->guide->documentFor(new RoleGuideReader($role)), 'banner' => "Aperçu : documentation du rôle {$role->label()}"];
        }
        if ($userId !== '') {
            $user = User::query()->whereNull('deactivated_at')->findOrFail($userId);

            return ['document' => $this->guide->documentFor(new UserGuideReader($user)), 'banner' => "Aperçu : documentation de {$user->name}"];
        }

        return null;
    }
}
