<?php

use App\Exceptions\UserFacingHttpException;
use App\Modules\Core\Mail\MailTemplateRegistry;
use App\Modules\Crm\Organisations\Organisation;
use App\Modules\Crm\People\Person;
use App\Modules\Sessions\Booklets\FollowUpLink;
use App\Modules\Sessions\Booklets\FollowUpLinks;
use App\Modules\Sessions\Booklets\FollowUpMail;
use App\Modules\Sessions\Booklets\FollowUpPage;
use App\Modules\Sessions\Booklets\PlacementPages;
use App\Modules\Sessions\Booklets\SendFollowUpLink;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Planning\PlacementPeriod;
use App\Modules\Sessions\Planning\PlacementPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Support/lot2a.php';
require_once __DIR__.'/../Support/planning.php';
require_once __DIR__.'/../Support/booklets.php';

beforeEach(function () {
    plSetUp();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 13:30', 'Europe/Paris'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A trainee with an e-mail, a placement at the Brasserie du Port with Paul
 * Martin as tutor, and the page of that placement.
 *
 * @return array{0: FollowUpPage, 1: Dossier, 2: Person, 3: Enrolment, 4: PlacementPeriod, 5: Person}
 */
function flPage(?string $traineeEmail = 'lea.durand@example.test', ?string $tutorEmail = 'paul.martin@example.test'): array
{
    $session = plSession('2026-09-01', '2026-09-30');
    $dossier = l2Dossier();
    $person = Person::query()->create(['first_name' => 'Léa', 'last_name' => 'Durand', 'email' => $traineeEmail]);
    $enrolment = l2Enrol($dossier, $session, $person);
    $period = PlacementPeriods::save($session, ['starts_on' => '2026-09-21', 'ends_on' => '2026-09-25', 'label' => 'Stage en salle']);
    $tutor = Person::query()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'email' => $tutorEmail]);
    $host = Organisation::query()->create(['name' => 'Brasserie du Port']);
    PlacementPeriods::setHost($period, $enrolment, ['organisation_id' => $host->id, 'tutor_person_id' => $tutor->id]);

    return [PlacementPages::page($period->id, $dossier->id, $person->id), $dossier, $person, $enrolment, $period, $tutor];
}

it('sends the trainee\'s link: the job queued with the token, only its hash in the database', function () {
    Queue::fake();
    [$page, , $person] = flPage();
    $link = app(FollowUpLinks::class)->send($page, 'trainee', admin(true));

    $token = null;
    Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) use (&$token, $link) {
        $token = $job->token;

        return $job->linkId === $link->id;
    });
    expect($token)->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and($link->token_hash)->toBe(hash('sha256', (string) $token))
        ->and($link->person_id)->toBe($person->id)
        ->and($link->email)->toBe('lea.durand@example.test')
        ->and($link->signer_name)->toBe('Léa DURAND')
        ->and($link->expires_at->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2026-10-25 23:59')
        ->and(FollowUpLinks::find((string) $token)?->id)->toBe($link->id)
        ->and(FollowUpLinks::openFor($page, 'trainee')?->id)->toBe($link->id)
        ->and(DB::table('follow_up_links')->where('token_hash', $token)->exists())->toBeFalse();
    // The address is personal: never in the audit log.
    $journal = DB::table('audit_logs')->where('auditable_type', 'follow_up_link')->get();
    expect($journal)->not->toBeEmpty()->and($journal->pluck('new_values')->implode(' '))->not->toContain('lea.durand')->not->toContain((string) $token);
});

it('e-mails the link from the template, with the placement and the link', function () {
    Mail::fake();
    [$page] = flPage();
    $link = app(FollowUpLinks::class)->send($page, 'trainee', null);

    Mail::assertSent(FollowUpMail::class, fn (FollowUpMail $m) => $m->hasTo('lea.durand@example.test')
        && str_contains($m->text, 'Brasserie du Port') && str_contains($m->text, '21/09/2026') && str_contains($m->text, '25/09/2026')
        && str_contains($m->text, '/'.FollowUpLinks::PUBLIC_PATH.'/'));
    expect($link->fresh()->email_status)->toBe('sent')->and($link->fresh()->sent_at)->not->toBeNull();
});

it('closes the open link when it is sent again', function () {
    Queue::fake();
    [$page] = flPage();
    $first = app(FollowUpLinks::class)->send($page, 'trainee', null);
    $second = app(FollowUpLinks::class)->send($page, 'trainee', null);

    expect($first->fresh()->closed_at)->not->toBeNull()
        ->and($second->fresh()->closed_at)->toBeNull()
        ->and(FollowUpLinks::openFor($page, 'trainee')?->id)->toBe($second->id);
});

