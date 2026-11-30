<?php

use App\Modules\Admissions\Booklet\BookletEvaluation;
use App\Modules\Admissions\Booklet\BookletGrid;
use App\Modules\Admissions\Booklet\BookletMonth;
use App\Modules\Admissions\Booklet\BookletMonths;
use App\Modules\Admissions\Booklet\BookletTakeOver;
use App\Modules\Admissions\Candidatures\Candidature;
use App\Modules\Catalogue\Training;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\Tenant;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';

beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-02-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** A centre row of the apprenticeship booklet written as before the switch (the model refuses it now). */
function legacyCentrePage(Candidature $c, string $month, array $values, string $updatedAt): void
{
    BookletMonth::query()->toBase()->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id, 'month' => $month, 'place' => 'centre',
        'created_at' => '2027-01-31 09:00:00', 'updated_at' => $updatedAt,
        ...array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $values),
    ]);
}

function legacyCentreMark(Candidature $c, string $key, string $level, string $updatedAt): void
{
    BookletEvaluation::query()->toBase()->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $c->tenant_id, 'candidature_id' => $c->id, 'skill_key' => $key,
        'side' => 'centre', 'level' => $level, 'created_at' => '2027-01-31 09:00:00', 'updated_at' => $updatedAt,
    ]);
}

it('takes the centre pages and marks over, then shows them in the apprenticeship booklet', function () {
    $c = bookletApprentice(followUpBooklet: false);
    $trainer = bookletTrainerUser('Cauret');
    $key = app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'];
    legacyCentrePage($c, '2027-01-01', [
        'apprentice_entries' => ['w2' => 'Cours de sauces'], 'observations' => ['w1' => 'Bonne technique'],
        'apprentice_signed_at' => '2027-02-02 18:00:00', 'apprentice_signature_path' => 'tenants/x/booklet_signatures/a.png',
        'apprentice_signer_name' => 'Léa Durand', 'apprentice_ip' => '1.2.3.4', 'apprentice_agent' => 'Firefox',
        'visa_by' => $trainer->id, 'visa_at' => '2027-02-03 09:00:00', 'updated_by' => $trainer->id,
    ], '2027-02-03 09:00:00');
    legacyCentreMark($c, $key, 'ECA', '2027-02-03 09:00:00');
    BookletMonths::page($c, '2027-01', 'company')->forceFill(['observations' => ['w1' => 'Très investie']])->save();

    $this->artisan('tms:booklets:migrate')->assertSuccessful();

    $page = FollowUpPage::query()->where('part', 'centre')->sole();
    expect($page->dossier_id)->toBe($c->dossier_id)->and($page->person_id)->toBe($c->person_id)
        ->and($page->part)->toBe('centre')->and($page->month->toDateString())->toBe('2027-01-01')
        ->and($page->observations)->toBe(['w1' => 'Bonne technique'])
        ->and($page->entries)->toBe(['w2' => 'Cours de sauces'])
        ->and($page->trainee_signature_path)->toBe('tenants/x/booklet_signatures/a.png')
        ->and($page->trainee_signer_name)->toBe('Léa Durand')
        ->and($page->visa_by)->toBe($trainer->id)
        ->and($page->updated_at->format('Y-m-d H:i'))->toBe('2027-02-03 09:00')
        ->and(FollowUpEvaluation::query()->sole()->only(['dossier_id', 'person_id', 'skill_key', 'side', 'level']))
        ->toBe(['dossier_id' => $c->dossier_id, 'person_id' => $c->person_id, 'skill_key' => $key, 'side' => 'centre', 'level' => 'ECA'])
        // the old rows stay (read only), the company page is not touched
        ->and(BookletMonth::query()->where('candidature_id', $c->id)->count())->toBe(2)
        ->and(Training::query()->findOrFail($c->training_id)->follow_up_booklet)->toBeTrue();

    $january = BookletMonths::months($c)[1];
    expect($january['places'])->toBe(['company', 'centre'])
        ->and($january['pages']['centre']['observations']['w1'])->toBe('Bonne technique')
        ->and($january['pages']['centre']['entries']['w2'])->toBe('Cours de sauces')
        ->and($january['pages']['centre']['apprentice']['status'])->toBe('signed')
        ->and($january['pages']['centre']['visa']['at'])->toBe('03/02/2027')
        ->and($january['pages']['company']['observations']['w1'])->toBe('Très investie')
        ->and(app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['centre'])->toBe('ECA');
});

