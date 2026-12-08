<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Competences;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CentrePages;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpEvaluation;
use App\Modules\Sessions\Booklets\FollowUpGrid;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * An apprentice of a training with the follow-up booklet (séances in
 * September and October 2026), contract from 20/08/2026 to 31/08/2027.
 *
 * @return array{0: Dossier, 1: Person}
 */
function coApprentice(string $starts = '2026-08-20', string $ends = '2027-08-31'): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => Competences::parse("AT Préparer\nCP Mettre en place\n- Peser les produits\n")])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand']);
    $session = plSession('2026-09-01', '2026-10-31');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    plSeance(plModule($session), '2026-10-05', '09:00', '11:00');
    l2Enrol($dossier, $session, $person);
    fbContract($dossier, $person->id, $starts, $ends);

    return [$dossier, $person];
}

function coLink(FollowUpPage $page, string $signer, ?CarbonImmutable $closed = null): FollowUpLink
{
    return FollowUpLink::query()->create([
        'follow_up_page_id' => $page->id, 'signer' => $signer, 'person_id' => $page->person_id, 'email' => 'lea@example.test',
        'token_hash' => hash('sha256', Str::random(40)), 'expires_at' => now()->addDays(10), 'closed_at' => $closed,
    ]);
}

it('lists the months of the contract up to the current month of Paris, never before its start', function () {
    [$dossier, $person] = coApprentice();

    $months = CompanyPages::months($dossier->id, $person->id);
    expect(array_column($months, 'month'))->toBe(['2026-10', '2026-09', '2026-08'])
        ->and($months[1]['label'])->toBe('Septembre 2026')
        ->and($months[1]['page']['entries'])->toBe(['w1' => null, 'w2' => null, 'w3' => null, 'w45' => null])
        ->and($months[1]['page']['trainee'])->toBe(['status' => 'none', 'at' => null, 'name' => null, 'drawing' => null, 'on_site' => false])
        ->and($months[1]['page']['tutor']['status'])->toBe('none')
        ->and($months[1]['page']['visa'])->toBeNull()
        ->and($months[1]['links'])->toBe(['trainee' => null, 'tutor' => null, 'legal' => null])
        ->and($months[1]['centre']['minutes'])->toBe(180)
        ->and($months[2]['centre'])->toBeNull()
        ->and(count(CompanyPages::months($dossier->id, $person->id, wholeContract: true)))->toBe(13)
        ->and(CompanyPages::months($dossier->id, $person->id, wholeContract: true)[0]['month'])->toBe('2026-08')
        ->and(CompanyPages::pending($dossier->id, $person->id))->toBe(4);
});

it('gives no company part to another trainee of the dossier, nor without contract', function () {
    [$dossier, $person] = coApprentice();
    $other = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin']);

    expect(CompanyPages::months($dossier->id, $other->id))->toBe([])
        ->and(fn () => CompanyPages::page($dossier->id, $other->id, '2026-09'))->toThrow(ValidationException::class);

    Paperwork::registerAlternance(fn (string $id): ?array => null);
    expect(CompanyPages::months($dossier->id, $person->id))->toBe([]);
});

it('refuses a month out of the contract or to come', function () {
    [$dossier, $person] = coApprentice();

    foreach (['2026-07' => CompanyPages::NOT_IN_CONTRACT, '2026-11' => CompanyPages::FUTURE, '2026-13' => CompanyPages::NOT_IN_CONTRACT, 'x' => CompanyPages::NOT_IN_CONTRACT] as $month => $message) {
        try {
            CompanyPages::page($dossier->id, $person->id, $month);
            $this->fail("{$month} accepted");
        } catch (ValidationException $e) {
            expect($e->errors()['month'][0])->toBe($message);
        }
    }
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    expect($page->part)->toBe(FollowUpPage::COMPANY)
        ->and($page->month->toDateString())->toBe('2026-09-01')
        ->and(CompanyPages::page($dossier->id, $person->id, '2026-09')->id)->toBe($page->id);
});

