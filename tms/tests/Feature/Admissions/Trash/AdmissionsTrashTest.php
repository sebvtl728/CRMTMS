<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Admissions\Candidatures\CandidatureStatus;
use App\Modules\Admissions\Candidatures\CandidatureTransitions;
use App\Modules\Admissions\Candidatures\DossierCreation;
use App\Modules\Admissions\OnlineTests\OnlineTest;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Trash\TrashList;
use App\Modules\Core\Trash\TrashRetention;
use App\Modules\Core\Trash\TrashSources;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Dossiers\DossierWriter;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/admissions.php';
require_once __DIR__.'/../OnlineTests/Support.php';

beforeEach(function () {
    inTenant();
    adSetUp();
    Company::factory()->default()->create();
    $this->admin = admin(twoFactor: true);
    $this->actingAs($this->admin);
});

function atRestore(string $key, string $id): ?string
{
    return (TrashSources::get($key)->restore)($id, test()->admin);
}

function atRefusal(string $key, string $id): string
{
    try {
        atRestore($key, $id);
    } catch (UserFacingHttpException $e) {
        expect($e->getStatusCode())->toBe(409);

        return $e->getMessage();
    }
    throw new RuntimeException('No refusal.');
}

it('refuses a candidature of a trashed or anonymised person, then restores it', function () {
    $c = adCandidature();
    $c->delete();
    $person = Person::query()->findOrFail($c->person_id);
    $person->delete();

    expect(atRefusal('admissions.candidature', $c->id))->toBe("Restaurez d'abord la personne « {$person->fullName()} » (Administration › Corbeille).");

    $person->restore();
    $person->forceFill(['anonymised_at' => now()])->save();
    expect(atRefusal('admissions.candidature', $c->id))->toBe('La personne de cette candidature a été anonymisée : elle ne se restaure pas.');

    $person->forceFill(['anonymised_at' => null])->save();
    expect(atRestore('admissions.candidature', $c->id))->toBe(route('admissions.candidatures.show', $c->id))
        ->and(Candidature::query()->find($c->id))->not->toBeNull();
});

it('lists, restores and, after 12 months, purges an online test never sent', function () {
    $test = otPublished();
    $test->delete();
    expect(array_column(app(TrashList::class)->page('admissions.online_test', null, null, null)['rows'], 'title'))->toBe(['Test tertiaire']);

    atRestore('admissions.online_test', $test->id);
    expect(OnlineTest::query()->find($test->id))->not->toBeNull();

    $test->delete();
    $this->travelTo(CarbonImmutable::parse(TrashRetention::SINCE, 'Europe/Paris')->addMonths(13));
    $this->artisan('tms:trash:purge')->assertSuccessful();
    expect(OnlineTest::withTrashed()->find($test->id))->toBeNull();
});

it('a trashed dossier whose candidature moved on is refused through the guard', function () {
    $c = adCandidature(['person_id' => adPerson('Durand', ['is_individual' => true])->id]);
    app(CandidatureTransitions::class)->move($c, CandidatureStatus::Admitted, admin());
    $c = $c->fresh();
    $creation = app(DossierCreation::class);
    $first = $creation->create($c, $creation->defaults($c), admin());
    app(DossierWriter::class)->trash(Dossier::query()->findOrFail($first));
    $c = $c->fresh();
    $creation->create($c, $creation->defaults($c), admin());

    expect(atRefusal('sessions.dossier', $first))->toBe('La candidature de ce dossier a été rattachée à un autre dossier entre-temps.');
});

it('finds an older candidature by its person past the first page', function () {
    adCandidature(['person_id' => adPerson('Dupont')->id])->delete();
    adCandidature(['person_id' => adPerson('Martin')->id])->delete();
    adCandidature(['person_id' => adPerson('Petit')->id])->delete();

    $rows = app(TrashList::class)->page('admissions.candidature', null, 'Dupont', null, 1)['rows'];

    expect(array_column($rows, 'detail'))->toBe(['Léa Dupont']);
});
