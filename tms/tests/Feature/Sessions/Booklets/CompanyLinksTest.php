<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Catalogue\Competences;
use App\Modules\Core\Mail\MailTemplate;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\CompanyPages;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Public\Paperwork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 10:00', 'Europe/Paris'));
    Mail::fake();
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * An apprentice (with an e-mail unless $email is null) of the Hôtel du
 * Parc, tutor Paul Martin, contract from 01/09/2026 to 31/08/2027.
 *
 * @return array{0: Dossier, 1: Person, 2: Person}
 */
function clkApprentice(?string $email = 'lea.durand@example.test', bool $withTutor = true): array
{
    $training = l2Training();
    $training->forceFill(['follow_up_booklet' => true, 'competences' => Competences::parse("AT Préparer\nCP Mettre en place\n- Peser les produits\n")])->save();
    $dossier = l2Dossier(null, $training);
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => $email]);
    $session = plSession('2026-09-01', '2026-10-31');
    plSeance(plModule($session), '2026-09-10', '09:00', '12:00');
    l2Enrol($dossier, $session, $person);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => 'paul.martin@example.test']);
    $employer = Organisation::query()->create(['name' => 'Hôtel du Parc']);
    fbContract($dossier, $person->id, '2026-09-01', '2027-08-31', $withTutor ? $tutor->id : null, $training->id);
    $contract = Paperwork::alternance($dossier->id);
    Paperwork::registerAlternance(fn (string $id): ?array => $id === $dossier->id ? [...$contract, 'employer_organisation_id' => $employer->id] : null);

    return [$dossier, $person, $tutor];
}

/** The job queued for $link (its plain token travels in it). */
function clkJob(FollowUpLink $link): SendFollowUpLink
{
    $found = null;
    Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) use ($link, &$found) {
        if ($job->linkId === $link->id) {
            $found = $job;
        }

        return true;
    });

    return $found;
}

it('sends the apprentice his monthly link to /livret/, with the template of the apprenticeship booklet', function () {
    [$dossier, $person] = clkApprentice();
    Queue::fake();
    $link = app(FollowUpLinks::class)->send(CompanyPages::page($dossier->id, $person->id, '2026-09'), FollowUpLink::TRAINEE, admin(true));

    expect($link->person_id)->toBe($person->id)
        ->and($link->email)->toBe('lea.durand@example.test')
        ->and($link->signer_name)->toBe('Léa DURAND')
        ->and($link->expires_at->setTimezone('Europe/Paris')->format('Y-m-d'))->toBe('2026-11-14');
    $job = clkJob($link);
    $job->handle();

    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => $m->hasTo('lea.durand@example.test')
        && $m->mailSubject === 'Votre livret d\'apprentissage : suivi de septembre 2026'
        && str_contains($m->text, '/livret/'.$job->token) && ! str_contains($m->text, '/livret-suivi/'));
    expect($link->fresh()->email_status)->toBe('sent')
        ->and(FollowUpLinks::url(str_repeat('a', 40), FollowUpPage::COMPANY))->toEndWith('/livret/'.str_repeat('a', 40));
});

it('sends the tutor of the contract his link without waiting for the apprentice, with the organisme\'s own template', function () {
    [$dossier, $person, $tutor] = clkApprentice();
    MailTemplate::query()->create(['key' => FollowUpMail::COMPANY_TUTOR, 'subject' => 'Suivi de {apprenti} ({mois})', 'body' => "Bonjour {prenom},\n{entreprise} - {formation}\n{lien}"]);
    Queue::fake();
    $link = app(FollowUpLinks::class)->send(CompanyPages::page($dossier->id, $person->id, '2026-09'), FollowUpLink::TUTOR, null);
    clkJob($link)->handle();

    expect($link->person_id)->toBe($tutor->id);
    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => $m->hasTo('paul.martin@example.test')
        && $m->mailSubject === 'Suivi de Léa Durand (septembre 2026)'
        && str_contains($m->text, 'Bonjour Paul,') && str_contains($m->text, 'Hôtel du Parc - '));
});

it('refuses a link without e-mail, without tutor, or for a part signed already', function () {
    [$dossier, $person] = clkApprentice(email: null, withTutor: false);
    Queue::fake();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    $send = fn (string $signer) => app(FollowUpLinks::class)->send($page->fresh(), $signer, null);

    expect(fn () => $send(FollowUpLink::TRAINEE))->toThrow(UserFacingHttpException::class, FollowUpLinks::NO_EMAIL_APPRENTICE)
        ->and(fn () => $send(FollowUpLink::TUTOR))->toThrow(UserFacingHttpException::class, FollowUpLinks::NO_CONTRACT_TUTOR);
    $page->forceFill(['trainee_paper' => true])->save();
    expect(fn () => $send(FollowUpLink::TRAINEE))->toThrow(UserFacingHttpException::class, CompanyPages::SIGNED);
    Queue::assertNothingPushed();
});

it('kills the link of a tutor replaced in the contract, and every link once the contract is gone', function () {
    [$dossier, $person, $tutor] = clkApprentice();
    Queue::fake();
    $page = CompanyPages::page($dossier->id, $person->id, '2026-09');
    $tutorLink = app(FollowUpLinks::class)->send($page, FollowUpLink::TUTOR, null);
    $traineeLink = app(FollowUpLinks::class)->send($page, FollowUpLink::TRAINEE, null);
    expect(FollowUpLinks::usable($tutorLink))->toBeTrue();

    $other = Person::query()->create(['first_name' => 'Marc', 'last_name' => 'Petit', 'email' => 'marc@example.test']);
    fbContract($dossier, $person->id, '2026-09-01', '2027-08-31', $other->id);
    expect(FollowUpLinks::usable($tutorLink->fresh()))->toBeFalse()
        ->and(FollowUpLinks::usable($traineeLink->fresh()))->toBeTrue()
        ->and(FollowUpLinks::find(clkJob($tutorLink)->token))->toBeNull();

    Paperwork::registerAlternance(fn (string $id): ?array => null);
    expect(FollowUpLinks::usable($traineeLink->fresh()))->toBeFalse();
});
