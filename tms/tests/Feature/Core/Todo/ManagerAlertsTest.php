<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Automation\AutomationSettings;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoDigest;
use App\Modules\Core\Todo\TodoDigestMail;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Attendance\Signing\AttendanceSignature;
use App\Modules\Sessions\Permissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Sessions/Support/lot2a.php';
require_once __DIR__.'/../../Sessions/Support/planning.php';
require_once __DIR__.'/../../Sessions/Support/attendance.php';
require_once __DIR__.'/../../Sessions/Support/signing.php';

beforeEach(function () {
    plSetUp();
    sgNow();
    Mail::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** A Responsable DAS following $das, his attendance right on « Ses DAS » as the permission sync writes it. */
function maDasManager(string $das): User
{
    $user = userWithRole(Role::ResponsableDas);
    $role = $user->roles()->firstOrFail();
    DB::table(Scopes::TABLE)->where('role_id', $role->id)->where('permission', Permissions::ATTENDANCE_MANAGE)->delete();
    foreach ([Permissions::ATTENDANCE_MANAGE, Permissions::SESSIONS_VIEW] as $permission) {
        DB::table(Scopes::TABLE)->updateOrInsert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => $permission], ['scope' => 'das']);
    }
    Scopes::forget();
    followDas($user, crmItem(ReferenceList::Das, $das));

    return $user;
}

/** A remote catch-up signed in a session of the « Hôtellerie-restauration » DAS, waiting for its confirmation. */
function maPendingCatchUp(): void
{
    $session = plSession();
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    $lea = atEnrol($session, 'Durand');
    $slot = sgOpen($session)['slot'];
    AttendanceSignature::query()->create(['slot_id' => $slot->id, 'enrolment_id' => $lea->id, 'kind' => AttendanceSignature::KIND_REMOTE, 'signed_at' => now()]);
}

function maCount(User $user, string $key): ?int
{
    return collect(TodoSources::for($user))->firstWhere('key', $key)['count'] ?? null;
}

it('lets the Responsable DAS manage the attendance of his DAS, never close a month', function () {
    expect(Permissions::defaultsFor(Role::ResponsableDas))->toContain(Permissions::ATTENDANCE_MANAGE)
        ->not->toContain(Permissions::ATTENDANCE_CLOSE)
        ->and(Permissions::defaultScopesFor(Role::ResponsableDas)[Permissions::ATTENDANCE_MANAGE] ?? null)->toBe(AccessScope::Das);
});

it('alerts the Responsable DAS of the session and the whole-organisme manager, not another DAS', function () {
    maPendingCatchUp();
    $hotellerie = maDasManager('Hôtellerie-restauration');
    $other = maDasManager('Métiers supports');

    expect(maCount($hotellerie, 'sessions.catch_ups'))->toBe(1)
        ->and(maCount($other, 'sessions.catch_ups'))->toBe(0)
        ->and(maCount(direction(), 'sessions.catch_ups'))->toBe(1)
        // « Admin (bureau) » (technical name commercial): the direction's rights, in copy of every DAS.
        ->and(maCount(userWithRole(Role::Commercial), 'sessions.catch_ups'))->toBe(1);
});

it('mails each user with something to do a morning digest, once a day, on weekdays', function () {
    maPendingCatchUp();
    $manager = maDasManager('Hôtellerie-restauration');
    $idle = maDasManager('Métiers supports');
    $gone = maDasManager('Hôtellerie-restauration');
    $gone->forceFill(['deactivated_at' => now()])->save();
    $thursday = CarbonImmutable::parse('2026-09-10', 'Europe/Paris');

    expect(app(TodoDigest::class)->run($thursday))->toBeGreaterThanOrEqual(1);

    Mail::assertSent(TodoDigestMail::class, fn (TodoDigestMail $m) => $m->hasTo($manager->email)
        && str_contains($m->text, "Rattrapages d'émargement à confirmer : 1")
        && str_contains($m->text, '/a-traiter'));
    Mail::assertNotSent(TodoDigestMail::class, fn (TodoDigestMail $m) => $m->hasTo($idle->email) || $m->hasTo($gone->email));

    $before = count(Mail::sent(TodoDigestMail::class));
    app(TodoDigest::class)->run($thursday);
    app(TodoDigest::class)->run(CarbonImmutable::parse('2026-09-12', 'Europe/Paris'));
    expect(count(Mail::sent(TodoDigestMail::class)))->toBe($before);
});

it('sends no digest when the organisme turned it off', function () {
    maPendingCatchUp();
    maDasManager('Hôtellerie-restauration');
    AutomationSettings::save(['todo_digest' => false]);

    expect(AutomationSettings::todoDigest())->toBeFalse()
        ->and(app(TodoDigest::class)->run(CarbonImmutable::parse('2026-09-10', 'Europe/Paris')))->toBe(0);
    Mail::assertNothingSent();
});
