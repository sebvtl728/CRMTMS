<?php

use App\Modules\Catalogue\Training;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Audit\AuditLog;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Users\User;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\SessionWriter;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    SessionsServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
});

/**
 * @param  array<string, AccessScope|null>  $grants  permission => scope (null: no scope row, « all »)
 */
function sexpUser(array $grants): User
{
    $user = userWithPermissions(array_keys($grants));
    $role = $user->roles()->firstOrFail();
    foreach ($grants as $permission => $scope) {
        if ($scope !== null) {
            DB::table(Scopes::TABLE)->insert(['tenant_id' => tenant()->id, 'role_id' => $role->id, 'permission' => $permission, 'scope' => $scope->value]);
        }
    }
    Scopes::forget();

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function sexpSession(string $title, array $attributes = [], string $das = 'Hôtellerie-restauration'): TrainingSession
{
    $training = Training::query()->create(['title' => $title, 'das_id' => crmItem(ReferenceList::Das, $das)->id, 'duration_hours' => '21.00']);

    return app(SessionWriter::class)->create([
        'training_id' => $training->id, 'kind' => 'inter', 'organisation_id' => null,
        'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09', 'planned_hours' => '',
        'location_kind' => 'address', 'location_text' => '12 rue des Écoles, 69001 Lyon',
        'capacity' => 10, 'responsible_user_id' => null, 'status' => 'planned', 'notes' => null,
        ...$attributes,
    ]);
}

it('exports the sessions list as a French CSV, with the list filters', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Europe/Paris'));
    $this->actingAs(admin(twoFactor: true));
    $haccp = sexpSession('HACCP 3 jours');
    $excel = sexpSession('Excel débutant', ['starts_on' => '2027-01-11', 'ends_on' => '2027-01-11'], 'Métiers supports');

    $response = $this->get('/sessions/export')->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/csv');
    $csv = $response->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    $lines = explode("\r\n", trim(substr($csv, 3)));
    expect($lines[0])->toBe('Numéro;Formation;Intitulé;DAS;Type;Modalité;Entreprise;Début;Fin;"Heures prévues";Lieu;Places;Inscrits;Responsable;État')
        ->and($lines)->toHaveCount(3)
        ->and($csv)->toContain("{$haccp->number};\"HACCP 3 jours\"")
        ->and($csv)->toContain(';Hôtellerie-restauration;Inter;')
        ->and($csv)->toContain(';07/12/2026;09/12/2026;')
        ->and($csv)->toContain('"12 rue des Écoles, 69001 Lyon";10;0;')->and($csv)->toContain(';Planifiée')
        ->and(AuditLog::query()->where('event', 'export.run')->latest('id')->first()?->new_values['export'] ?? null)->toBe('sessions.sessions');

    // Same filters as the list: the DAS, the search.
    $csv = $this->get('/sessions/export?das='.crmItem(ReferenceList::Das, 'Métiers supports')->id)->streamedContent();
    expect($csv)->toContain($excel->number)->not->toContain($haccp->number);
    $csv = $this->get('/sessions/export?q=haccp')->streamedContent();
    expect($csv)->toContain($haccp->number)->not->toContain($excel->number);
});

it('exports only the sessions of the user scope, and needs crm.export', function () {
    $me = sexpUser([Permissions::SESSIONS_VIEW => AccessScope::Own, 'crm.export' => null]);
    $mine = sexpSession('HACCP 3 jours', ['responsible_user_id' => $me->id]);
    $other = sexpSession('Excel débutant');
    DB::table('training_sessions')->update(['created_by' => null]);
    $this->actingAs($me);

    $csv = $this->get('/sessions/export')->assertOk()->streamedContent();
    expect($csv)->toContain($mine->number)->not->toContain($other->number);
    $this->get('/sessions?vue=liste')->assertInertia(fn (Assert $page) => $page->where('can.export', true));
    $this->actingAs(sexpUser([Permissions::SESSIONS_VIEW => null]))->get('/sessions?vue=liste')->assertInertia(fn (Assert $page) => $page->where('can.export', false));

    $this->actingAs(sexpUser([Permissions::SESSIONS_VIEW => null]))->get('/sessions/export')->assertForbidden();
    $this->actingAs(sexpUser(['crm.export' => null]))->get('/sessions/export')->assertForbidden();
});

it('checks the export first, without journaling it', function () {
    $this->actingAs(admin(twoFactor: true));
    sexpSession('HACCP 3 jours');

    $this->getJson('/sessions/export/check')->assertOk()
        ->assertJson(['rows' => 1, 'allowed' => true, 'message' => null]);
    expect(AuditLog::query()->where('event', 'export.run')->count())->toBe(0);
});

it('reads the labels of a chunk in grouped queries, not one per session', function () {
    $this->actingAs(admin(twoFactor: true));
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/sessions/export')->assertOk()->streamedContent();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    sexpSession('Formation 1');
    $queries(); // warm the permissions cache
    $few = $queries();
    foreach (range(2, 7) as $i) {
        sexpSession("Formation {$i}", ['responsible_user_id' => userWithPermissions([])->id]);
    }

    $queries(); // creating users reloads the permissions cache once
    expect($queries())->toBe($few);
});
