<?php

namespace App\Modules\Core\Guide;

use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Audit\AuditRecorder;
use App\Modules\Core\Users\User;
use Illuminate\Support\Facades\DB;

/** « Envoyer la documentation »: one queued e-mail per active recipient, one audit row per call. */
final class GuideSending
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function toUser(User $to, User $by): void
    {
        DB::transaction(function () use ($to, $by): void {
            SendUserGuide::dispatch($to->id)->afterCommit();
            $this->audit->record('guide.sent', null, [], ['recipient_user_id' => $to->id], $by);
        });
    }

    /** @return int the number of e-mails queued */
    public function toRole(RoleModel $role, User $by): int
    {
        $recipients = self::activeUsersOf($role);

        DB::transaction(function () use ($recipients, $role, $by): void {
            foreach ($recipients as $user) {
                SendUserGuide::dispatch($user->id)->afterCommit();
            }
            $this->audit->record('guide.sent', null, [], ['role_id' => $role->id, 'count' => count($recipients)], $by);
        });

        return count($recipients);
    }

    /** @return list<User> active users whose role is this one (a pending invitation is not a user) */
    public static function activeUsersOf(RoleModel $role): array
    {
        return User::query()->with('roles')->whereNull('deactivated_at')->orderBy('name')->get()
            ->filter(fn (User $u) => $u->role()?->is($role) === true)->values()->all();
    }
}
