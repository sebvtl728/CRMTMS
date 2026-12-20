<?php

use App\Modules\Admissions\Alternance\AlternanceContract;
use App\Modules\Core\Access\AccessScope;
use App\Modules\Core\Companies\Company;
use App\Modules\Core\References\ReferenceItem;
use App\Modules\Core\References\ReferenceList;
use App\Modules\Sessions\Booklets\BookletAccess;
use App\Modules\Sessions\Booklets\BookletProfile;
use App\Modules\Sessions\Booklets\Opening\FollowUpBooklet;
use App\Modules\Sessions\Booklets\Opening\OpeningAlerts;
use App\Modules\Sessions\Dossiers\Dossier;
use App\Modules\Sessions\Enrolments\Enrolment;
use App\Modules\Sessions\Permissions;
use App\Modules\Sessions\Sessions\TrainingSession;
use App\Modules\Sessions\Todo\SessionsTodo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/Support/admissions.php';
require_once __DIR__.'/Support/booklet.php';
require_once __DIR__.'/Support/opening.php';
require_once __DIR__.'/../Sessions/Support/lot2a.php';

/*
 * The booklet from the dossier: an alternance contract is enough, before
 * any enrolment (spec 2026-12-20 « livret depuis la séance » § 9).
 */
beforeEach(function () {
    adSetUp();
    Company::factory()->default()->create();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-15 10:00', 'Europe/Paris'));
    $this->c = bookletApprentice();
    $this->ids = [(string) $this->c->dossier_id, $this->c->person_id];
    $this->key = BookletProfile::key(...$this->ids);
    $this->enrolment = Enrolment::query()->where('dossier_id', $this->c->dossier_id)->sole();
    $this->without = fn () => Enrolment::query()->whereKey($this->enrolment->id)->delete();
    $this->scoped = fn (AccessScope $scope) => l2User([Permissions::BOOKLETS_MANAGE => $scope]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('opens the booklet of an apprentice not enrolled yet: opening and company part, no centre', function () {
    opTemplate($this->c);
    ($this->without)();

    $this->actingAs(admin(twoFactor: true))->get('/livrets')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('rows', 1)->where('rows.0.person_id', $this->c->person_id)->where('rows.0.enrolled', false)
        ->where('rows.0.training', 'Employé polyvalent en restauration')
        ->where('rows.0.parts', ['centre' => false, 'company' => true, 'placement' => false])
        ->has('session_options', 0));
    $this->get('/livrets/'.implode('/', $this->ids).'?partie=ouverture')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('tab', 'ouverture')->where('tabs', ['ouverture', 'entreprise', 'visites', 'grille'])
        ->where('training', 'Employé polyvalent en restauration')->has('opening.signers', 3));

    Queue::fake();
    expect(opening()->send(...[...$this->ids, 'tutor', admin()])['sent'])->toBe(['paul.martin@example.test']);
});

it('lists an enrolled apprentice once, as enrolled', function () {
    $this->actingAs(admin(twoFactor: true))->get('/livrets')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('rows', 1)->where('rows.0.enrolled', true)->has('session_options', 1));
    expect(BookletAccess::parcours(admin())->get())->toHaveCount(1);
});

it('reaches it by the dossier: « Ses fiches », « Ses DAS », never « Ses séances »', function () {
    ($this->without)();
    $das = crmItem(ReferenceList::Das, 'Métiers supports');
    Dossier::query()->whereKey($this->c->dossier_id)->update(['das_id' => $das->id]);
    $own = ($this->scoped)(AccessScope::Own);
    $follower = ($this->scoped)(AccessScope::Das);

    expect(BookletAccess::allows($own, ...$this->ids))->toBeFalse()
        ->and(BookletAccess::allows($follower, ...$this->ids))->toBeFalse()
        ->and(BookletAccess::allows(bookletTrainerUser('Cauret'), ...$this->ids))->toBeFalse();
    followDas($follower, $das);
    Dossier::query()->whereKey($this->c->dossier_id)->update(['responsible_user_id' => $own->id]);
    expect(BookletAccess::allows($own, ...$this->ids))->toBeTrue()
        ->and(BookletAccess::allows($follower->fresh(), ...$this->ids))->toBeTrue();
});

it('keeps the DAS of the dossier once enrolled in a session of another DAS', function () {
    $das = crmItem(ReferenceList::Das, 'Métiers supports');
    $other = crmItem(ReferenceList::Das, 'Hôtellerie-restauration');
    Dossier::query()->whereKey($this->c->dossier_id)->update(['das_id' => $das->id]);
    TrainingSession::query()->whereKey($this->enrolment->training_session_id)->update(['das_id' => $other->id]);
    [$ofDossier, $ofSession] = [($this->scoped)(AccessScope::Das), ($this->scoped)(AccessScope::Das)];
    followDas($ofDossier, $das);
    followDas($ofSession, $other);

    expect(BookletAccess::allows($ofDossier, ...$this->ids))->toBeTrue()
        ->and(BookletAccess::allows($ofSession, ...$this->ids))->toBeTrue();
});

it('opens nothing from a cancelled dossier, but keeps a booklet already open', function () {
    ($this->without)();
    Dossier::query()->whereKey($this->c->dossier_id)->update(['status' => 'cancelled', 'cancelled_on' => '2027-03-01',
        'cancelled_reason_id' => ReferenceItem::query()->where('list', ReferenceList::CancelReason)->firstOrFail()->id]);
    expect(BookletAccess::allows(admin(), ...$this->ids))->toBeFalse();

    FollowUpBooklet::query()->create(['dossier_id' => $this->ids[0], 'person_id' => $this->ids[1], 'content' => [], 'opened_on' => '2027-01-04', 'archives' => []]);
    expect(BookletAccess::allows(admin(), ...$this->ids))->toBeTrue();

    Dossier::query()->findOrFail($this->c->dossier_id)->delete();
    expect(BookletAccess::allows(admin(), ...$this->ids))->toBeFalse();
});

it('opens nothing without a contract', function () {
    ($this->without)();
    AlternanceContract::query()->where('candidature_id', $this->c->id)->delete();

    expect(BookletAccess::allows(admin(), ...$this->ids))->toBeFalse();
});

it('counts it in « À traiter »: company months to visa and a late opening', function () {
    ($this->without)();
    FollowUpBooklet::query()->create(['dossier_id' => $this->ids[0], 'person_id' => $this->ids[1], 'content' => [], 'opened_on' => '2027-01-04', 'archives' => []]);

    expect(SessionsTodo::unvisaed(admin()))->toBe(1)
        ->and(OpeningAlerts::of(admin())['late'])->toHaveKey($this->key);
});
