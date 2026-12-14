<?php

use App\Modules\Catalogue\Training;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Access\Scopes;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Users\User;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierWriter;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\SessionsServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * « Créer une session pour ce dossier »: the session form prefilled from a
 * line of the dossier (server side), then back to the dossier with the
 * enrolment dialog on the new session.
 */

beforeEach(function () {
    inTenant();
    CrmServiceProvider::registerReferenceUsage();
    SessionsServiceProvider::registerReferenceUsage();
    CapFormationReferenceSeeder::run(tenant());
    $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00', 'Europe/Paris'));
});

function sfdTraining(string $title = 'Gestes et postures', string $das = 'Hôtellerie-restauration'): Training
{
    return Training::query()->where('title', $title)->first()
        ?? Training::query()->create(['title' => $title, 'das_id' => crmItem(ReferenceList::Das, $das)->id, 'duration_hours' => '14.00']);
}

/**
 * A dossier of $account with one training line (quantity $quantity, unit
 * $unit), made from an accepted quote whose line has $dates when given.
 *
 * @param  array{0: string, 1: string}|null  $dates
 */
function sfdDossier(Organisation|Person $account, string $quantity = '4', string $unit = 'stagiaire', ?array $dates = null, ?Training $training = null): Dossier
{
    $training ??= sfdTraining();
    $company = Company::query()->where('is_default', true)->first() ?? Company::factory()->default()->create();
    $quote = makeQuote(makeOpportunity($account), $company, [[
        'training_id' => $training->id, 'label' => $training->title, 'description' => null, 'quantity' => $quantity,
        'unit' => $unit, 'unit_price' => '300.00', 'discount_percent' => '0.00', 'vat_rate' => '20.00',
    ]]);
    if ($dates !== null) {
        $quote->lines()->update(['session_start_on' => $dates[0], 'session_end_on' => $dates[1]]);
    }

    return app(DossierWriter::class)->create([
        'company_id' => $company->id,
        'account_organisation_id' => $account instanceof Organisation ? $account->id : null,
        'account_person_id' => $account instanceof Person ? $account->id : null,
        'das_id' => $training->das_id,
        'lines' => [[
            'kind' => 'training', 'training_id' => $training->id, 'label' => $training->title, 'quantity' => $quantity,
            'unit' => $unit, 'unit_price' => '300', 'discount_percent' => '', 'pricing_mode' => 'per_trainee',
        ]],
    ], ['quote_id' => $quote->id, 'opportunity_id' => $quote->opportunity_id]);
}

/**
 * @param  array<string, AccessScope|null>  $grants
 */
function sfdUser(array $grants): User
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

function sfdManager(): User
{
    return sfdUser([Permissions::SESSIONS_VIEW => null, Permissions::SESSIONS_UPDATE => null, Permissions::DOSSIERS_VIEW => null, Permissions::DOSSIERS_UPDATE => null]);
}

function sfdUrl(Dossier $dossier): string
{
    return "/sessions/create?dossier={$dossier->id}&line={$dossier->lines()->firstOrFail()->id}";
}

it('prefills an intra session for the contracting entreprise from the dossier line', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $dossier = sfdDossier($org, '4', 'stagiaire', ['2027-01-18', '2027-01-20']);
    $line = $dossier->lines()->firstOrFail();

    $this->actingAs(sfdManager())->get(sfdUrl($dossier))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sessions/sessions/form')
            ->where('defaults.training_id', sfdTraining()->id)
            ->where('defaults.kind', 'intra')
            ->where('defaults.organisation', ['id' => $org->id, 'label' => 'Hôtel du Parc'])
            ->where('defaults.starts_on', '2027-01-18')
            ->where('defaults.ends_on', '2027-01-20')
            ->where('defaults.capacity', 4)
            ->where('defaults.dossier', ['id' => $dossier->id, 'line_id' => $line->id, 'number' => $dossier->number, 'das_id' => sfdTraining()->das_id]));
});

it('prefills an inter session with the places of the line for a particulier, without dates', function () {
    $dossier = sfdDossier(makePerson('Durand', ['first_name' => 'Paul', 'is_individual' => true]), '1', 'stagiaire');

    $this->actingAs(sfdManager())->get(sfdUrl($dossier))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('defaults.kind', 'inter')
            ->where('defaults.organisation', null)
            ->where('defaults.starts_on', null)
            ->where('defaults.ends_on', null)
            ->where('defaults.capacity', 1));
});

it('leaves the places empty when the line is not counted in trainees', function () {
    $dossier = sfdDossier(Organisation::query()->create(['name' => 'Brasserie du Port']), '1', 'forfait');

    $this->actingAs(sfdManager())->get(sfdUrl($dossier))
        ->assertInertia(fn (Assert $page) => $page->where('defaults.capacity', null));
});

