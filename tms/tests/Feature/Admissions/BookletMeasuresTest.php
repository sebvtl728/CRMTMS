<?php

use App\Modules\Admissions\Booklet\BookletTakeOver;
use App\Modules\Catalogue\Competences;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Todo\TodoSources;
use App\Modules\Qualite\Public\Measures;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Quality\BookletMeasures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

/*
 * The Qualiopi measures and « À traiter » of the apprenticeship booklet now
 * read the follow-up booklet: on a booklet written before the switch and
 * taken over, they give what the former measures gave (values of the former
 * test, kept).
 */

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    Http::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
    $this->c = bookletApprentice(); // contract 04/01/2027 – 31/03/2027
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('measures the skills evaluated on the centre side (indicator 11)', function () {
    Training::query()->whereKey($this->c->training_id)->update(['competences' => Competences::parse("AT Préparer\nCP Mise en place\n- Peser les produits\n- Tailler les légumes\n")]);
    app(FollowUpGrid::class)->set($this->c->dossier_id, $this->c->person_id, FollowUpGrid::skillKey('Préparer', 'Mise en place', 'Peser les produits'), 'centre', 'A', admin());
    app(BookletTakeOver::class)->run();

    expect(BookletMeasures::skills())->toMatchArray(['value' => '1 / 2', 'tone' => 'warn']);
});

it('measures the company pages signed by the tutor and the visits (indicator 28), as before the switch', function () {
    // As written by the apprenticeship booklet before the switch.
    tkRow('booklet_months', $this->c, ['month' => '2027-01-01', 'place' => 'company', 'tutor_signed_at' => now()]);
    tkRow('booklet_months', $this->c, ['month' => '2027-02-01', 'place' => 'company', 'tutor_paper' => true]);
    tkRow('booklet_visits', $this->c, ['visited_on' => '2027-02-10', 'points' => 'hygiène', 'trainer_user_id' => admin()->id]);
    app(BookletTakeOver::class)->run();

    expect(BookletMeasures::tutorPages())->toMatchArray(['value' => '2 / 2', 'tone' => 'ok'])
        ->and(BookletMeasures::visits()['value'])->toBe('1 visite pour 1 apprenti');
});

it('declares the measures under the follow-up booklet, never under Admissions', function () {
    $keys = collect(Measures::for(11))->merge(Measures::for(28))->pluck('key')->all();

    expect($keys)->toContain('sessions.booklet_skills', 'sessions.booklet_tutor', 'sessions.booklet_visits')
        ->not->toContain('admissions.booklet_skills', 'admissions.booklet_tutor', 'admissions.booklet_visits');
});

it('lists the booklets with pages not visaed for over 30 days', function () {
    $trainer = bookletTrainerUser('Cauret');
    $todo = fn ($user, string $key) => collect(TodoSources::for($user))->firstWhere('key', $key);
    expect($todo($trainer, 'sessions.booklet_visa')['count'] ?? null)->toBe(1) // January ended 43 days ago, February 15 days ago
        ->and($todo($trainer, 'sessions.booklet_visa')['url'] ?? null)->toBe('/livrets')
        ->and($todo($trainer, 'admissions.booklet_visa'))->toBeNull();

    CompanyPages::visa($this->c->dossier_id, $this->c->person_id, '2027-01', $trainer);
    expect($todo($trainer, 'sessions.booklet_visa')['count'])->toBe(1); // the centre page of January still waits
    CentrePages::visa($this->c->dossier_id, $this->c->person_id, '2027-01', $trainer);
    expect($todo($trainer, 'sessions.booklet_visa')['count'])->toBe(0)
        ->and($todo(bookletTrainerUser('Autre'), 'sessions.booklet_visa')['count'] ?? 0)->toBe(0);
});
