<?php

namespace App\Modules\Admissions\InfoMeetings;

use App\Modules\Admissions\AdmissionsVisibility;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\Public\UserDas;
use Illuminate\Support\Facades\DB;

/**
 * Which DAS accept new information meetings, in
 * tenants.settings['admissions']['info_meeting_das']: the list of DAS ids
 * switched on. No list yet: every DAS is on (nothing changes before the
 * first switch); once a list exists, a DAS created later starts off.
 * A meeting already created in a DAS switched off stays usable.
 */
final class InfoMeetingDas
{
    public const SETTING = 'admissions.info_meeting_das';

    public static function enabled(string $dasId): bool
    {
        $ids = self::ids();

        return $ids === null || in_array($dasId, $ids, true);
    }

    /**
     * The DAS ids switched on, null = all.
     *
     * @return list<string>|null
     */
    public static function ids(): ?array
    {
        $ids = data_get(self::tenant()->settings ?? [], self::SETTING);

        return is_array($ids) ? array_values(array_map('strval', $ids)) : null;
    }

    public static function set(ReferenceItem $das, bool $enabled, User $by): void
    {
        DB::transaction(function () use ($das, $enabled, $by): void {
            $tenant = Tenant::query()->whereKey(app(TenantContext::class)->id())->lockForUpdate()->firstOrFail();
            $settings = $tenant->settings ?? [];
            $ids = data_get($settings, self::SETTING);
            $ids = is_array($ids) ? array_values(array_map('strval', $ids)) : self::allDasIds();
            $ids = $enabled ? array_values(array_unique([...$ids, $das->id])) : array_values(array_diff($ids, [$das->id]));
            data_set($settings, self::SETTING, $ids);
            $tenant->forceFill(['settings' => $settings])->save();
            app(AuditRecorder::class)->record(
                $enabled ? 'info_meetings.das_enabled' : 'info_meetings.das_disabled',
                $tenant, [], ['das_id' => $das->id], $by,
            );
        });
    }

    /**
     * Whether $user sees the « Infos collectives » entry: the consult right
     * and a DAS switched on within its scope; always for whoever may switch
     * a DAS back on.
     */
    public static function menu(User $user): bool
    {
        if (! $user->can(Permissions::INFO_MEETINGS_VIEW)) {
            return false;
        }
        $ids = self::ids();
        if ($ids === null || self::switches($user) !== null) {
            return true;
        }

        return match (Scopes::of($user, Permissions::INFO_MEETINGS_VIEW)) {
            null, AccessScope::Trainer => false,
            AccessScope::Das => array_intersect(UserDas::ids($user), $ids) !== [],
            AccessScope::All, AccessScope::Own => ReferenceItem::query()->where('list', ReferenceList::Das)->whereIn('id', $ids)->exists(),
        };
    }

    /**
     * The switches $user may see and turn: active DAS within the scope of
     * the « Activer les infos collectives » right, null without the right or
     * without any DAS in its scope.
     *
     * @return list<array{id: string, label: string, enabled: bool}>|null
     */
    public static function switches(User $user): ?array
    {
        if (! $user->can(Permissions::INFO_MEETINGS_ACTIVATE)) {
            return null;
        }
        $ids = self::ids();
        $switches = ReferenceItem::options(ReferenceList::Das)
            ->filter(fn (ReferenceItem $d) => AdmissionsVisibility::allowsDas($user, Permissions::INFO_MEETINGS_ACTIVATE, $d->id))
            ->map(fn (ReferenceItem $d) => ['id' => $d->id, 'label' => $d->label, 'enabled' => $ids === null || in_array($d->id, $ids, true)])
            ->values()->all();

        // No DAS to switch (none followed): no card at all.
        return $switches === [] ? null : $switches;
    }

    /** @return list<string> */
    private static function allDasIds(): array
    {
        return ReferenceItem::query()->where('list', ReferenceList::Das)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }

    private static function tenant(): Tenant
    {
        return Tenant::query()->whereKey(app(TenantContext::class)->id())->firstOrFail();
    }
}
