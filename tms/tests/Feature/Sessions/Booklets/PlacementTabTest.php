<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Core\Tenancy\TenantStorage;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriods;
use App\Modules\Sessions\Sessions\TrainingSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
    Storage::fake('local');
    Company::factory()->default()->create(['name' => 'CAP FORMATION']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainee of a training without the booklet switch (placement part only)
 * with two placements; the second at the Brasserie du Port, tutor Paul Martin.
 *
 * @return array{0: Enrolment, 1: PlacementPeriod, 2: PlacementPeriod}
 */
function ptTrainee(string $first = 'Léa', string $last = 'Durand'): array
{
    l2Training()->forceFill(['competences' => [['title' => 'Service', 'competences' => [['title' => 'Servir en salle', 'skills' => ['Dresser une table']]]]]])->save();
    $session = plSession('2026-09-01', '2026-10-31');
    $dossier = l2Dossier();
    $person = Person::query()->create(['first_name' => $first, 'last_name' => $last, 'email' => Str::slug($first).'@example.test']);
    $enrolment = l2Enrol($dossier, $session, $person);
    $first = PlacementPeriods::save($session, ['starts_on' => '2026-09-07', 'ends_on' => '2026-09-11', 'label' => 'Stage découverte']);
    $second = PlacementPeriods::save($session, ['starts_on' => '2026-10-05', 'ends_on' => '2026-10-09', 'label' => 'Stage en salle']);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::setHost($second, $enrolment, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]);

    return [$enrolment, $first, $second];
}

function ptFollowUp(Enrolment $e): string
{
    return "/sessions/{$e->training_session_id}/stagiaires/{$e->id}/suivi";
}

function ptIds(Enrolment $e): string
{
    return "{$e->dossier_id}/{$e->person_id}";
}

it('shows the « Stage » sub-tab with one card per placement', function () {
    [$lea, $first, $second] = ptTrainee();
    $page = PlacementPages::page($second->id, $lea->dossier_id, $lea->person_id);
    $page->forceFill(['entries' => ['missions' => 'Mise en place'], 'trainee_paper' => true, 'observations' => ['appreciation' => 'Sérieuse']])->save();

    $this->actingAs(admin(true))->get(ptFollowUp($lea).'?onglet=livret&partie=stage')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('booklet.parts.placement', true)
        ->where('booklet.tabs', ['stage', 'grille'])
        ->where('booklet.tab', 'stage')
        ->has('booklet.placements', 2)
        ->where('booklet.placements.0.period_id', $first->id)
        ->where('booklet.placements.0.label', 'Stage découverte')
        ->where('booklet.placements.0.from', '07/09/2026')
        ->where('booklet.placements.0.to', '11/09/2026')
        ->where('booklet.placements.0.host', null)
        ->where('booklet.placements.0.tutor', null)
        ->where('booklet.placements.0.state', 'open')
        ->where('booklet.placements.0.editable', true)
        ->where('booklet.placements.1.host', 'Brasserie du Port')
        ->where('booklet.placements.1.tutor.label', 'Paul Martin')
        ->where('booklet.placements.1.state', 'trainee_signed')
        ->where('booklet.placements.1.missions', 'Mise en place')
        ->where('booklet.placements.1.appreciation', 'Sérieuse')
        ->where('booklet.placements.1.trainee.status', 'paper')
        ->where('booklet.placements.1.tutor_signature.status', null)
        ->where('booklet.placements.1.links.trainee', null));
    // A sub-tab the booklet does not have opens its first one.
    $this->get(ptFollowUp($lea).'?onglet=livret&partie=centre')->assertInertia(fn (Assert $p) => $p->where('booklet.tab', 'stage'));
});

it('has no placement sub-tab for the apprentice of the dossier', function () {
    [$lea] = ptTrainee();
    fbAlternance($lea->dossier()->firstOrFail(), $lea->person_id);

    $this->actingAs(admin(true))->get('/livrets/'.ptIds($lea).'?partie=stage')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('parts.placement', false)
        ->where('tabs', fn ($tabs) => ! collect($tabs)->contains('stage'))
        ->where('placements', []));
});