it('runs twice without duplicates, the most recently updated row winning', function () {
    $c = bookletApprentice();
    $key = app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'];
    legacyCentrePage($c, '2027-01-01', ['observations' => ['w1' => 'Ancienne']], '2027-02-01 09:00:00');
    legacyCentrePage($c, '2027-02-01', ['observations' => ['w1' => 'Plus récente que le socle'], 'apprentice_paper' => true], '2027-02-10 09:00:00');
    legacyCentreMark($c, $key, 'NA', '2027-02-01 09:00:00');

    // Already in the base, typed after the old rows (January) or before (February).
    FollowUpBooklets::saveCentreObservations($c->dossier_id, $c->person_id, '2027-01', ['w1' => 'Saisie dans le socle'], admin());
    FollowUpBooklets::signCentre($c->dossier_id, $c->person_id, '2027-02', ['signed_at' => now(), 'signature_path' => 's.png', 'signer_name' => 'Léa', 'ip' => '1.1.1.1', 'agent' => 'x', 'link_id' => null]);
    FollowUpPage::query()->where('month', '2027-02-01')->toBase()->update(['updated_at' => '2027-02-05 09:00:00']);
    FollowUpBooklets::setGrid($c->dossier_id, $c->person_id, $key, 'A', admin());

    Artisan::call('tms:booklets:migrate');
    Artisan::call('tms:booklets:migrate');
    expect(Artisan::output())->toContain('0 page(s) centre et 0 évaluation(s) centre reprises');

    $pages = FollowUpPage::query()->orderBy('month')->get();
    expect($pages)->toHaveCount(2)
        ->and($pages[0]->observations['w1'])->toBe('Saisie dans le socle')
        ->and($pages[1]->observations['w1'])->toBe('Plus récente que le socle')
        // the base row lost, its online signature is kept
        ->and($pages[1]->trainee_signature_path)->toBe('s.png')
        ->and(FollowUpEvaluation::query()->sole()->level)->toBe('A');
});

it('leaves the rows of a candidature without dossier and reports it', function () {
    $c = adCandidature(['training_id' => adTraining('Cuisine')->id]);
    legacyCentrePage($c, '2027-01-01', ['observations' => ['w1' => 'Gardée']], '2027-02-01 09:00:00');

    $this->artisan('tms:booklets:migrate')
        ->expectsOutputToContain("candidature {$c->number} sans dossier, 1 page(s) et 0 évaluation(s) centre gardées")
        ->assertSuccessful();

    expect(FollowUpPage::query()->count())->toBe(0)
        ->and(BookletMonth::query()->where('candidature_id', $c->id)->value('observations'))->toContain('Gardée')
        ->and(Training::query()->findOrFail($c->training_id)->follow_up_booklet)->toBeFalse();
});

