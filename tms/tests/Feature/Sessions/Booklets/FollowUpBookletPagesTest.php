<?php

use App\Modules\Core\Access\AccessScope;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Public\FollowUpBooklets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @return array{0: Dossier, 1: Person}
 */
function fpTrainee(string $first = 'Léa', string $last = 'Durand', bool $seances = true): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => [['title' => 'Accueil', 'competences' => [['title' => 'Recevoir le client', 'skills' => ['Saluer']]]]]])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => $first, 'last_name' => $last]);
    $session = plSession('2026-09-01', '2026-09-30');
    if ($seances) {
        plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    }
    l2Enrol($dossier, $session, $person);

    return [$dossier, $person];
}

it('lists the trainees with their parts and the finished centre pages not yet visaed', function () {
    [$dossier, $person] = fpTrainee();

    $this->actingAs(admin(true))->get('/livrets')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sessions/booklets/index')
        ->has('rows', 1)
        ->where('rows.0.dossier_id', $dossier->id)
        ->where('rows.0.person_id', $person->id)
        ->where('rows.0.trainee', 'Léa Durand')
        ->where('rows.0.parts', ['centre' => true, 'company' => false, 'placement' => false])
        ->where('rows.0.pending', 1)
        ->where('total', 1));

    $this->put("/livrets/{$dossier->id}/{$person->id}/mois/2026-09/observations", ['observations' => ['w1' => 'Bien']])->assertRedirect();
    $this->post("/livrets/{$dossier->id}/{$person->id}/mois/2026-09/visa")->assertRedirect();
    $this->get('/livrets')->assertInertia(fn (Assert $page) => $page->where('rows.0.pending', 0));
    $this->get('/livrets?q=zzz')->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

it('keeps the list in a number of queries independent of its rows', function () {
    $count = function (): int {
        $this->get('/livrets')->assertOk(); // warms rights and settings
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/livrets')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->actingAs(admin(true));
    foreach (['Anne', 'Berthe', 'Chloé'] as $name) {
        fpTrainee($name, 'Un');
    }
    $few = $count();
    foreach (range(1, 9) as $i) {
        fpTrainee('Zoé'.$i, 'Deux');
    }

    expect($count())->toBe($few);
});

it('filters the list by session, by part and by name', function () {
    [$d1, $p1] = fpTrainee('Anne', 'Un');
    [$d2, $p2] = fpTrainee('Berthe', 'Deux');
    fbAlternance($d2, $p2->id);
    $sessionOf = fn (Dossier $d) => Enrolment::query()->where('dossier_id', $d->id)->value('training_session_id');
    $this->actingAs(admin(true));

    $ids = fn (string $query) => collect($this->get('/livrets'.$query)->viewData('page')['props']['rows'])->pluck('person_id')->all();
    expect($ids(''))->toHaveCount(2)
        ->and($ids('?session='.$sessionOf($d1)))->toBe([$p1->id])
        ->and($ids('?partie=company'))->toBe([$p2->id])
        ->and($ids('?partie=centre'))->toHaveCount(2)
        ->and($ids('?partie=placement'))->toBe([])
        ->and($ids('?q=berthe'))->toBe([$p2->id]);
    $this->get('/livrets')->assertInertia(fn (Assert $page) => $page->has('session_options', 2)->has('parts_options', 3));
});

it('shows the centre tab and the grid of the booklet', function () {
    [$dossier, $person] = fpTrainee();
    $this->actingAs(admin(true));

    $this->get("/livrets/{$dossier->id}/{$person->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sessions/booklets/show')
        ->where('trainee', 'Léa Durand')
        ->where('tabs', ['centre', 'grille'])
        ->where('tab', 'centre')
        ->where('months.0.month', '2026-09')
        ->where('grid', null)
        ->where('company', null));

    $this->get("/livrets/{$dossier->id}/{$person->id}?partie=grille")->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'grille')->where('months', [])->has('grid.types'));
    // Older links (?onglet=) still open their tab.
    $this->get("/livrets/{$dossier->id}/{$person->id}?onglet=grille")->assertInertia(fn (Assert $page) => $page->where('tab', 'grille'));
});