it('sends the links and marks paper signatures from the tab, back on the same tab', function () {
    Queue::fake();
    [$lea, $first, $second] = ptTrainee();
    $back = ptFollowUp($lea).'?onglet=livret&partie=stage';
    $this->actingAs(admin(true));

    $this->from($back)->post('/livrets/'.ptIds($lea)."/stages/{$second->id}/envoyer/trainee")->assertRedirect($back)->assertSessionHas('success');
    $link = FollowUpLink::query()->sole();
    expect($link->signer)->toBe('trainee')->and($link->email)->toBe('lea@example.test');
    $this->get($back)->assertInertia(fn (Assert $p) => $p
        ->where('booklet.placements.1.links.trainee.email_status', 'pending')
        ->where('booklet.placements.1.links.trainee.sent_on', null));

    $this->from($back)->withHeader('X-Inertia', 'true')->post('/livrets/'.ptIds($lea)."/stages/{$second->id}/envoyer/tutor")
        ->assertRedirect($back)->assertSessionHas('error', 'Le stagiaire n\'a pas encore signé.');
    $this->withoutHeader('X-Inertia');
    $this->from($back)->post('/livrets/'.ptIds($lea)."/stages/{$second->id}/papier/trainee")->assertRedirect($back);
    expect($link->fresh()->closed_at)->not->toBeNull()
        ->and(FollowUpPage::query()->where('placement_period_id', $second->id)->value('trainee_paper'))->toBeTrue();
    $this->from($back)->post('/livrets/'.ptIds($lea)."/stages/{$second->id}/envoyer/tutor")->assertRedirect($back)->assertSessionHas('success');
    expect(FollowUpLink::query()->where('signer', 'tutor')->value('email'))->toBe('paul.martin@example.test');

    $this->post('/livrets/'.ptIds($lea).'/stages/'.Str::uuid7().'/envoyer/trainee')->assertNotFound();
    $this->post('/livrets/'.ptIds($lea)."/stages/{$second->id}/envoyer/boss")->assertNotFound();
    $this->actingAs(plManager())->post('/livrets/'.ptIds($lea)."/stages/{$first->id}/envoyer/trainee")->assertForbidden();
});

it('shows one read-only grid column per placement', function () {
    [$lea, $first, $second] = ptTrainee();
    $key = FollowUpGrid::skillKey('Service', 'Servir en salle', 'Dresser une table');
    app(FollowUpGrid::class)->setPlacement($lea->dossier_id, $lea->person_id, $second->id, $key, 'ECA', null);

    $this->actingAs(admin(true))->get(ptFollowUp($lea).'?onglet=livret&partie=grille')->assertInertia(fn (Assert $p) => $p
        ->where('booklet.grid.placements', [
            ['id' => $first->id, 'label' => 'Stage découverte'],
            ['id' => $second->id, 'label' => 'Stage en salle'],
        ])
        ->where("booklet.grid.types.0.competences.0.skills.0.placement.{$second->id}", 'ECA')
        ->where("booklet.grid.types.0.competences.0.skills.0.placement.{$first->id}", null));
});

it('prints the placement booklet, one section per placement', function () {
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $html = [];
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) use (&$html) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $html[] = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 stage', 200, ['Content-Type' => 'application/pdf']);
    }]);
    [$lea, , $second] = ptTrainee();
    $path = TenantStorage::path('booklet_signatures', 'lea.png');
    Storage::disk(TenantStorage::DISK)->put($path, 'png-bytes');
    PlacementPages::page($second->id, $lea->dossier_id, $lea->person_id)->forceFill([
        'entries' => ['missions' => 'Mise en place de la salle'], 'observations' => ['appreciation' => 'Très investie'],
        'trainee_signed_at' => now(), 'trainee_signature_path' => $path, 'trainee_signer_name' => 'Léa DURAND', 'tutor_paper' => true,
    ])->save();
    app(FollowUpGrid::class)->setPlacement($lea->dossier_id, $lea->person_id, $second->id, FollowUpGrid::skillKey('Service', 'Servir en salle', 'Dresser une table'), 'NA', null);

    $response = $this->actingAs(admin(true))->get('/livrets/'.ptIds($lea).'/stage.pdf')->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('livret-de-stage-')
        ->and(implode('', $html))->toContain('Stage découverte')->toContain('Stage en salle')->toContain('05/10/2026')->toContain('09/10/2026')
        ->toContain('Brasserie du Port')->toContain('Paul Martin')->toContain('Mise en place de la salle')->toContain('Très investie')
        ->toContain('Dresser une table')->toContain('NA')->toContain('Signé sur papier')
        ->toContain('data:image/png;base64,'.base64_encode('png-bytes'));

    // A booklet without placement: no placement PDF.
    $training = l2Training('Accueil 2 jours');
    $training->forceFill(['follow_up_booklet' => true])->save();
    $other = l2Enrol(l2Dossier(null, $training), l2Session($training, ['starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']), Person::query()->create(['last_name' => 'Sans stage']));
    $this->get('/livrets/'.ptIds($other).'/stage.pdf')->assertStatus(409);
});