it('keeps a typed month listed once the contract is shortened, read only', function () {
    [$dossier, $person] = coApprentice();
    $trainer = plManager();
    CompanyPages::saveObservations($dossier->id, $person->id, '2026-10', ['w1' => 'Bon début'], null);
    CompanyPages::page($dossier->id, $person->id, '2026-09'); // an empty page does not keep its month

    fbContract($dossier, $person->id, '2026-08-20', '2026-08-31');

    expect(array_column(CompanyPages::months($dossier->id, $person->id), 'month'))->toBe(['2026-10', '2026-08'])
        ->and(array_column(CompanyPages::months($dossier->id, $person->id), 'in_contract'))->toBe([false, true])
        ->and(CompanyPages::months($dossier->id, $person->id)[0]['page']['observations']['w1'])->toBe('Bon début')
        ->and(fn () => CompanyPages::saveObservations($dossier->id, $person->id, '2026-10', ['w1' => 'Autre'], null))->toThrow(ValidationException::class)
        ->and(fn () => CompanyPages::visa($dossier->id, $person->id, '2026-09', $trainer))->toThrow(ValidationException::class);
});

it('visas a typed page kept out of a shortened contract, which leaves « À traiter »', function () {
    [$dossier, $person] = coApprentice();
    $trainer = plManager();
    CompanyPages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'Bon début'], null);
    fbContract($dossier, $person->id, '2026-08-20', '2026-08-31');
    CompanyPages::visa($dossier->id, $person->id, '2026-08', $trainer);
    expect(CompanyPages::unvisaedBefore($dossier->id, $person->id, '2026-10'))->toBe(1);

    CompanyPages::visa($dossier->id, $person->id, '2026-09', $trainer);

    expect(CompanyPages::unvisaedBefore($dossier->id, $person->id, '2026-10'))->toBe(0)
        ->and(CompanyPages::months($dossier->id, $person->id)[0]['page']['visa'])->not->toBeNull()
        ->and(FollowUpPage::query()->where('part', FollowUpPage::COMPANY)->count())->toBe(2);
    CompanyPages::unvisa($dossier->id, $person->id, '2026-09', $trainer);
    expect(CompanyPages::unvisaedBefore($dossier->id, $person->id, '2026-10'))->toBe(1);
});

it('saves the tutor\'s observations, freezes them with the visa and reopens them without it', function () {
    [$dossier, $person] = coApprentice();
    $trainer = plManager();

    CompanyPages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => ' Autonome ', 'w2' => ''], null);
    CompanyPages::visa($dossier->id, $person->id, '2026-09', $trainer);

    $page = CompanyPages::months($dossier->id, $person->id)[1]['page'];
    expect($page['observations'])->toBe(['w1' => 'Autonome', 'w2' => null, 'w3' => null, 'w45' => null])
        ->and($page['visa'])->toBe(['by' => $trainer->name, 'at' => '15/10/2026']);
    try {
        CompanyPages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'autre'], null);
        $this->fail('saved under the visa');
    } catch (UserFacingHttpException $e) {
        expect($e->getStatusCode())->toBe(409);
    }

    CompanyPages::unvisa($dossier->id, $person->id, '2026-09', $trainer);
    CompanyPages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => 'autre'], null);
    expect(CompanyPages::months($dossier->id, $person->id)[1]['page'])
        ->visa->toBeNull()
        ->observations->toMatchArray(['w1' => 'autre'])
        ->and(fn () => CompanyPages::saveObservations($dossier->id, $person->id, '2026-09', ['w1' => str_repeat('a', 2001)], null))->toThrow(ValidationException::class);
});

