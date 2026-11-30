<?php

use App\Modules\Core\Companies\Company;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\PlacementAnswering;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Planning\PlacementPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    Storage::fake('local');
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 13:30', 'Europe/Paris'));
    Mail::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

const PB_GRID = [
    ['title' => 'Service', 'competences' => [
        ['title' => 'Servir en salle', 'skills' => ['Dresser une table', 'Prendre une commande']],
    ]],
];

/**
 * A trainee (training with a competence grid) with two placements; the
 * second at the Brasserie du Port with Paul Martin as tutor. Returns the
 * page of the second placement.
 *
 * @return array{0: FollowUpPage, 1: Person, 2: Person}
 */
function pbPage(?string $tutorEmail = 'paul.martin@example.test'): array
{
    l2Training()->forceFill(['competences' => PB_GRID])->save();
    $session = plSession('2026-09-01', '2026-09-30');
    $dossier = l2Dossier();
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => 'lea.durand@example.test']);
    $enrolment = l2Enrol($dossier, $session, $person);
    $first = PlacementPeriods::save($session, ['starts_on' => '2026-09-07', 'ends_on' => '2026-09-11', 'label' => 'Stage découverte']);
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage en salle']);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => $tutorEmail]);
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::setHost($period, $enrolment, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]);
    // Another placement's page and a centre page: never shown by this link.
    PlacementPages::page($first->id, $dossier->id, $person->id)->forceFill(['entries' => ['missions' => 'Plonge-autre-stage-9K']])->save();
    FollowUpPage::query()->create(['dossier_id' => $dossier->id, 'person_id' => $person->id, 'part' => FollowUpPage::CENTRE,
        'month' => '2026-09-01', 'entries' => ['w1' => 'Texte-du-centre-4Z'], 'observations' => ['w1' => 'Observation-centre-8P']]);

    return [PlacementPages::page($period->id, $dossier->id, $person->id), $person, $tutor];
}

/** Sends the link of $signer and returns its plain token (read from the queued job). */
function pbToken(FollowUpPage $page, string $signer): string
{
    Queue::fake();
    $link = app(FollowUpLinks::class)->send($page, $signer, admin(true));

    return pbQueuedToken($link);
}

function pbQueuedToken(FollowUpLink $link): string
{
    $token = null;
    Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) use (&$token, $link) {
        if ($job->linkId === $link->id) {
            $token = $job->token;
        }

        return true;
    });

    return (string) $token;
}

/** The code e-mailed for $token (read from the faked mail). */
function pbCode($test, string $token): string
{
    $test->postJson('/'.FollowUpLinks::PUBLIC_PATH."/{$token}/code")->assertOk();
    $code = null;
    Mail::assertSent(FollowUpMail::class, function (FollowUpMail $mail) use (&$code) {
        if (preg_match('/\b(\d{6})\b/', $mail->text, $m) === 1) {
            $code = $m[1];
        }

        return true;
    });

    return (string) $code;
}

function pbUrl(string $token, string $action = ''): string
{
    return '/'.FollowUpLinks::PUBLIC_PATH.'/'.$token.($action === '' ? '' : '/'.$action);
}

it('builds the link address from the public route', function () {
    expect(FollowUpLinks::url(str_repeat('a', 40)))->toEndWith('/livret-suivi/'.str_repeat('a', 40));
});