it('answers 404 for a dossier or a line out of reach', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $dossier = sfdDossier($org);
    $other = sfdDossier($org);
    $line = $dossier->lines()->firstOrFail();

    // Out of the scope of sessions.dossiers.view (« Own »: neither responsible nor creator).
    $this->actingAs(sfdUser([Permissions::SESSIONS_VIEW => null, Permissions::SESSIONS_UPDATE => null, Permissions::DOSSIERS_VIEW => AccessScope::Own]))
        ->get(sfdUrl($dossier))->assertNotFound();
    // No right to view dossiers at all.
    $this->actingAs(sfdUser([Permissions::SESSIONS_VIEW => null, Permissions::SESSIONS_UPDATE => null]))
        ->get(sfdUrl($dossier))->assertNotFound();

    $manager = sfdManager();
    // A line of another dossier, a bad id.
    $this->actingAs($manager)->get("/sessions/create?dossier={$other->id}&line={$line->id}")->assertNotFound();
    $this->actingAs($manager)->get('/sessions/create?dossier=pas-un-id&line=x')->assertNotFound();
    // A cancelled dossier takes no more enrolment.
    $dossier->forceFill(['status' => 'cancelled', 'cancelled_on' => '2026-11-16', 'cancelled_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason)->firstOrFail()->id])->save();
    $this->actingAs($manager)->get(sfdUrl($dossier))->assertNotFound();
});

it('answers 404 for a dossier of another organisme', function () {
    $foreign = Tenant::factory()->create();
    [$dossierId, $lineId] = app(TenantContext::class)->run($foreign, function () use ($foreign) {
        CrmServiceProvider::registerReferenceUsage();
        CapFormationReferenceSeeder::run($foreign);
        $dossier = sfdDossier(Organisation::query()->create(['name' => 'Ailleurs']));

        return [$dossier->id, $dossier->lines()->firstOrFail()->id];
    });

    $this->actingAs(sfdManager())->get("/sessions/create?dossier={$dossierId}&line={$lineId}")->assertNotFound();
});

it('creates the session and goes back to the dossier with the enrolment dialog on it', function () {
    $org = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    $dossier = sfdDossier($org);
    $line = $dossier->lines()->firstOrFail();
    $manager = sfdManager();

    $response = $this->actingAs($manager)->post('/sessions', [
        'training_id' => sfdTraining()->id, 'kind' => 'intra', 'organisation_id' => $org->id,
        'starts_on' => '2027-01-18', 'ends_on' => '2027-01-20', 'location_kind' => 'client', 'status' => 'planned',
        'from_dossier' => $dossier->id, 'from_line' => $line->id,
    ]);

    $session = TrainingSession::query()->sole();
    $response->assertRedirect(route('dossiers.show', $dossier))
        ->assertSessionHas('enrol_preselect', ['line_id' => $line->id, 'session_id' => $session->id]);

    $this->get(route('dossiers.show', $dossier))
        ->assertInertia(fn (Assert $page) => $page
            ->where('enrol.preselect', ['line_id' => $line->id, 'session_id' => $session->id])
            ->where('enrol.can_create_session', true)
            ->where("enrol.sessions.{$line->id}.0.id", $session->id));
});

it('creates nothing and refuses a dossier out of reach on save', function () {
    $dossier = sfdDossier(Organisation::query()->create(['name' => 'Hôtel du Parc']));

    $this->actingAs(sfdUser([Permissions::SESSIONS_VIEW => null, Permissions::SESSIONS_UPDATE => null, Permissions::DOSSIERS_VIEW => AccessScope::Own]))
        ->post('/sessions', [
            'training_id' => sfdTraining()->id, 'kind' => 'inter', 'capacity' => '8', 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-20',
            'location_kind' => 'remote', 'status' => 'planned', 'from_dossier' => $dossier->id, 'from_line' => $dossier->lines()->firstOrFail()->id,
        ])->assertNotFound();
    expect(TrainingSession::query()->count())->toBe(0);
});

it('keeps the usual form and save without a dossier', function () {
    $manager = sfdManager();
    $this->actingAs($manager)->get('/sessions/create')
        ->assertInertia(fn (Assert $page) => $page->where('defaults.kind', 'inter')->where('defaults.dossier', null)->where('defaults.starts_on', null));

    $this->post('/sessions', [
        'training_id' => sfdTraining()->id, 'kind' => 'inter', 'capacity' => '8', 'starts_on' => '2027-01-18', 'ends_on' => '2027-01-20',
        'location_kind' => 'remote', 'status' => 'planned',
    ])->assertRedirect(route('sessions.show', TrainingSession::query()->sole()))->assertSessionMissing('enrol_preselect');
});

it('does not offer to create a session without the right to', function () {
    $dossier = sfdDossier(Organisation::query()->create(['name' => 'Hôtel du Parc']));

    $this->actingAs(sfdUser([Permissions::SESSIONS_VIEW => null, Permissions::DOSSIERS_VIEW => null]))
        ->get(route('dossiers.show', $dossier))->assertInertia(fn (Assert $page) => $page->where('enrol', null));
});