it('never writes a centre row in the apprenticeship booklet any more', function () {
    $c = bookletApprentice();

    expect(fn () => BookletMonth::query()->create(['candidature_id' => $c->id, 'month' => '2027-01-01', 'place' => 'centre']))->toThrow(LogicException::class)
        ->and(fn () => BookletEvaluation::query()->create(['candidature_id' => $c->id, 'skill_key' => str_repeat('a', 64), 'side' => 'centre', 'level' => 'A']))->toThrow(LogicException::class);

    $trainer = bookletTrainerUser('Cauret');
    $this->actingAs($trainer)->put("/admissions/livret/{$c->id}/mois/2027-01/centre/observations", ['observations' => ['w1' => 'Bien']])->assertRedirect();
    $this->actingAs($trainer)->post("/admissions/livret/{$c->id}/mois/2027-01/centre/visa")->assertRedirect();
    BookletMonths::markPaper($c, '2027-02', 'apprentice', $trainer);
    app(BookletGrid::class)->set($c, app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'], 'centre', 'A', $trainer);

    expect(BookletMonth::query()->where('place', 'centre')->count())->toBe(0)
        ->and(BookletEvaluation::query()->where('side', 'centre')->count())->toBe(0)
        ->and(FollowUpPage::query()->where('part', 'centre')->orderBy('month')->get()->map(fn ($p) => [$p->month->format('Y-m'), $p->visa_at !== null, $p->trainee_paper])->all())
        ->toBe([['2027-01', true, false], ['2027-02', false, true]])
        ->and(FollowUpEvaluation::query()->sole()->level)->toBe('A');
});

it('shows no centre page for a training without « Livret de suivi », nor writes one', function () {
    $c = bookletApprentice(followUpBooklet: false);

    expect(BookletMonths::months($c)[1]['places'])->toBe(['company']);
    $this->actingAs(bookletTrainerUser('Cauret'))->put("/admissions/livret/{$c->id}/mois/2027-01/centre/observations", ['observations' => ['w1' => 'Bien']])
        ->assertSessionHasErrors('month');
});

it('keeps a week or a visa that only the losing row holds, and takes a newer old mark', function () {
    $c = bookletApprentice();
    $trainer = bookletTrainerUser('Cauret');
    $key = app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'];
    // January: the base is newer (no visa, w1), the old row holds w2 and the visa.
    legacyCentrePage($c, '2027-01-01', ['observations' => ['w2' => 'Ancienne semaine 2'], 'visa_by' => $trainer->id, 'visa_at' => '2027-02-01 09:00:00'], '2027-02-01 09:00:00');
    FollowUpBooklets::saveCentreObservations($c->dossier_id, $c->person_id, '2027-01', ['w1' => 'Socle'], admin());
    // February: the old row is newer (w1, no visa), the base holds w3 and the visa.
    FollowUpBooklets::saveCentreObservations($c->dossier_id, $c->person_id, '2027-02', ['w1' => 'Socle', 'w3' => 'Socle semaine 3'], admin());
    FollowUpBooklets::centreVisa($c->dossier_id, $c->person_id, '2027-02', $trainer);
    FollowUpPage::query()->where('month', '2027-02-01')->toBase()->update(['updated_at' => '2027-02-10 09:00:00']);
    legacyCentrePage($c, '2027-02-01', ['observations' => ['w1' => 'Plus récente']], '2027-02-12 09:00:00');
    // The mark of the base is older than the old one.
    FollowUpBooklets::setGrid($c->dossier_id, $c->person_id, $key, 'A', admin());
    FollowUpEvaluation::query()->toBase()->update(['updated_at' => '2027-02-10 09:00:00']);
    legacyCentreMark($c, $key, 'NA', '2027-02-12 09:00:00');

    Artisan::call('tms:booklets:migrate');
    Artisan::call('tms:booklets:migrate');
    expect(Artisan::output())->toContain('0 page(s) centre et 0 évaluation(s) centre reprises');

    [$january, $february] = FollowUpPage::query()->orderBy('month')->get()->all();
    expect($january->observations)->toMatchArray(['w1' => 'Socle', 'w2' => 'Ancienne semaine 2'])
        ->and($january->visa_by)->toBe($trainer->id)
        ->and($january->visa_at->format('Y-m-d H:i'))->toBe('2027-02-01 09:00')
        ->and($february->observations)->toMatchArray(['w1' => 'Plus récente', 'w3' => 'Socle semaine 3'])
        ->and($february->visa_at)->not->toBeNull()
        ->and(FollowUpEvaluation::query()->sole()->level)->toBe('NA');
});

it('takes each old row over once: a visa removed, a week cleared or a mark cleared later stay so', function () {
    $c = bookletApprentice();
    $trainer = bookletTrainerUser('Cauret');
    $key = app(BookletGrid::class)->tree($c)['types'][0]['competences'][0]['skills'][0]['key'];
    legacyCentrePage($c, '2027-01-01', ['observations' => ['w1' => 'Bonne', 'w2' => 'Ancienne semaine 2'], 'visa_by' => $trainer->id, 'visa_at' => '2027-02-01 09:00:00'], '2027-02-01 09:00:00');
    legacyCentreMark($c, $key, 'NA', '2027-02-01 09:00:00');

    Artisan::call('tms:booklets:migrate');
    expect(FollowUpPage::query()->sole()->visa_at)->not->toBeNull()
        ->and(BookletMonth::query()->where('place', 'centre')->whereNull('taken_over_at')->count())->toBe(0)
        ->and(BookletEvaluation::query()->where('side', 'centre')->whereNull('taken_over_at')->count())->toBe(0);

    FollowUpBooklets::centreUnvisa($c->dossier_id, $c->person_id, '2027-01', $trainer);
    FollowUpBooklets::saveCentreObservations($c->dossier_id, $c->person_id, '2027-01', ['w1' => 'Bonne'], $trainer);
    FollowUpBooklets::setGrid($c->dossier_id, $c->person_id, $key, null, $trainer);
    // Even an old row touched later (its date newer than the base) is not taken over again.
    BookletMonth::query()->where('place', 'centre')->toBase()->update(['updated_at' => '2027-03-01 09:00:00']);
    BookletEvaluation::query()->where('side', 'centre')->toBase()->update(['updated_at' => '2027-03-01 09:00:00']);

    Artisan::call('tms:booklets:migrate');
    expect(Artisan::output())->toContain('0 page(s) centre et 0 évaluation(s) centre reprises');

    $page = FollowUpPage::query()->sole();
    expect($page->visa_at)->toBeNull()
        ->and($page->observations)->toBe(['w1' => 'Bonne', 'w2' => null, 'w3' => null, 'w45' => null])
        ->and(FollowUpEvaluation::query()->count())->toBe(0);
});

it('ticks « Livret de suivi » only for the booklets taken over for the first time', function () {
    $c = bookletApprentice(followUpBooklet: false);
    legacyCentrePage($c, '2027-01-01', ['observations' => ['w1' => 'Bonne']], '2027-02-01 09:00:00');

    Artisan::call('tms:booklets:migrate');
    expect(Training::query()->findOrFail($c->training_id)->follow_up_booklet)->toBeTrue();

    // The organisme unticks the training after the take-over: the next update leaves it so.
    Training::query()->whereKey($c->training_id)->update(['follow_up_booklet' => false]);
    Artisan::call('tms:booklets:migrate');
    expect(Artisan::output())->toContain('0 formation(s) cochées')
        ->and(Training::query()->findOrFail($c->training_id)->follow_up_booklet)->toBeFalse();
});

it('ticks nothing for a contract without any old centre row', function () {
    $c = bookletApprentice(followUpBooklet: false);

    Artisan::call('tms:booklets:migrate');

    expect(Artisan::output())->toContain('0 formation(s) cochées')
        ->and(Training::query()->findOrFail($c->training_id)->follow_up_booklet)->toBeFalse();
});

it('leaves an anonymised candidature out', function () {
    $c = bookletApprentice();
    legacyCentrePage($c, '2027-01-01', ['apprentice_signature_path' => 'tenants/x/booklet_signatures/gone.png', 'apprentice_signed_at' => '2027-02-02 18:00:00'], '2027-02-03 09:00:00');
    Candidature::query()->whereKey($c->id)->toBase()->update(['anonymised_at' => now()]);

    $this->artisan('tms:booklets:migrate')->assertSuccessful();

    expect(FollowUpPage::query()->count())->toBe(0);
});

it('reports an organisme that fails and still succeeds, the others taken over', function () {
    $other = Tenant::factory()->create();
    $this->mock(BookletTakeOver::class, fn ($m) => $m->shouldReceive('run')->andReturnUsing(
        fn () => app(TenantContext::class)->current()->id === $other->id
            ? throw new RuntimeException('Léa Durand')
            : ['pages' => 3, 'marks' => 0, 'company_pages' => 0, 'company_marks' => 0, 'links' => 0, 'visits' => 0, 'claims' => 0, 'ticked' => 0, 'without_dossier' => []],
    ));

    $this->artisan('tms:booklets:migrate')
        ->expectsOutputToContain('3 page(s) centre')
        ->expectsOutputToContain("Reprise des livrets en échec pour l'organisme {$other->id} (RuntimeException)")
        ->doesntExpectOutputToContain('Léa Durand')
        ->assertExitCode(0);
});