it('refuses to send without an address, a tutor or the trainee\'s signature, or once signed (409)', function () {
    Queue::fake();
    [$page, , $person, $enrolment, $period, $tutor] = flPage(null, null);
    $links = app(FollowUpLinks::class);

    expect(fn () => $links->send($page, 'trainee', null))->toThrow(UserFacingHttpException::class, 'Ajoutez l\'e-mail du stagiaire sur sa fiche.')
        ->and(fn () => $links->send($page, 'tutor', null))->toThrow(UserFacingHttpException::class, 'Le stagiaire n\'a pas encore signé.');
    $page->forceFill(['trainee_paper' => true])->save();
    expect(fn () => $links->send($page, 'trainee', null))->toThrow(UserFacingHttpException::class, 'Cette page est déjà signée.')
        ->and(fn () => $links->send($page, 'tutor', null))->toThrow(UserFacingHttpException::class, 'Ajoutez l\'e-mail du tuteur sur sa fiche.');
    PlacementPeriods::setHost($period, $enrolment, ['tutor_person_id' => null]);
    expect(fn () => $links->send($page, 'tutor', null))->toThrow(UserFacingHttpException::class, 'Indiquez le tuteur du stage.')
        ->and(fn () => $links->send($page, 'boss', null))->toThrow(UserFacingHttpException::class);
    Queue::assertNothingPushed();
    expect(FollowUpLink::query()->count())->toBe(0);

    $tutor->forceFill(['email' => 'paul.martin@example.test'])->save();
    PlacementPeriods::setHost($period, $enrolment, ['tutor_person_id' => $tutor->id]);
    $link = $links->send($page, 'tutor', null);
    expect($link->person_id)->toBe($tutor->id)->and($link->signer)->toBe('tutor')->and($link->signer_name)->toBe('Paul MARTIN');
});

it('finds no link that is unknown, expired, closed, of a trashed dossier, of an anonymised trainee or of a former tutor', function () {
    Queue::fake();
    [$page, $dossier, $person, $enrolment, $period] = flPage();
    $page->forceFill(['trainee_paper' => true])->save();
    $token = function (FollowUpLink $link): string {
        $found = null;
        Queue::assertPushed(SendFollowUpLink::class, function (SendFollowUpLink $job) use ($link, &$found) {
            if ($job->linkId === $link->id) {
                $found = $job->token;
            }

            return true;
        });

        return (string) $found;
    };
    $link = app(FollowUpLinks::class)->send($page, 'tutor', null);
    $plain = $token($link);

    expect(FollowUpLinks::find('x'))->toBeNull()
        ->and(FollowUpLinks::find(str_repeat('a', 40)))->toBeNull()
        ->and(FollowUpLinks::find($plain)?->id)->toBe($link->id);

    // Another tutor named: the former one's link no longer opens.
    $other = Person::query()->create(['last_name' => 'Bernard', 'email' => 'anne@example.test']);
    PlacementPeriods::setHost($period, $enrolment, ['tutor_person_id' => $other->id]);
    expect(FollowUpLinks::find($plain))->toBeNull();
    PlacementPeriods::setHost($period, $enrolment, ['tutor_person_id' => $link->person_id]);
    expect(FollowUpLinks::find($plain)?->id)->toBe($link->id);

    $dossier->delete();
    expect(FollowUpLinks::find($plain))->toBeNull();
    $dossier->restore();

    Person::query()->whereKey($person->id)->update(['anonymised_at' => now()]);
    expect(FollowUpLinks::find($plain))->toBeNull();
    Person::query()->whereKey($person->id)->update(['anonymised_at' => null]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-26 08:00', 'Europe/Paris'));
    expect(FollowUpLinks::find($plain))->toBeNull()->and(FollowUpLinks::openFor($page, 'tutor'))->toBeNull();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-25 13:30', 'Europe/Paris'));

    $link->forceFill(['closed_at' => now()])->save();
    expect(FollowUpLinks::find($plain))->toBeNull();
});

it('closes the open link of a part signed on paper', function () {
    Queue::fake();
    [$page] = flPage();
    $link = app(FollowUpLinks::class)->send($page, 'trainee', null);
    PlacementPages::markPaper($page, 'trainee', admin(true));

    expect($link->fresh()->closed_at)->not->toBeNull();
});

it('declares the three e-mail templates, {lien} required for the links', function () {
    $keys = array_map(fn ($d) => $d->key, MailTemplateRegistry::all());
    expect($keys)->toContain('placement_booklet_trainee', 'placement_booklet_tutor', 'placement_booklet_code')
        ->and(MailTemplateRegistry::find('placement_booklet_trainee')?->required)->toBe(['lien'])
        ->and(MailTemplateRegistry::find('placement_booklet_tutor')?->required)->toBe(['lien'])
        ->and(MailTemplateRegistry::find('placement_booklet_code')?->required)->toBe(['code']);
});