it('lets the trainee write his activities and sign, then the tutor appreciate, mark and sign', function () {
    [$page, , $tutor] = pbPage();
    $token = pbToken($page, 'trainee');

    $response = $this->get(pbUrl($token))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('public/follow-up-booklet')
        ->where('state', 'open')
        ->where('signer', 'trainee')
        ->where('heading', 'Votre stage chez Brasserie du Port du 21/09/2026 au 25/09/2026')
        ->where('missions', null)
        ->where('appreciation', null)
        ->where('grid', null)
        ->where('save_url', pbUrl($token, 'save')));
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->getContent())->not->toContain('Texte-du-centre-4Z')->not->toContain('Plonge-autre-stage-9K');

    $this->postJson(pbUrl($token, 'save'), ['missions' => '  Mise en place de la salle  '])->assertOk();
    $this->postJson(pbUrl($token, 'save'), ['missions' => str_repeat('a', 5001)])->assertJsonValidationErrors(['missions' => '5 000 caractères au plus.']);
    $this->postJson(pbUrl($token, 'save'), ['appreciation' => 'Pas à moi', 'marks' => [['key' => 'x', 'level' => 'A']]])->assertOk();
    expect($page->fresh()->entries)->toBe(['missions' => 'Mise en place de la salle'])->and($page->fresh()->observations)->toBeNull();

    $code = pbCode($this, $token);
    Queue::fake();
    $this->postJson(pbUrl($token, 'sign'), ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();

    $page->refresh();
    expect($page->trainee_signed_at)->not->toBeNull()
        ->and($page->trainee_signer_name)->toBe('Léa DURAND')
        ->and($page->tutor_signed_at)->toBeNull();
    Storage::disk('local')->assertExists((string) $page->trainee_signature_path);
    $this->get(pbUrl($token))->assertNotFound();

    // The tutor's link went by itself, after the commit.
    $tutorLink = FollowUpLinks::openFor($page, 'tutor');
    expect($tutorLink)->not->toBeNull()->and($tutorLink->person_id)->toBe($tutor->id)->and($tutorLink->email)->toBe('paul.martin@example.test');
    $tutorToken = pbQueuedToken($tutorLink);

    $key = FollowUpGrid::skillKey('Service', 'Servir en salle', 'Dresser une table');
    $response = $this->get(pbUrl($tutorToken))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('signer', 'tutor')
        ->where('heading', 'Stage de Léa D. chez Brasserie du Port du 21/09/2026 au 25/09/2026')
        ->where('missions', 'Mise en place de la salle')
        ->has('grid', 1)
        ->where('grid.0.competences.0.skills.0.key', $key)
        ->where('grid.0.competences.0.skills.0.level', null));
    expect($response->getContent())->not->toContain('Texte-du-centre-4Z')->not->toContain('Observation-centre-8P')
        ->not->toContain('Plonge-autre-stage-9K')->not->toContain('lea.durand@example.test');

    $this->postJson(pbUrl($tutorToken, 'save'), ['missions' => 'Réécrit', 'appreciation' => 'Très investie', 'marks' => [['key' => $key, 'level' => 'ECA']]])->assertOk();
    $this->postJson(pbUrl($tutorToken, 'save'), ['marks' => [['key' => $key, 'level' => 'Z']]])->assertJsonValidationErrors('level');
    $this->postJson(pbUrl($tutorToken, 'save'), ['marks' => [['key' => 'inconnu', 'level' => 'A']]])->assertJsonValidationErrors('key');
    expect($page->fresh()->entries)->toBe(['missions' => 'Mise en place de la salle'])
        ->and($page->fresh()->observations)->toBe(['appreciation' => 'Très investie']);
    $this->get(pbUrl($tutorToken))->assertInertia(fn (Assert $p) => $p
        ->where('appreciation', 'Très investie')->where('grid.0.competences.0.skills.0.level', 'ECA'));

    $code = pbCode($this, $tutorToken);
    $this->postJson(pbUrl($tutorToken, 'sign'), ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();
    expect($page->fresh()->tutor_signed_at)->not->toBeNull()
        ->and($page->fresh()->tutor_signer_name)->toBe('Paul MARTIN')
        ->and(collect(PlacementPages::of($page->dossier_id, $page->person_id))->firstWhere('period_id', $page->placement_period_id)['state'])->toBe('signed');
    $this->get(pbUrl($tutorToken))->assertNotFound();
});

it('keeps the trainee\'s signature, without error, when the tutor has no e-mail', function () {
    [$page] = pbPage(tutorEmail: null);
    $token = pbToken($page, 'trainee');
    $code = pbCode($this, $token);
    Queue::fake();

    $this->postJson(pbUrl($token, 'sign'), ['code' => $code, 'drawing' => sigDrawing()])->assertCreated();
    expect($page->fresh()->trainee_signed_at)->not->toBeNull()
        ->and(FollowUpLink::query()->where('signer', 'tutor')->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses a wrong, expired or exhausted code and one request a minute', function () {
    [$page] = pbPage();
    $token = pbToken($page, 'trainee');
    $code = pbCode($this, $token);
    $this->postJson(pbUrl($token, 'code'))->assertStatus(429)->assertJson(['message' => PlacementAnswering::WAIT]);
    $wrong = $code === '000000' ? '111111' : '000000';
    foreach (range(1, 5) as $i) {
        $this->postJson(pbUrl($token, 'sign'), ['code' => $wrong, 'drawing' => sigDrawing()])->assertJsonValidationErrors(['code' => PlacementAnswering::WRONG]);
    }
    $this->postJson(pbUrl($token, 'sign'), ['code' => $code, 'drawing' => sigDrawing()])->assertJsonValidationErrors(['code' => PlacementAnswering::TOO_MANY]);
    expect($page->fresh()->trainee_signed_at)->toBeNull();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 13:45', 'Europe/Paris'));
    $code = pbCode($this, $token);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 13:56', 'Europe/Paris'));
    $this->postJson(pbUrl($token, 'sign'), ['code' => $code, 'drawing' => sigDrawing()])->assertJsonValidationErrors(['code' => PlacementAnswering::EXPIRED]);
    $this->postJson(pbUrl($token, 'sign'), ['code' => $code, 'drawing' => sigDrawing(blank: true)])->assertJsonValidationErrors('drawing');
});

it('answers the same 404 for an unknown or closed link', function () {
    [$page] = pbPage();
    $token = pbToken($page, 'trainee');

    $this->get(pbUrl(str_repeat('a', 40)))->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('public/follow-up-booklet')->where('state', 'invalid'));
    $this->postJson(pbUrl(str_repeat('a', 40), 'save'), [])->assertNotFound();
    $this->postJson(pbUrl(str_repeat('a', 40), 'code'))->assertNotFound();
    $this->postJson(pbUrl(str_repeat('a', 40), 'sign'), [])->assertNotFound();

    PlacementPages::markPaper($page, 'trainee', admin(true));
    $this->get(pbUrl($token))->assertNotFound()->assertInertia(fn (Assert $p) => $p->where('state', 'invalid'));
    $this->postJson(pbUrl($token, 'save'), ['missions' => 'Après coup'])->assertNotFound();
});

it('does not take the apprenticeship booklet\'s route', function () {
    [$page] = pbPage();
    $token = pbToken($page, 'trainee');

    $this->get('/livret/'.$token)->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('public/booklet'));
});
