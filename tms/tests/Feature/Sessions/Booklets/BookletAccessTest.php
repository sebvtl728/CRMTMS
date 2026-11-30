<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\PermissionModel;
use App\Modules\Core\Access\Permissions as CorePermissions;
use App\Modules\Core\Access\PermissionSync;
use App\Modules\Core\Access\Role;
use App\Modules\Core\Access\RoleModel;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Planning\Seance;
use App\Modules\Sessions\Public\Paperwork;
use App\Modules\Sessions\Sessions\TrainingSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';

beforeEach(fn () => plSetUp());

/**
 * A trainee of a dossier (DAS « Métiers supports ») in a session of the
 * default training (DAS « Hôtellerie-restauration »), with a séance.
 *
 * @return array{0: Dossier, 1: Person, 2: TrainingSession, 3: Enrolment}
 */
function baTrainee(bool $booklet = true): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => $booklet])->save();
    $dossier = l2Dossier(null, $training, ['das_id' => crmItem(ReferenceList::Das, 'Métiers supports')->id]);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-09-30');
    $enrolment = l2Enrol($dossier, $session, $person);

    return [$dossier, $person, $session, $enrolment];
}

it('declares « Suivre les livrets », scoped with « Ses séances »', function () {
    expect(Permissions::BOOKLETS_MANAGE)->toBe('sessions.booklets.manage')
        ->and(CorePermissions::isScoped(Permissions::BOOKLETS_MANAGE))->toBeTrue()
        ->and(CorePermissions::allowsScope(Permissions::BOOKLETS_MANAGE, AccessScope::Trainer))->toBeTrue()
        ->and(CorePermissions::label(Permissions::BOOKLETS_MANAGE)['label'] ?? null)->toBe('Suivre les livrets')
        ->and(CorePermissions::label(Permissions::BOOKLETS_MANAGE)['group'] ?? null)->toBe('Livrets')
        ->and(Scopes::of(userWithRole(Role::Formateur), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Trainer)
        ->and(Scopes::of(userWithRole(Role::ResponsableDas), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Das)
        ->and(Scopes::of(admin(), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::All)
        ->and(userWithRole(Role::Commercial)->can(Permissions::BOOKLETS_MANAGE))->toBeFalse();
});

it('lists one parcours per dossier and person, only with a part of the booklet', function () {
    [$dossier, $person, $session] = baTrainee();
    // A second live enrolment of the same person in the dossier: still one parcours.
    l2Enrol($dossier, plSession('2026-10-01', '2026-10-30'), $person);
    // A cancelled enrolment is no parcours.
    [$cancelled, $p2] = baTrainee();
    Enrolment::query()->where('dossier_id', $cancelled->id)->update(['status' => 'cancelled']);

    $rows = BookletAccess::parcours(admin())->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->dossier_id)->toBe($dossier->id)
        ->and($rows[0]->person_id)->toBe($person->id)
        ->and(BookletAccess::allows(admin(), $cancelled->id, $p2->id))->toBeFalse()
        ->and(BookletAccess::allows(admin(), $dossier->id, (string) Str::uuid()))->toBeFalse()
        ->and(BookletAccess::allows(admin(), 'nope', $person->id))->toBeFalse();
});

it('needs the booklet switch of the training or an alternance contract', function () {
    [$dossier, $person] = baTrainee(booklet: false);
    expect(BookletAccess::allows(admin(), $dossier->id, $person->id))->toBeFalse();

    Paperwork::registerAlternanceDossiers(fn () => Dossier::query()->whereKey($dossier->id)->select('id')->toBase());
    expect(BookletAccess::allows(admin(), $dossier->id, $person->id))->toBeTrue();
});

it('reaches « Ses fiches » by the responsible or the creator of the dossier', function () {
    [$dossier, $person] = baTrainee();
    $mine = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]);
    $other = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]);
    expect(BookletAccess::allows($mine, $dossier->id, $person->id))->toBeFalse();

    Dossier::query()->whereKey($dossier->id)->update(['responsible_user_id' => $mine->id]);
    expect(BookletAccess::allows($mine, $dossier->id, $person->id))->toBeTrue()
        ->and(BookletAccess::allows($other, $dossier->id, $person->id))->toBeFalse();

    Dossier::query()->whereKey($dossier->id)->update(['responsible_user_id' => null, 'created_by' => $other->id]);
    expect(BookletAccess::allows($other, $dossier->id, $person->id))->toBeTrue();
});

it('reaches « Ses DAS » by the DAS of the session, not of the dossier', function () {
    [$dossier, $person] = baTrainee();
    $session = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Das]);
    followDas($session, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));
    $ofDossier = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Das]);
    followDas($ofDossier, crmItem(ReferenceList::Das, 'Métiers supports'));

    expect(BookletAccess::allows($session, $dossier->id, $person->id))->toBeTrue()
        ->and(BookletAccess::allows($ofDossier, $dossier->id, $person->id))->toBeFalse();
});

