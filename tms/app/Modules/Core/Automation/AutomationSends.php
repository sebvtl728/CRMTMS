<?php

namespace App\Modules\Core\Automation;

use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The unique claim of an automatic send: called in the transaction that
 * queues it, true only for the first claim of (kind, subject, occurrence).
 */
final class AutomationSends
{
    public const CONVOCATION = 'convocation';

    public const DAY_BEFORE = 'day_before';

    public const SIGNATURE_REMINDER = 'signature_reminder';

    public const CERTIFICATE = 'certificate';

    public const CONVENTION = 'convention';

    /** The monthly link of the apprenticeship booklet (Admissions; subject = company page of the follow-up booklet once taken over). */
    public const BOOKLET = 'booklet';

    /** A reminder of a monthly booklet link (Admissions). */
    public const BOOKLET_REMINDER = 'booklet_reminder';

    /** The link of a placement page to the trainee on his last day (Sessions). */
    public const PLACEMENT_BOOKLET = 'placement_booklet';

    /** A reminder of a placement booklet link (Sessions). */
    public const PLACEMENT_BOOKLET_REMINDER = 'placement_booklet_reminder';

    /** The morning digest of « À traiter » to a user (Core, subject = user). */
    public const TODO_DIGEST = 'todo_digest';

    public static function claim(string $kind, string $subjectId, string $occurrence): bool
    {
        return DB::table('automation_sends')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => app(TenantContext::class)->id(),
            'kind' => $kind,
            'subject_id' => $subjectId,
            'occurrence' => $occurrence,
            'sent_at' => CarbonImmutable::now(),
        ]) === 1;
    }

    /**
     * A claim made elsewhere, copied with its date (a booklet taken over
     * under a new subject): true when it was not there yet.
     */
    public static function copy(string $kind, string $subjectId, string $occurrence, CarbonImmutable $sentAt): bool
    {
        return DB::table('automation_sends')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => app(TenantContext::class)->id(),
            'kind' => $kind,
            'subject_id' => $subjectId,
            'occurrence' => $occurrence,
            'sent_at' => $sentAt,
        ]) === 1;
    }

    /** Gives a claim back when its sending could not leave (the next run tries again). */
    public static function release(string $kind, string $subjectId, string $occurrence): void
    {
        DB::table('automation_sends')->where('tenant_id', app(TenantContext::class)->id())
            ->where('kind', $kind)->where('subject_id', $subjectId)->where('occurrence', $occurrence)->delete();
    }
}