it('marks the apprentice\'s part signed on paper on the company and the centre pages, and closes his link', function () {
    [$dossier, $person] = coApprentice();
    $trainer = plManager();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    $link = coLink($page, FollowUpLink::TRAINEE);
    expect(CompanyPages::months($dossier->id, $person->id)[1]['page']['trainee']['status'])->toBe('sent')
        ->and(CompanyPages::months($dossier->id, $person->id)[1]['centre']['trainee']['status'])->toBe('sent');

    CompanyPages::markPaper($dossier->id, $person->id, '2026-09', FollowUpLink::TRAINEE, $trainer);

    $september = CompanyPages::months($dossier->id, $person->id)[1];
    expect($september['page']['trainee']['status'])->toBe('paper')
        ->and($september['centre']['trainee']['status'])->toBe('paper')
        ->and(CentrePages::learner($dossier->id, $person->id)['2026-09']['signed'])->toBe(CentrePages::PAPER)
        ->and($september['page']['tutor']['status'])->toBe('none')
        ->and($link->fresh()->closed_at)->not->toBeNull()
        ->and(CompanyPages::signedBy($page->fresh(), FollowUpLink::TRAINEE))->toBeTrue()
        ->and(CompanyPages::signedBy($page->fresh(), FollowUpLink::TUTOR))->toBeFalse()
        // August: 2 parts; September: the tutor's.
        ->and(CompanyPages::pending($dossier->id, $person->id))->toBe(3);

    CompanyPages::markPaper($dossier->id, $person->id, '2026-09', FollowUpLink::TUTOR, $trainer);
    expect(CompanyPages::months($dossier->id, $person->id)[1]['page']['tutor']['status'])->toBe('paper')
        ->and(CompanyPages::pending($dossier->id, $person->id))->toBe(2)
        ->and(fn () => CompanyPages::markPaper($dossier->id, $person->id, '2026-09', 'apprentice', $trainer))->toThrow(UserFacingHttpException::class);
});

it('marks the company page on paper when the centre page was signed on site first', function () {
    [$dossier, $person] = coApprentice();
    CentrePages::signTrainee($dossier->id, $person->id, '2026-09', [
        'signed_at' => CarbonImmutable::now(), 'signature_path' => 'x.png', 'signer_name' => 'Léa DURAND', 'ip' => '1.1.1.1', 'agent' => 'T', 'link_id' => null,
    ]);

    CompanyPages::markPaper($dossier->id, $person->id, '2026-09', FollowUpLink::TRAINEE, plManager());

    $september = CompanyPages::months($dossier->id, $person->id)[1];
    expect($september['page']['trainee']['status'])->toBe('paper')
        ->and($september['centre']['trainee']['status'])->toBe('signed');
});

it('refuses « signé sur papier » once the signer signed the company page online', function () {
    [$dossier, $person] = coApprentice();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    $page->forceFill(['tutor_signed_at' => now(), 'tutor_signer_name' => 'Paul MARTIN', 'tutor_signature_path' => 't.png'])->save();

    expect(fn () => CompanyPages::markPaper($dossier->id, $person->id, '2026-09', FollowUpLink::TUTOR, plManager()))->toThrow(UserFacingHttpException::class);
    expect(CompanyPages::months($dossier->id, $person->id)[1]['page']['tutor'])
        ->status->toBe('signed')->name->toBe('Paul MARTIN')->at->toBe('15/10/2026 à 10:00');
});

it('shows the last link sent to each signer of a page', function () {
    [$dossier, $person] = coApprentice();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-10');
    coLink($page, FollowUpLink::TUTOR, CarbonImmutable::now()->subDay());

    $links = CompanyPages::months($dossier->id, $person->id)[0]['links'];
    expect($links['trainee'])->toBeNull()
        ->and($links['tutor'])->toMatchArray(['email' => 'lea@example.test', 'email_status' => 'pending', 'open' => false]);
});

it('writes the company column of the grid', function () {
    [$dossier, $person] = coApprentice();
    $grid = app(FollowUpGrid::class);
    $key = $grid->tree($dossier->id, $person->id, [])['types'][0]['competences'][0]['skills'][0]['key'];

    $grid->set($dossier->id, $person->id, $key, FollowUpPage::COMPANY, 'ECA', null);

    expect(FollowUpEvaluation::query()->where('side', FollowUpPage::COMPANY)->value('level'))->toBe('ECA')
        ->and($grid->tree($dossier->id, $person->id, [FollowUpPage::CENTRE, FollowUpPage::COMPANY])['types'][0]['competences'][0]['skills'][0])
        ->toMatchArray(['centre' => null, 'company' => 'ECA']);
});