it('shows the company column and the company sub-tab for an apprentice', function () {
    [$dossier, $person] = fpTrainee();
    fbAlternance($dossier, $person->id);
    FollowUpBooklets::registerCompanyPart(fn (string $d, string $p): ?array => ['candidature' => ['id' => $d], 'months' => [], 'pdf_url' => "/admissions/livret/{$d}/livret.pdf"]);

    $this->actingAs(admin(true))->get("/livrets/{$dossier->id}/{$person->id}?partie=grille")->assertInertia(fn (Assert $page) => $page
        ->where('parts.company', true)
        ->where('tabs', ['centre', 'entreprise', 'grille'])
        ->has('grid.types.0.competences.0.skills.0.company')
        ->where('company.candidature.id', $dossier->id));
});

it('saves observations, visas and grid marks of the centre side', function () {
    [$dossier, $person] = fpTrainee();
    $base = "/livrets/{$dossier->id}/{$person->id}";
    $this->actingAs(admin(true));

    $this->put("{$base}/mois/2026-09/observations", ['observations' => ['w1' => 'Avance bien']])->assertRedirect();
    $this->post("{$base}/mois/2026-09/visa")->assertRedirect();
    $page = FollowUpPage::query()->where('dossier_id', $dossier->id)->firstOrFail();
    expect($page->observations['w1'])->toBe('Avance bien')->and($page->visa_at)->not->toBeNull();

    $this->put("{$base}/mois/2026-09/observations", ['observations' => ['w1' => 'Autre']])->assertStatus(409);
    $this->delete("{$base}/mois/2026-09/visa")->assertRedirect();
    expect($page->fresh()->visa_at)->toBeNull();
    $this->put("{$base}/mois/2026-08/observations", ['observations' => []])->assertStatus(302)->assertSessionHasErrors('month');

    $grid = $this->get("{$base}?onglet=grille")->viewData('page')['props']['grid'];
    $key = $grid['types'][0]['competences'][0]['skills'][0]['key'];
    $this->put("{$base}/grille", ['key' => $key, 'level' => 'ECA'])->assertRedirect();
    expect(FollowUpEvaluation::query()->where('skill_key', $key)->value('level'))->toBe('ECA');
    $this->put("{$base}/grille", ['key' => ['x'], 'level' => 'A'])->assertSessionHasErrors('key');
    $this->put("{$base}/grille", ['key' => $key, 'level' => ['A']])->assertSessionHasErrors('level');
});

it('answers 404 to a reader out of scope and 403 without the right', function () {
    [$dossier, $person] = fpTrainee();
    $base = "/livrets/{$dossier->id}/{$person->id}";
    $own = l2User([Permissions::BOOKLETS_MANAGE => AccessScope::Own]);

    $this->actingAs($own)->get('/livrets')->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $this->get($base)->assertNotFound();
    $this->post("{$base}/mois/2026-09/visa")->assertNotFound();
    $this->put("{$base}/grille", ['key' => 'x'])->assertNotFound();

    $this->actingAs(l2User([Permissions::SESSIONS_VIEW => AccessScope::All]))->get('/livrets')->assertForbidden();
    $this->actingAs(admin(true))->get('/livrets/not-a-uuid/'.$person->id)->assertNotFound();
});

it('pages the list and reads the second page', function () {
    $this->actingAs(admin(true));
    foreach (range(1, 26) as $i) {
        fpTrainee('Zoé'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'Page', seances: false);
    }

    $this->get('/livrets')->assertInertia(fn (Assert $page) => $page->has('rows', 25)->where('page', 1)->where('last_page', 2)->where('total', 26));
    $this->get('/livrets?page=2')->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('page', 2)->where('rows.0.trainee', 'Zoé26 Page'));
    $this->get('/livrets?page=9')->assertInertia(fn (Assert $page) => $page->where('page', 2));
});