it('reaches « Ses séances » by a séance of the user\'s trainer in a session of the parcours', function () {
    [$dossier, $person, $session] = baTrainee();
    $user = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Trainer]);
    $trainer = plTrainer('Cauret');
    $trainer->update(['user_id' => $user->id]);
    expect(BookletAccess::allows($user, $dossier->id, $person->id))->toBeFalse();

    plSeance(plModule($session), '2026-09-10', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    expect(BookletAccess::allows($user, $dossier->id, $person->id))->toBeTrue()
        ->and(BookletAccess::parcours($user)->get())->toHaveCount(1)
        ->and(BookletAccess::allows(userWithPermissions([Permissions::SESSIONS_VIEW]), $dossier->id, $person->id))->toBeFalse();
});

it('ignores a cancelled séance of the trainer, as the apprenticeship booklet does', function () {
    [$dossier, $person, $session] = baTrainee();
    $user = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Trainer]);
    $trainer = plTrainer('Cauret');
    $trainer->update(['user_id' => $user->id]);
    $seance = plSeance(plModule($session), '2026-09-10', '09:00', '12:00', ['trainer_id' => $trainer->id]);
    Seance::query()->whereKey($seance->id)->update(['status' => Seance::CANCELLED]);

    expect(BookletAccess::allows($user, $dossier->id, $person->id))->toBeFalse()
        ->and(BookletAccess::parcours($user)->get())->toHaveCount(0);
});

it('copies admissions.booklet.manage and its scope into the new right, and the sync grants nothing more', function () {
    $tenant = tenant();
    $migration = require database_path('migrations/2027_02_04_000003_grant_follow_up_booklets_right.php');
    $das = RoleModel::query()->where('name', Role::ResponsableDas->value)->sole();
    $commercial = RoleModel::query()->where('name', Role::Commercial->value)->sole();
    // As before the migration: the old right (retired since), no new right, an administrator gave the old one to the commercial role on « Ses fiches ».
    PermissionModel::findOrCreate('admissions.booklet.manage', 'web');
    foreach ([Role::AdminOrganisme, Role::ResponsableDas, Role::ChargeRelations, Role::Assistant, Role::Formateur] as $holder) {
        RoleModel::query()->where('name', $holder->value)->sole()->givePermissionTo('admissions.booklet.manage');
    }
    DB::table(Scopes::TABLE)->insert(['tenant_id' => $tenant->id, 'role_id' => RoleModel::query()->where('name', Role::Formateur->value)->sole()->id, 'permission' => 'admissions.booklet.manage', 'scope' => 'trainer']);
    foreach (RoleModel::all() as $role) {
        $role->revokePermissionTo(Permissions::BOOKLETS_MANAGE);
    }
    DB::table(Scopes::TABLE)->where('permission', Permissions::BOOKLETS_MANAGE)->delete();
    DB::table(PermissionSync::TABLE)->where('permission', Permissions::BOOKLETS_MANAGE)->delete();
    $commercial->givePermissionTo('admissions.booklet.manage');
    DB::table(Scopes::TABLE)->insert(['tenant_id' => $tenant->id, 'role_id' => $commercial->id, 'permission' => 'admissions.booklet.manage', 'scope' => 'own']);
    // And removed it from the Responsable DAS.
    $das->revokePermissionTo('admissions.booklet.manage');

    $migration->up();
    PermissionSync::run();
    $snapshot = fn () => [
        DB::table('role_has_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toArray(),
        DB::table(Scopes::TABLE)->orderBy('role_id')->orderBy('permission')->get(['role_id', 'permission', 'scope'])->toArray(),
        DB::table(PermissionSync::TABLE)->count(),
    ];
    $once = $snapshot();
    // Twice: nothing changes.
    $migration->up();
    expect($snapshot())->toEqual($once);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Scopes::forget();

    $holders = RoleModel::query()->with('permissions')->get()
        ->filter(fn (RoleModel $r) => $r->permissions->contains('name', Permissions::BOOKLETS_MANAGE))->pluck('name')->sort()->values()->all();
    $old = RoleModel::query()->with('permissions')->get()
        ->filter(fn (RoleModel $r) => $r->permissions->contains('name', 'admissions.booklet.manage'))->pluck('name')->sort()->values()->all();
    expect($holders)->toBe($old)
        ->and($holders)->not->toContain(Role::ResponsableDas->value)
        ->and(DB::table(Scopes::TABLE)->where('role_id', $commercial->id)->where('permission', Permissions::BOOKLETS_MANAGE)->value('scope'))->toBe('own')
        ->and(Scopes::of(userWithRole(Role::Formateur), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Trainer)
        ->and(Scopes::of(userWithRole(Role::Commercial), Permissions::BOOKLETS_MANAGE))->toBe(AccessScope::Own);
});
