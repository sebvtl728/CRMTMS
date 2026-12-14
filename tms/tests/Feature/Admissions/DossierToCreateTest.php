<?php

use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureListQuery;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Admissions\Candidatures\DossierToCreateBadge;
use App\Modules\Admissions\Permissions;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\CapFormationReferenceSeeder;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Core\Users\User;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Permissions as SessionsPermissions;
use App\Modules\Sessions\Public\DossierListNotices;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support/admissions.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
});

const DTC_LINK = '/admissions/candidatures?dossier=a_creer';

/** An admitted candidature of DAS $das (a particulier, no dossier yet). */
function dtcAdmitted(string $das = 'Hôtellerie-restauration', string $lastName = 'Durand'): Candidature
{
    $training = adTraining($das === 'Hôtellerie-restauration' ? 'CAP Cuisine' : 'Titre '.$das, null, $das);
    $c = adCandidature(['person_id' => adPerson($lastName, ['is_individual' => true])->id, 'training_id' => $training->id]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());

    return $c->fresh();
}

function dtcCount(User $user): ?int
{
    $row = collect(TodoSources::for($user))->firstWhere('key', 'admissions.dossier_to_create');

    return $row === null ? null : $row['count'];
}

/** @return list<string> ids of the linked list */
function dtcList(User $user): array
{
    return CandidatureListQuery::build($user, CandidatureListQuery::filters(['dossier' => 'a_creer']))->pluck('candidatures.id')->all();
}

function dtcCreator(?AccessScope $dossierScope = null): User
{
    return adUser([
        Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null,
        SessionsPermissions::DOSSIERS_VIEW => $dossierScope, SessionsPermissions::DOSSIERS_UPDATE => $dossierScope,
    ]);
}

it('lists admitted candidatures without a live dossier for who may create one, the count matching the list', function () {
    $creator = dtcCreator();
    $admitted = dtcAdmitted();
    $other = dtcAdmitted(lastName: 'Martin');
    adCandidature(['person_id' => adPerson('Petit')->id]); // not admitted

    // A live dossier takes the candidature out; once in the trash it counts again.
    $dossierId = app(DossierCreation::class)->create($other, [...app(DossierCreation::class)->defaults($other)], admin());

    expect(dtcList($creator))->toBe([$admitted->id])
        ->and(dtcCount($creator))->toBe(1)
        ->and(collect(TodoSources::for($creator))->firstWhere('key', 'admissions.dossier_to_create')['url'])->toBe(DTC_LINK)
        ->and(collect(TodoSources::for($creator))->firstWhere('key', 'admissions.dossier_to_create')['label'])->toBe('Candidats admis : dossier à créer');

    Dossier::query()->findOrFail($dossierId)->delete();
    expect(dtcCount($creator))->toBe(2)
        ->and(dtcList($creator))->toHaveCount(2);

    // A candidature in the trash is left out.
    $admitted->delete();
    expect(dtcCount($creator))->toBe(1);
});

it('never shows the source to who may not create a dossier', function () {
    dtcAdmitted();
    $commercial = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null]);

    expect(dtcCount($commercial))->toBeNull()
        ->and(dtcList($commercial))->toBe([]);
});

it('counts only the DAS where the user may create a dossier', function () {
    $hotel = dtcAdmitted();
    dtcAdmitted('Métiers supports', 'Martin');
    $das = dtcCreator(AccessScope::Das);
    followDas($das, crmItem(ReferenceList::Das, 'Hôtellerie-restauration'));

    expect(dtcList($das))->toBe([$hotel->id])
        ->and(dtcCount($das))->toBe(1)
        ->and(dtcCount(admin()))->toBe(2);
});

it('requires the update right on the candidature, as the creation does', function () {
    $mine = dtcAdmitted();
    dtcAdmitted(lastName: 'Martin');
    $own = adUser([
        Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => AccessScope::Own,
        SessionsPermissions::DOSSIERS_UPDATE => null,
    ]);
    $mine->forceFill(['responsible_user_id' => $own->id])->save();

    expect(dtcList($own))->toBe([$mine->id])->and(dtcCount($own))->toBe(1);
});