it('forgets the placements of a session in the trash, unless a page is typed', function () {
    [$lea, $first] = ptTrainee();
    TrainingSession::query()->whereKey($lea->training_session_id)->firstOrFail()->delete();

    expect(PlacementPages::of($lea->dossier_id, $lea->person_id))->toBe([])
        ->and(BookletProfile::of($lea->dossier_id, $lea->person_id)['placement'])->toBeFalse();

    TrainingSession::withTrashed()->whereKey($lea->training_session_id)->firstOrFail()->restore();
    PlacementPages::page($first->id, $lea->dossier_id, $lea->person_id)->forceFill(['entries' => ['missions' => 'Gardé']])->save();
    TrainingSession::query()->whereKey($lea->training_session_id)->firstOrFail()->delete();
    expect(array_column(PlacementPages::of($lea->dossier_id, $lea->person_id), 'period_id'))->toBe([$first->id]);
});

it('lists the trainees with a placement part only, with their placement state', function () {
    [$lea, $first] = ptTrainee();
    PlacementPages::page($first->id, $lea->dossier_id, $lea->person_id)->forceFill(['trainee_paper' => true, 'tutor_paper' => true])->save();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-06 10:00', 'Europe/Paris'));

    $admin = admin(true);
    $this->actingAs($admin)->get('/livrets')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('rows', 1)
        ->where('rows.0.person_id', $lea->person_id)
        ->where('rows.0.parts', ['centre' => false, 'company' => false, 'placement' => true])
        ->where('rows.0.placement', ['total' => 2, 'signed' => 1, 'waiting' => 0]));
    $this->get('/livrets?partie=placement')->assertInertia(fn (Assert $p) => $p->has('rows', 1));

    // The second placement ended: waiting for its signatures.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-09 18:00', 'Europe/Paris'));
    $this->flushSession();
    $this->actingAs($admin)->get('/livrets')->assertInertia(fn (Assert $p) => $p->where('rows.0.placement', ['total' => 2, 'signed' => 1, 'waiting' => 1]));
});

it('keeps the list with placements in a number of queries independent of its rows', function () {
    $count = function (): int {
        $this->get('/livrets')->assertOk();
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/livrets')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $this->actingAs(admin(true));
    foreach (['Anne', 'Berthe'] as $name) {
        ptTrainee($name, 'Un');
    }
    $few = $count();
    foreach (['Chloé', 'Diane', 'Emma', 'Fanny'] as $name) {
        [$e, $first] = ptTrainee($name, 'Deux');
        PlacementPages::page($first->id, $e->dossier_id, $e->person_id)->forceFill(['trainee_paper' => true])->save();
    }

    expect($count())->toBe($few);
});

it('prints and shows the names frozen at signing next to the signatures, never the current tutor', function () {
    config(['documents.gotenberg_url' => 'http://gotenberg:3000']);
    $html = [];
    Http::fake(['gotenberg:3000/*' => function (HttpRequest $request) use (&$html) {
        foreach ($request->data() as $part) {
            if (($part['filename'] ?? null) === 'index.html') {
                $html[] = $part['contents'];
            }
        }

        return Http::response('%PDF-1.7 stage', 200, ['Content-Type' => 'application/pdf']);
    }]);
    [$lea, , $second] = ptTrainee();
    PlacementPages::page($second->id, $lea->dossier_id, $lea->person_id)->forceFill([
        'trainee_signed_at' => now(), 'trainee_signer_name' => 'Léa DURAND',
        'tutor_signed_at' => now(), 'tutor_signer_name' => 'Jeanne SIGNATAIRE',
    ])->save();

    $this->actingAs(admin(true))->get('/livrets/'.ptIds($lea).'/stage.pdf')->assertOk();
    expect(implode('', $html))->toContain('Signé en ligne par Léa DURAND le 15/10/2026')
        ->toContain('Signé en ligne par Jeanne SIGNATAIRE le 15/10/2026');

    $this->get(ptFollowUp($lea).'?onglet=livret&partie=stage')->assertInertia(fn (Assert $p) => $p
        ->where('booklet.placements.1.trainee.name', 'Léa DURAND')
        ->where('booklet.placements.1.tutor_signature.name', 'Jeanne SIGNATAIRE')
        ->where('booklet.placements.0.tutor_signature.name', null));
});

it('never shows a former tutor\'s link as pending', function () {
    Queue::fake();
    [$lea, , $second] = ptTrainee();
    $page = PlacementPages::page($second->id, $lea->dossier_id, $lea->person_id);
    $page->forceFill(['trainee_paper' => true])->save();
    app(FollowUpLinks::class)->send($page, 'tutor', admin(true));
    $back = ptFollowUp($lea).'?onglet=livret&partie=stage';
    $this->actingAs(admin(true))->get($back)->assertInertia(fn (Assert $p) => $p->where('booklet.placements.1.links.tutor.email_status', 'pending'));

    $other = Person::query()->create(['first_name' => 'Anne', 'last_name' => 'Bernard', 'email' => 'anne@example.test']);
    PlacementPeriods::setHost($second, $lea, ['tutor_person_id' => $other->id]);
    $this->get($back)->assertInertia(fn (Assert $p) => $p->where('booklet.placements.1.links.tutor', null));
});
