<?php

use App\Modules\Admissions\Gdpr\CandidatureAnonymisation;
use App\Modules\Core\Companies\Company;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Public\Paperwork;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
});

it('lets a trainer reach only the booklets of his séances, never the candidature itself', function () {
    $c = bookletApprentice();
    $trainer = bookletTrainerUser('Cauret');

    expect(BookletAccess::allows($trainer, $c->dossier_id, $c->person_id))->toBeTrue()
        ->and(BookletAccess::allows(bookletTrainerUser('Autre'), $c->dossier_id, $c->person_id))->toBeFalse();
    $this->actingAs($trainer)->get("/admissions/candidatures/{$c->id}")->assertNotFound();
});

it('answers 404 at the former address of an anonymised apprentice', function () {
    $c = bookletApprentice();
    app(CandidatureAnonymisation::class)->anonymise($c);

    $this->actingAs(admin(twoFactor: true))->get("/admissions/livret/{$c->id}")->assertNotFound();
});

it('tells Sessions the apprentice of the contract of a dossier, in one batch', function () {
    $c = bookletApprentice();

    expect(Paperwork::alternanceApprentices([$c->dossier_id, (string) Str::uuid7()]))->toBe([$c->dossier_id => $c->person_id])
        ->and(BookletProfile::of($c->dossier_id, $c->person_id)['company'])->toBeTrue()
        ->and(BookletProfile::of($c->dossier_id, (string) Str::uuid7())['company'])->toBeFalse();
});