it('keeps the candidatures of another organisme out', function () {
    $creator = dtcCreator();
    dtcAdmitted();
    expect(dtcCount($creator))->toBe(1);

    $b = inTenant(tenantOnHost('autre.localhost'));
    CapFormationReferenceSeeder::run($b);
    expect(Candidature::query()->count())->toBe(0)
        ->and(dtcList($creator))->toBe([]);
});

it('shows « Dossier à créer » on the candidature page, the button to who may create it', function () {
    $c = dtcAdmitted();
    $commercial = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null]);

    $this->actingAs($commercial)->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $p) => $p->where('dossier_to_create', true)->where('can.create_dossier', false));
    $this->actingAs(dtcCreator())->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $p) => $p->where('dossier_to_create', true)->where('can.create_dossier', true));

    app(DossierCreation::class)->create($c, app(DossierCreation::class)->defaults($c), admin());
    $this->actingAs($commercial)->get("/admissions/candidatures/{$c->id}")
        ->assertInertia(fn (Assert $p) => $p->where('dossier_to_create', false));
});

it('filters the candidature list and shows the banner on the dossier list', function () {
    $creator = dtcCreator();
    $c = dtcAdmitted();
    dtcAdmitted(lastName: 'Martin');

    $this->actingAs($creator)->get(DTC_LINK)
        ->assertInertia(fn (Assert $p) => $p->where('filters.dossier', 'a_creer')->where('rows.total', 2));
    $this->actingAs($creator)->get('/dossiers')
        ->assertInertia(fn (Assert $p) => $p->where('notices.0.key', 'admissions.dossier_to_create')
            ->where('notices.0.text', '2 candidats admis : dossier à créer')->where('notices.0.href', DTC_LINK)
            // One orange row per candidate at the head of the list, to its candidature page.
            ->has('notices.0.rows', 2)
            ->where('notices.0.rows', fn ($rows) => collect($rows)->pluck('label')->sort()->values()->all() === ['Léa Durand', 'Léa Martin']
                && collect($rows)->firstWhere('label', 'Léa Durand')['href'] === '/admissions/candidatures/'.$c->id
                && collect($rows)->firstWhere('label', 'Léa Durand')['detail'] === 'CAP Cuisine'));

    app(DossierCreation::class)->create($c, app(DossierCreation::class)->defaults($c), admin());
    expect(DossierListNotices::for($creator)[0]['text'])->toBe('1 candidat admis : dossier à créer');

    // Nothing to create, or no right: no banner.
    $viewer = adUser([SessionsPermissions::DOSSIERS_VIEW => null, Permissions::CANDIDATURES_VIEW => null]);
    $this->actingAs($viewer)->get('/dossiers')->assertInertia(fn (Assert $p) => $p->where('notices', []));
});

it('reads the linked list with a number of queries independent of its candidatures', function () {
    $creator = dtcCreator();
    $this->actingAs($creator);
    $queries = function (): int {
        test()->get(DTC_LINK)->assertOk();
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get(DTC_LINK)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    dtcAdmitted();
    $few = $queries();
    dtcAdmitted(lastName: 'Martin');
    dtcAdmitted('Métiers supports', 'Petit');
    dtcAdmitted(lastName: 'Leroy');

    expect($queries())->toBe($few);
});

it('shows the dossiers to create as an orange counter of « Dossiers » in the menu, to who may create them', function () {
    dtcAdmitted();
    dtcAdmitted(lastName: 'Martin');
    $creator = dtcCreator();
    $reader = adUser([Permissions::CANDIDATURES_VIEW => null, Permissions::CANDIDATURES_UPDATE => null, SessionsPermissions::DOSSIERS_VIEW => null]);

    $this->actingAs($creator)->get('/dossiers')->assertInertia(fn (Assert $p) => $p->where('dossiers_to_create_badge', 2));
    $this->actingAs($reader)->get('/admissions/candidatures')->assertInertia(fn (Assert $p) => $p->where('dossiers_to_create_badge', 0));
});

it('caches the menu counter 60 seconds under the tenant', function () {
    $creator = dtcCreator();
    dtcAdmitted();
    expect(DossierToCreateBadge::count($creator))->toBe(1);

    dtcAdmitted(lastName: 'Martin');
    expect(DossierToCreateBadge::count($creator))->toBe(1);
    $this->travel(61)->seconds();
    expect(DossierToCreateBadge::count($creator))->toBe(2);
});
